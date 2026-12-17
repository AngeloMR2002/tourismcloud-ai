# Manual de despliegue en Google Cloud

**Sistema:** TourismCloud AI · **Versión desplegada:** `v3.0.0-alpha.10` · **Plan asociado:**
[plan-de-migracion.md](plan-de-migracion.md) (versión 2.0)

Este manual contiene los comandos para desplegar TourismCloud AI en Google Cloud **a mano, desde Cloud Shell**.
El plan de migración explica qué se despliega y por qué; aquí se explica cómo, fase por fase, con la misma
numeración (F0 a F10). Cada fase termina con una **verificación**: no se pasa a la siguiente sin cumplirla.

## Antes de empezar

### Requisitos

- Una cuenta de Google con acceso a un proyecto de GCP con facturación o créditos activos.
- Permiso de *Owner* (propietario) sobre el proyecto, solo para quien ejecuta el despliegue.
- El repositorio publicado en GitHub con la etiqueta `v3.0.0-alpha.10`.

No se instala nada en el equipo: Cloud Shell ([shell.cloud.google.com](https://shell.cloud.google.com)) ya trae
`gcloud`, `git` y `openssl`, y tiene la sesión iniciada con tu cuenta.

### Reglas para todo el despliegue

| Regla | Motivo |
| --- | --- |
| Las contraseñas y claves se generan o se escriben **dentro de Cloud Shell**, nunca en un chat ni en un archivo del repositorio | Los secretos solo existen en Secret Manager |
| No se ejecuta `gcloud secrets versions access` salvo para `demo-password`, y su salida no se comparte | Es la única forma de ver un secreto en texto plano |
| Las salidas que se comparten para revisión son las de los pasos de **verificación** | No contienen secretos |
| Los pasos marcados con **Genera costo** se confirman antes de ejecutarlos | Ver la sección 9 del plan |
| Si un comando falla, se detiene la fase y se revisa el error antes de seguir | Repetir a ciegas puede duplicar recursos |

### Sesión de trabajo

Cloud Shell cierra las sesiones inactivas, pero conserva la carpeta personal (`~`). Por eso las variables se
guardan en un archivo y se cargan al inicio de **cada** sesión:

```bash
source ~/tourismcloud/variables.sh
```

El archivo se crea en la fase F0.

---

## F0. Preparación

### F0.1 Proyecto y variables

Elige el proyecto (uno existente con créditos o uno nuevo) y anota su **ID** (no el nombre). Luego crea el
archivo de variables; cambia solo la primera línea:

```bash
mkdir -p ~/tourismcloud/entornos
cat > ~/tourismcloud/variables.sh <<'EOF'
export PROYECTO="ESCRIBE-AQUI-EL-ID-DEL-PROYECTO"
export REGION="us-central1"
export ETIQUETA="v3.0.0-alpha.10"
export REPO_GIT="https://github.com/AngeloMR2002/tourismcloud-ai.git"

gcloud config set project "$PROYECTO" >/dev/null 2>&1
gcloud config set run/region "$REGION" >/dev/null 2>&1
export NUMERO="$(gcloud projects describe "$PROYECTO" --format='value(projectNumber)')"
export IMAGENES="$REGION-docker.pkg.dev/$PROYECTO/tourismcloud"
export RED="tourismcloud-red" SUBRED="tourismcloud-subred" INSTANCIA_SQL="tourismcloud-sql"
export BUCKET_CATALOGO="$PROYECTO-catalogo" BUCKET_BACKEND="$PROYECTO-backend"
# Salida por la VPC (Direct VPC egress) para todo el tráfico: Cloud SQL, servicios internos y Cloud NAT.
export VPC="--network=$RED --subnet=$SUBRED --vpc-egress=all-traffic"
# Opciones comunes de los servicios: segunda generación (necesaria para montar buckets), arranque acelerado y
# escalado a cero sin tráfico.
export SERVICIO="--execution-environment=gen2 --cpu=1 --cpu-boost --min-instances=0 $VPC"
# IP privada de Cloud SQL (vacía hasta la fase F2).
export DB_IP="$(gcloud sql instances describe "$INSTANCIA_SQL" --format='value(ipAddresses[0].ipAddress)' 2>/dev/null)"

# URL de un servicio de Cloud Run (se conoce antes de desplegarlo): url gateway → https://gateway-<número>.<región>.run.app
url() { echo "https://$1-$NUMERO.$REGION.run.app"; }
# Cuenta de servicio de un componente: sa backend → tc-backend@<proyecto>.iam.gserviceaccount.com
sa() { echo "tc-$1@$PROYECTO.iam.gserviceaccount.com"; }
export URL_PUBLICA="$(url gateway)"

# --- Secretos (Secret Manager). Ningún valor se muestra en pantalla. ---
# Valor aleatorio de 40 caracteres que nadie ve.
secreto_aleatorio() {
  openssl rand -base64 64 | tr -dc 'A-Za-z0-9' | head -c 40 \
    | gcloud secrets create "$1" --replication-policy=automatic --data-file=- >/dev/null && echo "creado: $1"
}
# Clave de aplicación de Laravel (APP_KEY).
secreto_app_key() {
  printf 'base64:%s' "$(openssl rand -base64 32)" \
    | gcloud secrets create "$1" --replication-policy=automatic --data-file=- >/dev/null && echo "creado: $1"
}
# Valor que ya tienes (claves de APIs, correo): se escribe sin que se vea. Vacío = se omite.
secreto_escrito() {
  read -rsp "Valor para $1 (no se mostrará; Enter vacío para omitir): " valor; echo
  if [ -z "$valor" ]; then echo "omitido: $1"; return 0; fi
  printf '%s' "$valor" | gcloud secrets create "$1" --replication-policy=automatic --data-file=- >/dev/null \
    && echo "creado: $1"
  unset valor
}
# Permite a una cuenta de servicio leer un secreto: acceso SECRETO COMPONENTE
acceso() {
  gcloud secrets describe "$1" >/dev/null 2>&1 || { echo "sin crear (opcional): $1"; return 0; }
  gcloud secrets add-iam-policy-binding "$1" --member="serviceAccount:$(sa "$2")" \
    --role=roles/secretmanager.secretAccessor >/dev/null && echo "$2 puede leer $1"
}
# Lista para --set-secrets a partir de pares VARIABLE=secreto. Con «?» delante, el secreto es opcional.
secretos() {
  lista=""
  for par in "$@"; do
    variable="${par%%=*}"; secreto="${par#*=}"; opcional=no
    case "$secreto" in \?*) secreto="${secreto#?}"; opcional=si ;; esac
    if gcloud secrets describe "$secreto" >/dev/null 2>&1; then lista="$lista,$variable=$secreto:latest"
    elif [ "$opcional" = no ]; then echo "Falta el secreto obligatorio $secreto" >&2; return 1; fi
  done
  printf '%s' "${lista#,}"
}
# Últimas líneas de la última ejecución de un Cloud Run Job: registros JOB
registros() {
  gcloud logging read "resource.type=\"cloud_run_job\" AND resource.labels.job_name=\"$1\"" \
    --limit="${2:-40}" --freshness=1h --order=asc --format='value(textPayload)'
}
EOF
source ~/tourismcloud/variables.sh
echo "Proyecto $PROYECTO ($NUMERO) · región $REGION · URL pública $URL_PUBLICA"
```

### F0.2 Facturación y presupuesto

Comprueba que el proyecto tiene facturación:

```bash
gcloud billing projects describe "$PROYECTO" --format='value(billingEnabled)'   # debe decir True
```

Crea el presupuesto desde la consola (**Facturación → Presupuestos y alertas → Crear presupuesto**): alcance
solo este proyecto, monto de **50 USD** (o su equivalente en la moneda de la cuenta) y alertas al **50 %, 90 % y
100 %** por correo. Es el freno ante un gasto no previsto (riesgo R1).

### F0.3 APIs

```bash
gcloud services enable run.googleapis.com sqladmin.googleapis.com compute.googleapis.com \
  servicenetworking.googleapis.com artifactregistry.googleapis.com cloudbuild.googleapis.com \
  secretmanager.googleapis.com firestore.googleapis.com cloudscheduler.googleapis.com \
  monitoring.googleapis.com logging.googleapis.com iam.googleapis.com
```

**Verificación F0:** el presupuesto aparece en la consola con sus tres umbrales y el comando anterior termina
sin error.

---

## F1. Identidad, red y secretos

### F1.1 Cuentas de servicio

Una por componente, con privilegio mínimo. Ninguna tiene claves descargables.

```bash
for c in gateway backend catalogo itinerary ai preparar pruebas programador; do
  gcloud iam service-accounts create "tc-$c" --display-name="TourismCloud $c"
done
# ai-service lee y escribe en Firestore con su propia identidad (sin archivo de clave).
gcloud projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$(sa ai)" \
  --role=roles/datastore.user --condition=None >/dev/null
```

| Cuenta | Uso |
| --- | --- |
| `tc-gateway` | Servicio público `gateway` |
| `tc-backend`, `tc-catalogo`, `tc-itinerary` | Su servicio, sus tareas (migraciones y datos) y su mantenimiento |
| `tc-ai` | Servicio `ai` en Cloud Run; en la fase F7, la identidad que asume ai-service desde AWS |
| `tc-preparar` | Job que crea bases y roles en Cloud SQL |
| `tc-pruebas` | Job de pruebas de API (Newman) |
| `tc-programador` | Cloud Scheduler: lanza los Jobs de mantenimiento |

### F1.2 Red

**Genera costo:** la IP estática y la puerta de enlace de Cloud NAT (≈ 1–5 USD/mes).

```bash
# Red propia, sin reglas de entrada: ningún puerto queda abierto a internet (no hay máquinas virtuales).
gcloud compute networks create "$RED" --subnet-mode=custom
gcloud compute networks subnets create "$SUBRED" --network="$RED" --region="$REGION" \
  --range=10.10.0.0/24 --enable-private-ip-google-access

# Rango reservado para Cloud SQL con IP privada (acceso privado a servicios).
gcloud compute addresses create tc-servicios-google --global --purpose=VPC_PEERING \
  --prefix-length=20 --network="$RED"
gcloud services vpc-peerings connect --service=servicenetworking.googleapis.com \
  --ranges=tc-servicios-google --network="$RED"

# Salida a internet con IP fija: correo SMTP, APIs externas y, en F7, la llamada a ai-service en AWS.
gcloud compute routers create tc-router --network="$RED" --region="$REGION"
gcloud compute addresses create tc-nat-ip --region="$REGION"
gcloud compute routers nats create tc-nat --router=tc-router --region="$REGION" \
  --nat-all-subnet-ip-ranges --nat-external-ip-pool=tc-nat-ip
```

### F1.3 Secretos

Los generados no los ve nadie. Los escritos son claves que ya tienes; si no tienes alguna, pulsa Enter y se
omite (la plataforma funciona sin ella, con menos funciones).

```bash
# Generados.
secreto_aleatorio db-admin-password
for s in backend catalogo itinerary; do
  secreto_aleatorio "$s-db-password"        # rol dueño (migraciones y datos de demostración)
  secreto_aleatorio "$s-app-db-password"    # rol de aplicación (el servicio)
done
for s in backend catalogo itinerary ai; do secreto_app_key "$s-app-key"; done
for s in catalogo itinerary ai; do secreto_aleatorio "$s-identidad-secret"; done
secreto_aleatorio gateway-clave-servicio    # se usa en la fase F7

# Escritos.
secreto_escrito demo-password          # contraseña de las cuentas de demostración: mínimo 12 caracteres
secreto_escrito mail-username          # cuenta SMTP (también remitente)
secreto_escrito mail-password          # contraseña de aplicación de esa cuenta
secreto_escrito gemini-api-key
secreto_escrito openai-api-key
secreto_escrito google-client-id
secreto_escrito google-client-secret
secreto_escrito google-maps-api-key
```

Accesos (cada cuenta lee solo lo suyo):

```bash
acceso db-admin-password preparar
for s in backend catalogo itinerary; do
  acceso "$s-db-password" preparar; acceso "$s-app-db-password" preparar
  acceso "$s-db-password" "$s";     acceso "$s-app-db-password" "$s"
  acceso "$s-app-key" "$s"
done
acceso ai-app-key ai
for s in catalogo itinerary ai; do acceso "$s-identidad-secret" backend; acceso "$s-identidad-secret" pruebas; done
acceso catalogo-identidad-secret catalogo
acceso itinerary-identidad-secret itinerary; acceso catalogo-identidad-secret itinerary
acceso ai-identidad-secret ai
for s in demo-password mail-username mail-password google-client-id google-client-secret google-maps-api-key; do acceso "$s" backend; done
acceso demo-password pruebas
acceso gemini-api-key ai; acceso openai-api-key ai
acceso gateway-clave-servicio gateway
```

**Verificación F1:**

```bash
gcloud iam service-accounts list --format='value(email)' | grep -c '^tc-'          # 8
gcloud compute routers nats describe tc-nat --router=tc-router --region="$REGION" --format='value(name)'
gcloud services vpc-peerings list --network="$RED" --format='value(peering)'       # servicenetworking-googleapis-com
gcloud secrets list --format='value(name)' | sort | tr '\n' ' '; echo              # sin valores
gcloud compute addresses describe tc-nat-ip --region="$REGION" --format='value(address)'   # anotar: IP de salida
```

---

## F2. Datos

### F2.1 Cloud SQL para PostgreSQL 16

**Genera costo:** ≈ 0,035 USD por hora encendida más el disco (≈ 28 USD/mes si queda siempre encendida; ver
«Pausar y reanudar» al final). Tarda unos 10 minutos.

```bash
gcloud sql instances create "$INSTANCIA_SQL" --database-version=POSTGRES_16 --edition=ENTERPRISE \
  --tier=db-g1-small --region="$REGION" --storage-type=SSD --storage-size=10 \
  --network="projects/$PROYECTO/global/networks/$RED" --no-assign-ip --ssl-mode=ENCRYPTED_ONLY \
  --backup-start-time=08:00 --enable-point-in-time-recovery --database-flags=max_connections=100 \
  --root-password="$(gcloud secrets versions access latest --secret=db-admin-password)"
source ~/tourismcloud/variables.sh   # carga DB_IP
echo "IP privada de Cloud SQL: $DB_IP"
```

### F2.2 Firestore

```bash
gcloud firestore databases create --location="$REGION" --type=firestore-native
# Las afirmaciones de identidad usadas se borran solas al vencer (campo expira_en).
gcloud firestore fields ttls update expira_en --collection-group=afirmaciones_usadas --enable-ttl --async
```

### F2.3 Cloud Storage

Un bucket por servicio con archivos: imágenes del catálogo y logos de las empresas. Sin acceso público directo:
los archivos se sirven a través de su servicio.

```bash
for b in catalogo backend; do
  bucket="$PROYECTO-$b"
  gcloud storage buckets create "gs://$bucket" --location="$REGION" \
    --uniform-bucket-level-access --public-access-prevention
  gcloud storage buckets add-iam-policy-binding "gs://$bucket" \
    --member="serviceAccount:$(sa "$b")" --role=roles/storage.objectUser >/dev/null && echo "$b usa gs://$bucket"
done
```

**Verificación F2:**

```bash
gcloud sql instances describe "$INSTANCIA_SQL" --format='value(state,settings.ipConfiguration.ipv4Enabled)'  # RUNNABLE False
gcloud firestore databases describe --format='value(type,locationId)'                                     # FIRESTORE_NATIVE us-central1
gcloud storage buckets list --format='value(name)'
```

---

## F3. Imágenes

```bash
cd ~ && rm -rf tourismcloud-ai
git clone --branch "$ETIQUETA" --depth 1 "$REPO_GIT" tourismcloud-ai
cd ~/tourismcloud-ai && git log -1 --format='%H %d'   # anotar el commit desplegado

gcloud artifacts repositories create tourismcloud --repository-format=docker --location="$REGION" \
  --description="Imágenes de TourismCloud AI"
# Construye las 6 imágenes en Cloud Build (unos 15 minutos) y las publica con la etiqueta de la versión.
gcloud builds submit --config cloudbuild.yaml \
  --substitutions="_REGION=$REGION,_REPOSITORIO=tourismcloud,_ETIQUETA=$ETIQUETA" .
```

**Verificación F3:**

```bash
gcloud artifacts docker images list "$IMAGENES" --include-tags --format='value(package.basename(),tags)'
# backend, catalogo-service, itinerary-service, ai-service, gateway y postgres-preparar con la etiqueta v3.0.0-alpha.10
```

Si Cloud Build responde con un error de permisos, la cuenta que usa para construir no puede escribir en Artifact
Registry: comparte el mensaje de error antes de cambiar permisos.

---

## F4. Bases de datos y migraciones

### F4.1 Variables de entorno de cada componente

Solo configuración no secreta; los secretos se añaden al desplegar con `--set-secrets`.

```bash
source ~/tourismcloud/variables.sh
cd ~/tourismcloud/entornos
VERSION="$(sed -n 's/^APP_VERSION=//p' ~/tourismcloud-ai/version.env)"

cat > comun.yaml <<EOF
APP_ENV: production
APP_DEBUG: "false"
APP_VERSION: "$VERSION"
LOG_CHANNEL: stderr
LOG_LEVEL: info
LOG_STDERR_FORMATTER: 'Monolog\Formatter\GoogleCloudLoggingFormatter'
SESSION_DRIVER: array
CACHE_STORE: database
QUEUE_CONNECTION: sync
DB_HOST: "$DB_IP"
DB_PORT: "5432"
DB_SSLMODE: require
EOF

{ cat comun.yaml; cat <<EOF
APACHE_MAX_WORKERS: "12"
APP_URL: "$URL_PUBLICA"
DB_DATABASE: tourism_catalogo
DB_USERNAME: catalogo_app
EOF
} > catalogo.yaml

{ cat comun.yaml; cat <<EOF
APACHE_MAX_WORKERS: "8"
DB_DATABASE: tourism_itinerary
DB_USERNAME: itinerary_app
CATALOGO_URL: "$(url catalogo)"
EOF
} > itinerary.yaml

{ cat comun.yaml; cat <<EOF
APACHE_MAX_WORKERS: "15"
SESSION_DRIVER: database
SESSION_SECURE_COOKIE: "true"
APP_NAME: TourismCloud AI
APP_URL: "$URL_PUBLICA"
APP_LOCALE: es
APP_FALLBACK_LOCALE: es
DB_DATABASE: tourism_backend
DB_USERNAME: backend_app
CATALOGO_URL: "$(url catalogo)"
CATALOGO_URL_PUBLICA: "$URL_PUBLICA"
ITINERARY_URL: "$(url itinerary)"
AI_SERVICE_URL: "$(url ai)"
GOOGLE_REDIRECT_URI: "$URL_PUBLICA/auth/google/callback"
MAIL_MAILER: smtp
MAIL_HOST: smtp.gmail.com
MAIL_PORT: "587"
MAIL_SCHEME: smtp
MAIL_FROM_NAME: TourismCloud AI
EOF
} > backend.yaml

# ai-service no usa base SQL: su caché local guarda el cortacircuitos y el límite por usuario (máximo 1 instancia).
cat > ai.yaml <<EOF
APP_ENV: production
APP_DEBUG: "false"
APP_VERSION: "$VERSION"
LOG_CHANNEL: stderr
LOG_LEVEL: info
LOG_STDERR_FORMATTER: 'Monolog\Formatter\GoogleCloudLoggingFormatter'
SESSION_DRIVER: array
CACHE_STORE: file
QUEUE_CONNECTION: sync
APACHE_MAX_WORKERS: "20"
CONTEXTO_CATALOGO_URL: "$(url catalogo)"
FIREBASE_PROJECT_ID: "$PROYECTO"
LLM_PROVEEDOR: gemini
LLM_RESPALDO: openai
EOF

cat > gateway.yaml <<EOF
GATEWAY_DESTINO_BACKEND: "$(url backend)"
GATEWAY_DESTINO_CATALOGO: "$(url catalogo)"
GATEWAY_HOST_ENVIADO: destino
GATEWAY_PROXIES_CONFIABLES: 169.254.0.0/16
EOF

# Tareas (migraciones y datos de demostración): rol dueño de cada base.
for s in backend catalogo itinerary; do
  sed "s/^DB_USERNAME: .*/DB_USERNAME: $s/" "$s.yaml" > "$s-tareas.yaml"
  printf 'DATOS_DEMO: "true"\n' >> "$s-tareas.yaml"
done
printf 'CATALOGO_DEMO_OPERADOR_ID: "1"\nCATALOGO_DEMO_PROVEEDOR_ID: "2"\nCATALOGO_DEMO_OPERADOR_ANDES_ID: "7"\n' >> catalogo-tareas.yaml
printf 'ITINERARY_DEMO_TURISTA_ID: "4"\n' >> itinerary-tareas.yaml
ls
```

Los identificadores de demostración son los de las cuentas que crea `BackendSeeder` (operador 1, proveedor 2,
turista 4, operador de la segunda empresa 7).

### F4.2 Preparar Cloud SQL

El Job crea, por servicio, la base, un **rol dueño** (solo migraciones y datos) y un **rol de aplicación**
(`<servicio>_app`, sin permiso para alterar tablas), con sus cupos de conexiones. Es repetible.

```bash
gcloud run jobs create postgres-preparar --image="$IMAGENES/postgres-preparar:$ETIQUETA" \
  --service-account="$(sa preparar)" $VPC --max-retries=0 --task-timeout=5m \
  --set-env-vars="PGHOST=$DB_IP,PGUSER=postgres,PGSSLMODE=require" \
  --set-secrets="$(secretos PGPASSWORD=db-admin-password \
    BACKEND_DB_PASSWORD=backend-db-password BACKEND_APP_DB_PASSWORD=backend-app-db-password \
    CATALOGO_DB_PASSWORD=catalogo-db-password CATALOGO_APP_DB_PASSWORD=catalogo-app-db-password \
    ITINERARY_DB_PASSWORD=itinerary-db-password ITINERARY_APP_DB_PASSWORD=itinerary-app-db-password)"
gcloud run jobs execute postgres-preparar --wait
registros postgres-preparar | grep '^preparar:'
```

### F4.3 Jobs de tareas y migraciones

Un Job por servicio con base SQL, con su imagen y el rol dueño. Ejecuta las migraciones; en la fase F8 el mismo
Job carga los datos de demostración.

```bash
crear_tareas() {   # crear_tareas SERVICIO IMAGEN SECRETOS [opciones extra]
  s="$1"; imagen="$2"; lista="$3"; shift 3
  gcloud run jobs create "$s-tareas" --image="$IMAGENES/$imagen:$ETIQUETA" \
    --service-account="$(sa "$s")" $VPC --max-retries=0 --task-timeout=10m \
    --env-vars-file="$HOME/tourismcloud/entornos/$s-tareas.yaml" --set-secrets="$lista" \
    --args=php,artisan,migrate,--force,--no-interaction "$@"
}
crear_tareas catalogo catalogo-service "$(secretos APP_KEY=catalogo-app-key DB_PASSWORD=catalogo-db-password \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret)"
crear_tareas itinerary itinerary-service "$(secretos APP_KEY=itinerary-app-key DB_PASSWORD=itinerary-db-password \
  ITINERARY_IDENTIDAD_FIRMADA_SECRET=itinerary-identidad-secret CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret)"
# El backend monta su bucket: el seeder guarda ahí el logo de la empresa.
crear_tareas backend backend "$(secretos APP_KEY=backend-app-key DB_PASSWORD=backend-db-password DEMO_PASSWORD=demo-password)" \
  --add-volume="name=archivos,type=cloud-storage,bucket=$BUCKET_BACKEND,mount-options=uid=33;gid=33" \
  --add-volume-mount=volume=archivos,mount-path=/var/www/html/storage/app

for s in backend catalogo itinerary; do gcloud run jobs execute "$s-tareas" --wait; done
```

**Verificación F4:**

```bash
for s in backend catalogo itinerary; do echo "== $s"; registros "$s-tareas" 60 | grep -E 'DONE|FAIL|Error' | tail -3; done
gcloud run jobs executions list --format='table(job,status.succeededCount,status.failedCount)' --limit=6
```

Las 3 ejecuciones deben tener `succeededCount` 1 y ningún fallo.

---

## F5. Servicios internos

Los microservicios tienen *ingress* interno: desde internet responden 404. El backend, el gateway e itinerary los
alcanzan por la VPC. Cada servicio limita sus procesos Apache (`APACHE_MAX_WORKERS`) a su concurrencia y sus
instancias máximas al presupuesto de conexiones (plan, sección 2.1).

```bash
gcloud run deploy catalogo --image="$IMAGENES/catalogo-service:$ETIQUETA" --service-account="$(sa catalogo)" \
  --ingress=internal --no-invoker-iam-check $SERVICIO --memory=1Gi --concurrency=12 --max-instances=2 --timeout=60 \
  --env-vars-file="$HOME/tourismcloud/entornos/catalogo.yaml" \
  --set-secrets="$(secretos APP_KEY=catalogo-app-key DB_PASSWORD=catalogo-app-db-password \
    CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret)" \
  --add-volume="name=archivos,type=cloud-storage,bucket=$BUCKET_CATALOGO,mount-options=uid=33;gid=33" \
  --add-volume-mount=volume=archivos,mount-path=/var/www/html/storage/app

gcloud run deploy itinerary --image="$IMAGENES/itinerary-service:$ETIQUETA" --service-account="$(sa itinerary)" \
  --ingress=internal --no-invoker-iam-check $SERVICIO --memory=1Gi --concurrency=8 --max-instances=2 --timeout=60 \
  --env-vars-file="$HOME/tourismcloud/entornos/itinerary.yaml" \
  --set-secrets="$(secretos APP_KEY=itinerary-app-key DB_PASSWORD=itinerary-app-db-password \
    ITINERARY_IDENTIDAD_FIRMADA_SECRET=itinerary-identidad-secret CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret)"

# ai-service se despliega primero en Cloud Run para validar todo el sistema dentro de GCP; en F7 pasa a AWS.
gcloud run deploy ai --image="$IMAGENES/ai-service:$ETIQUETA" --service-account="$(sa ai)" \
  --ingress=internal --no-invoker-iam-check $SERVICIO --memory=1Gi --concurrency=20 --max-instances=1 --timeout=120 \
  --env-vars-file="$HOME/tourismcloud/entornos/ai.yaml" \
  --set-secrets="$(secretos APP_KEY=ai-app-key AI_IDENTIDAD_FIRMADA_SECRET=ai-identidad-secret \
    GEMINI_API_KEY=?gemini-api-key OPENAI_API_KEY=?openai-api-key)"
```

**Verificación F5:**

```bash
gcloud run services list --format='table(metadata.name,status.conditions[0].status,status.url)'
for s in catalogo itinerary ai; do printf '%s desde internet: ' "$s"; curl -s -o /dev/null -w '%{http_code}\n' "$(url "$s")/up"; done
# Esperado: los 3 servicios en True y 404 desde internet (solo aceptan tráfico interno).
```

---

## F6. Entrada: backend y gateway

```bash
gcloud run deploy backend --image="$IMAGENES/backend:$ETIQUETA" --service-account="$(sa backend)" \
  --ingress=internal --no-invoker-iam-check $SERVICIO --memory=1Gi --concurrency=15 --max-instances=2 --timeout=120 \
  --env-vars-file="$HOME/tourismcloud/entornos/backend.yaml" \
  --set-secrets="$(secretos APP_KEY=backend-app-key DB_PASSWORD=backend-app-db-password \
    CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret ITINERARY_IDENTIDAD_FIRMADA_SECRET=itinerary-identidad-secret \
    AI_IDENTIDAD_FIRMADA_SECRET=ai-identidad-secret GOOGLE_CLIENT_ID=?google-client-id \
    GOOGLE_CLIENT_SECRET=?google-client-secret GOOGLE_MAPS_API_KEY=?google-maps-api-key \
    MAIL_USERNAME=?mail-username MAIL_FROM_ADDRESS=?mail-username MAIL_PASSWORD=?mail-password)" \
  --add-volume="name=archivos,type=cloud-storage,bucket=$BUCKET_BACKEND,mount-options=uid=33;gid=33" \
  --add-volume-mount=volume=archivos,mount-path=/var/www/html/storage/app

# El único servicio público. Cloud Run entrega HTTPS con certificado gestionado.
gcloud run deploy gateway --image="$IMAGENES/gateway:$ETIQUETA" --service-account="$(sa gateway)" \
  --ingress=all --allow-unauthenticated $SERVICIO --memory=256Mi --concurrency=80 --max-instances=2 --timeout=120 \
  --env-vars-file="$HOME/tourismcloud/entornos/gateway.yaml"
```

Si usas inicio de sesión con Google: en **APIs y servicios → Credenciales → cliente OAuth**, añade la URI de
redirección `<URL_PUBLICA>/auth/google/callback` y restringe la clave de Maps al dominio de `URL_PUBLICA`.

**Verificación F6:**

```bash
echo "$URL_PUBLICA"
curl -s "$URL_PUBLICA/gateway/salud"                                        # ok
curl -s -o /dev/null -w 'inicio: %{http_code}\n' "$URL_PUBLICA/"            # 200
curl -s -o /dev/null -w 'backend desde internet: %{http_code}\n' "$(url backend)/up"   # 404
# IP del cliente que registra el gateway: debe ser tu IP pública, no una 169.254.x.x (riesgo R6).
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="gateway"' \
  --limit=3 --freshness=10m --format='value(textPayload)'
```

---

## F7. ai-service en AWS

Se detallará antes de ejecutarla, cuando el sistema completo funcione en GCP (F8 superada). Resumen de lo que
hará: publicar la imagen de ai en Amazon ECR, crear la federación de identidades AWS → GCP (sin claves), el
servicio en ECS Express Mode con el filtro de IP de Cloud NAT, configurar `GATEWAY_CLAVE_SERVICIO` en el gateway y
cambiar `AI_SERVICE_URL` del backend. Hasta entonces, ai-service funciona en Cloud Run (F5).

---

## F8. Datos de demostración y pruebas de aceptación

### F8.1 Datos de demostración

En este orden: el catálogo referencia usuarios del backend e itinerarios consulta el catálogo en vivo.

```bash
for s in backend catalogo itinerary; do
  gcloud run jobs execute "$s-tareas" --args=php,artisan,db:seed,--force,--no-interaction --wait
done
for s in backend catalogo itinerary; do echo "== $s"; registros "$s-tareas" 60 | grep -E 'Seeder|FAIL|Error' | tail -3; done
```

Las cuentas de demostración (`admin@tourismcloud.test`, `operador@...`, `turista@...`) usan la contraseña del
secreto `demo-password`.

### F8.2 Pruebas de API (Newman) desde la VPC

El Job ejecuta el «Flujo de demostración» (53 peticiones) contra el gateway y los microservicios internos. Lee
la colección de la misma etiqueta en GitHub.

```bash
RAW="https://raw.githubusercontent.com/AngeloMR2002/tourismcloud-ai/$ETIQUETA/pruebas-api"
gcloud run jobs create pruebas-api --image=docker.io/postman/newman:6.1.3 --service-account="$(sa pruebas)" \
  $VPC --max-retries=0 --task-timeout=15m \
  --set-env-vars="COLECCION=$RAW/tourismcloud.postman_collection.json,ENTORNO=$RAW/local.postman_environment.json,GATEWAY_URL=$URL_PUBLICA,CATALOGO_URL=$(url catalogo),ITINERARY_URL=$(url itinerary),AI_URL=$(url ai),UMBRAL_MS=2000" \
  --set-secrets="$(secretos CATALOGO_SECRETO=catalogo-identidad-secret ITINERARY_SECRETO=itinerary-identidad-secret \
    AI_SECRETO=ai-identidad-secret DEMO_PASSWORD=demo-password)" \
  --command=sh \
  --args=-c,'newman run "$COLECCION" -e "$ENTORNO" --folder "Flujo de demostración" --env-var "gatewayUrl=$GATEWAY_URL" --env-var "catalogoUrl=$CATALOGO_URL" --env-var "itineraryUrl=$ITINERARY_URL" --env-var "aiUrl=$AI_URL" --env-var "catalogoSecreto=$CATALOGO_SECRETO" --env-var "itinerarySecreto=$ITINERARY_SECRETO" --env-var "aiSecreto=$AI_SECRETO" --env-var "demoPassword=$DEMO_PASSWORD" --env-var "umbralRespuestaMs=$UMBRAL_MS" --reporters cli --no-color'

# La primera ejecución despierta los servicios (arranque en frío); la que cuenta es la segunda.
gcloud run jobs execute pruebas-api --wait; gcloud run jobs execute pruebas-api --wait
registros pruebas-api 80 | grep -E 'requests|assertions|AssertionError'
```

Criterio (PA1): `requests` y `assertions` con 0 fallos en la segunda ejecución.

### F8.3 Resto de pruebas de aceptación

Se registran en la sección 10 del plan con fecha, versión y evidencia. Comandos de apoyo:

```bash
# PA3 HTTPS y cookies seguras
curl -sI "$URL_PUBLICA/login" | grep -iE '^HTTP|set-cookie' | sed 's/=[^;]*;/=…;/'
# PA4 Aislamiento: los microservicios no responden desde internet
for s in backend catalogo itinerary ai; do printf '%s: ' "$s"; curl -s -o /dev/null -w '%{http_code}\n' "$(url "$s")/up"; done
# PA5 Secretos: variables con valor en texto plano de cada servicio (ninguna debe ser una clave o contraseña;
# los secretos aparecen solo como referencias a Secret Manager y no se listan aquí)
for s in gateway backend catalogo itinerary ai; do
  echo "== $s: $(gcloud run services describe "$s" --format=json \
    | jq -r '[.spec.template.spec.containers[0].env[] | select(.value != null) | .name] | join(" ")')"
done
```

PA17 (el rol de aplicación no puede alterar tablas): un Job de una ejecución con `psql`, conectado como
`catalogo_app`, intenta borrar una tabla; PostgreSQL debe rechazarlo.

```bash
gcloud run jobs create postgres-verificar --image="$IMAGENES/postgres-preparar:$ETIQUETA" \
  --service-account="$(sa preparar)" $VPC --max-retries=0 --task-timeout=2m \
  --set-env-vars="PGHOST=$DB_IP,PGUSER=catalogo_app,PGDATABASE=tourism_catalogo,PGSSLMODE=require" \
  --set-secrets="$(secretos PGPASSWORD=catalogo-app-db-password)" \
  --command=psql --args=-c,'DROP TABLE destinos'
gcloud run jobs execute postgres-verificar --wait   # termina con error: es lo esperado
registros postgres-verificar 5 | grep -i 'must be owner'
```

---

## F9. Operación

### F9.1 Mantenimiento programado (Cloud Scheduler)

```bash
crear_mantenimiento() {   # crear_mantenimiento SERVICIO IMAGEN SECRETOS [opciones extra]
  s="$1"; imagen="$2"; lista="$3"; shift 3
  gcloud run jobs create "$s-mantenimiento" --image="$IMAGENES/$imagen:$ETIQUETA" --service-account="$(sa "$s")" \
    $VPC --max-retries=1 --task-timeout=10m --env-vars-file="$HOME/tourismcloud/entornos/$s.yaml" \
    --set-secrets="$lista" --args=php,artisan,mantenimiento:ejecutar,--no-interaction "$@"
  gcloud run jobs add-iam-policy-binding "$s-mantenimiento" --member="serviceAccount:$(sa programador)" \
    --role=roles/run.invoker >/dev/null
  gcloud scheduler jobs create http "$s-mantenimiento" --location="$REGION" --schedule='0 * * * *' \
    --time-zone=America/Lima --http-method=POST \
    --uri="https://run.googleapis.com/v2/projects/$PROYECTO/locations/$REGION/jobs/$s-mantenimiento:run" \
    --oauth-service-account-email="$(sa programador)"
}
crear_mantenimiento backend backend "$(secretos APP_KEY=backend-app-key DB_PASSWORD=backend-app-db-password)"
crear_mantenimiento itinerary itinerary-service "$(secretos APP_KEY=itinerary-app-key DB_PASSWORD=itinerary-app-db-password \
  ITINERARY_IDENTIDAD_FIRMADA_SECRET=itinerary-identidad-secret)"
# El catálogo limpia las cargas temporales de imágenes: monta su bucket.
crear_mantenimiento catalogo catalogo-service "$(secretos APP_KEY=catalogo-app-key DB_PASSWORD=catalogo-app-db-password \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET=catalogo-identidad-secret)" \
  --add-volume="name=archivos,type=cloud-storage,bucket=$BUCKET_CATALOGO,mount-options=uid=33;gid=33" \
  --add-volume-mount=volume=archivos,mount-path=/var/www/html/storage/app
```

Verificación (PA8): `gcloud scheduler jobs run backend-mantenimiento --location="$REGION"` y, un minuto después,
`registros backend-mantenimiento 10`.

### F9.2 Disponibilidad y alerta

```bash
gcloud monitoring uptime create tourismcloud-gateway --resource-type=uptime-url \
  --resource-labels="host=${URL_PUBLICA#https://},project_id=$PROYECTO" --protocol=https \
  --path=/gateway/salud --period=5 --timeout=10
```

La alerta se crea en la consola (**Monitoring → Alertas → Crear política**): condición «Uptime check failed» sobre
`tourismcloud-gateway`, con un canal de notificación por correo.

Prueba (PA9): se simula una caída cerrando el gateway a internet, se espera el correo de alerta y se restaura.

```bash
gcloud run services update gateway --ingress=internal   # caída simulada: internet recibe 404
# ...esperar el correo de alerta (unos 5-10 minutos)...
gcloud run services update gateway --ingress=all
```

### F9.3 Respaldo, restauración y reversión

```bash
# PA10: restaurar el respaldo más reciente en una instancia nueva (Genera costo mientras exista; borrarla al terminar).
gcloud sql backups list --instance="$INSTANCIA_SQL" --limit=1
gcloud sql instances clone "$INSTANCIA_SQL" tourismcloud-sql-restaurada
#   ...comparar conteos con el Job de psql apuntando a la IP de la copia, y luego:
gcloud sql instances delete tourismcloud-sql-restaurada

# PA11: volver a la revisión anterior de un servicio (inmediato).
gcloud run revisions list --service=backend --format='value(metadata.name)' --limit=2
gcloud run services update-traffic backend --to-revisions=<REVISION_ANTERIOR>=100
gcloud run services update-traffic backend --to-latest
```

---

## F10. Práctica de Kubernetes (GKE)

Se detallará al llegar a esta fase. El clúster se crea, se toman las evidencias y se elimina el mismo día.

---

## Actualizar a una nueva versión

1. `git push` de la nueva etiqueta desde el equipo de desarrollo.
2. En Cloud Shell: cambiar `ETIQUETA` en `~/tourismcloud/variables.sh`, volver a clonar y repetir F3.
3. Si hay migraciones: `gcloud run jobs update <servicio>-tareas --image=...:<etiqueta>` y ejecutarlas.
4. `gcloud run services update <servicio> --image=...:<etiqueta>` en el orden catalogo → itinerary → ai →
   backend → gateway. Cada despliegue crea una revisión nueva; la anterior queda disponible para revertir.

## Pausar y reanudar (control de costos)

```bash
# Pausar: Cloud SQL deja de cobrar cómputo (solo disco). Los servicios ya escalan a cero sin tráfico.
gcloud sql instances patch "$INSTANCIA_SQL" --activation-policy=NEVER
# Reanudar (unos minutos):
gcloud sql instances patch "$INSTANCIA_SQL" --activation-policy=ALWAYS
```

## Eliminar todo al cerrar el proyecto

En orden inverso a la creación: programaciones y comprobación de disponibilidad, servicios y Jobs de Cloud Run,
instancia de Cloud SQL, buckets, Firestore, secretos, Cloud NAT, router e IP estática, emparejamiento y rango
reservado, subred y red, repositorio de Artifact Registry y cuentas de servicio. La forma más segura es
**cerrar el proyecto** (`gcloud projects delete "$PROYECTO"`), que elimina todos sus recursos.
