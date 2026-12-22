# Manual de despliegue en Google Cloud

**Sistema:** TourismCloud AI · **Versión desplegada:** `v3.0.0-alpha.10` (backend `v3.0.0-alpha.31`, F6.16; catalogo-service `v3.0.0-alpha.27`, F6.12; gateway `v3.0.0-alpha.25`, F6.11; itinerary-service `v3.0.0-alpha.24`, F6.10; ai-service `v3.0.0-alpha.32` en Cloud Run, F6.17, y en AWS, F7.11) · **Plan asociado:**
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
# (el ID debe tener de 6 a 30 caracteres: la de ai es tc-ai-service).
sa() { case "$1" in ai) echo "tc-ai-service@$PROYECTO.iam.gserviceaccount.com" ;; *) echo "tc-$1@$PROYECTO.iam.gserviceaccount.com" ;; esac; }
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
# Últimas líneas de un Cloud Run Job (la hora más reciente), en orden cronológico: registros JOB [N]
registros() {
  gcloud logging read "resource.type=\"cloud_run_job\" AND resource.labels.job_name=\"$1\"" \
    --limit="${2:-40}" --freshness=1h --order=desc --format='value(textPayload)' | tac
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
# Google permite crear pocas cuentas por minuto: se espera entre una y otra.
for c in gateway backend catalogo itinerary ai-service preparar pruebas programador; do
  gcloud iam service-accounts create "tc-$c" --display-name="TourismCloud $c" && sleep 15
done
# ai-service lee y escribe en Firestore con su propia identidad (sin archivo de clave).
gcloud projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$(sa ai)" \
  --role=roles/datastore.user --condition=None >/dev/null
```

| Cuenta | Uso |
| --- | --- |
| `tc-gateway` | Servicio público `gateway` |
| `tc-backend`, `tc-catalogo`, `tc-itinerary` | Su servicio, sus tareas (migraciones y datos) y su mantenimiento |
| `tc-ai-service` | Servicio `ai` en Cloud Run; en la fase F7, la identidad que asume ai-service desde AWS |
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
# En un proyecto recién creado puede fallar con «Request had invalid authentication credentials»: Service
# Networking aún no está listo. Esperar 2 o 3 minutos y repetir solo este comando.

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
# Plan Pro con Mercado Pago (opcionales; se registran en F6.4, cuando existe la URL pública del webhook).
# secreto_escrito mercadopago-access-token
# secreto_escrito mercadopago-webhook-secret
```

Las credenciales de Google (cliente OAuth y clave de Maps) deben crearse en este mismo proyecto. Así el gasto de
Maps lo cubren el presupuesto y las alertas de F0, y la URI de redirección y las restricciones se administran aquí.
Como el cliente OAuth necesita la URL pública, en F1.3 se pueden registrar valores provisionales y reemplazarlos en
F6.1 con una nueva versión de cada secreto.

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
for s in demo-password mail-username mail-password google-client-id google-client-secret google-maps-api-key \
  mercadopago-access-token mercadopago-webhook-secret; do acceso "$s" backend; done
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

# El backend guarda la sesión en su base: se quita SESSION_DRIVER de comun.yaml para no repetir la clave.
{ grep -v '^SESSION_DRIVER:' comun.yaml; cat <<EOF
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
# Sin modelo, las indicaciones en texto libre responden 503: ai-service no puede llamar a Gemini.
GEMINI_MODEL: gemini-3.6-flash
GEMINI_MODELOS_AUTORIZADOS: gemini-3.6-flash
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
registros postgres-preparar 300 | grep '^preparar:'   # psql imprime muchas líneas: se piden 300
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
for s in backend catalogo itinerary; do echo "== $s"; registros "$s-tareas" 300 | grep -E 'DONE|FAIL|Error' | tail -3; done
gcloud run jobs executions list --format='table(metadata.name,status.succeededCount,status.failedCount)' --limit=6
```

Las 3 ejecuciones (el nombre empieza por el del Job) deben tener `succeededCount` 1; `failedCount` vacío equivale a 0.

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
    MAIL_USERNAME=?mail-username MAIL_FROM_ADDRESS=?mail-username MAIL_PASSWORD=?mail-password \
    MERCADOPAGO_ACCESS_TOKEN=?mercadopago-access-token MERCADOPAGO_WEBHOOK_SECRET=?mercadopago-webhook-secret)" \
  --add-volume="name=archivos,type=cloud-storage,bucket=$BUCKET_BACKEND,mount-options=uid=33;gid=33" \
  --add-volume-mount=volume=archivos,mount-path=/var/www/html/storage/app

# El único servicio público. Cloud Run entrega HTTPS con certificado gestionado.
# 512Mi: la segunda generación de Cloud Run no admite menos memoria.
gcloud run deploy gateway --image="$IMAGENES/gateway:$ETIQUETA" --service-account="$(sa gateway)" \
  --ingress=all --allow-unauthenticated $SERVICIO --memory=512Mi --concurrency=80 --max-instances=2 --timeout=120 \
  --env-vars-file="$HOME/tourismcloud/entornos/gateway.yaml"
```

### F6.1 Credenciales de Google del proyecto

La clave de Maps se usa solo en el navegador: aparece en el HTML y cualquiera puede copiarla. Por eso se restringe a
la URL pública y a las 3 APIs que usan las vistas: Maps JavaScript (mapas y marcadores), Places (New) en los
formularios y Routes en el mapa de paradas. Su valor pasa a Secret Manager sin mostrarse.

```bash
gcloud services enable maps-backend.googleapis.com places.googleapis.com routes.googleapis.com apikeys.googleapis.com
gcloud services api-keys create --display-name=tourismcloud-maps --allowed-referrers="$URL_PUBLICA/*" \
  --api-target=service=maps-backend.googleapis.com --api-target=service=places.googleapis.com \
  --api-target=service=routes.googleapis.com >/dev/null 2>&1 && echo "clave creada"
CLAVE_MAPS="$(gcloud services api-keys list --filter='displayName=tourismcloud-maps' --format='value(name)')"
gcloud services api-keys get-key-string "$CLAVE_MAPS" --format='value(keyString)' \
  | gcloud secrets versions add google-maps-api-key --data-file=-
```

El cliente OAuth se crea en la consola, en **APIs y servicios → Pantalla de consentimiento de OAuth** (Google Auth
Platform):

1. **Marca:** nombre `TourismCloud AI`, correo de asistencia y contacto del desarrollador. Sin logotipo, porque
   exigiría verificar la marca.
2. **Público:** Externo, en modo **Prueba**, con las cuentas autorizadas como usuarios de prueba. Para publicar la
   app, Google exige una página principal y una política de privacidad en un dominio autorizado propio, y un dominio
   `*.run.app` no se puede autorizar. Con un dominio propio se publica en F6.3.
3. **Clientes → Crear cliente:** aplicación web con la URI de redirección `<URL_PUBLICA>/auth/google/callback`.

```bash
read -rsp 'ID de cliente: ' v; echo; printf '%s' "$v" | gcloud secrets versions add google-client-id --data-file=-; unset v
read -rsp 'Secreto del cliente: ' v; echo; printf '%s' "$v" | gcloud secrets versions add google-client-secret --data-file=-; unset v
gcloud run services update backend --revision-suffix=credenciales-propias   # nueva revisión: lee la versión latest
# Tras probar el inicio de sesión con Google y los mapas, se desactivan las versiones provisionales:
for s in google-client-id google-client-secret google-maps-api-key; do gcloud secrets versions disable 1 --secret="$s" --quiet; done
```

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

### F6.2 Dominio propio (opcional)

Si se tiene un dominio propio, la aplicación puede publicarse en él, por ejemplo `https://tourismai.cloud`, en
lugar de la dirección `*.run.app`. Se usa la **asignación de dominios de Cloud Run**. Es gratuita, Google emite y
renueva el certificado HTTPS, y la dirección `run.app` sigue funcionando. Es una función en vista previa. Su
alternativa estable es un balanceador de carga global, que cuesta unos 18 USD al mes fijos.

Puntos a tener en cuenta:

- **Dirección principal.** Se recomienda el dominio raíz como dirección principal y `www` asignado al mismo
  gateway. `www` abre la aplicación, pero sus enlaces y la sesión llevan al dominio raíz, que es el `APP_URL`.
- **Antes de F4.1.** Si el dominio ya está listo antes de generar los archivos de entorno, basta con definir
  `URL_PUBLICA` con el dominio en `variables.sh` y omitir el punto 5.
- **Inicio de sesión con Google.** Con un dominio propio ya es posible publicar la app OAuth (F6.1), que con
  `*.run.app` debe quedarse en modo Prueba. Se hace en F6.3.
- **Correo.** Los registros `MX`, `NS` y `TXT` del proveedor no se tocan. Solo se reemplazan los registros `A`,
  `AAAA` y `CNAME` de la raíz y de `www`.

**1. Verificar el dominio.** Se hace una vez y cubre todos los subdominios. Debe hacerlo la misma cuenta de Google
del proyecto.

```bash
DOMINIO="tourismai.cloud"
gcloud domains verify "$DOMINIO"   # abre Google Search Console: propiedad de tipo «Dominio»
```

Search Console entrega un registro `TXT` (`google-site-verification=...`) que se añade en la zona DNS del
proveedor sobre el dominio raíz. En OVH, la raíz se indica con `@` en el campo de subdominio. Después se pulsa
**Verificar**. **Ese registro no se borra nunca**: si desaparece, Google retira la verificación y el certificado
deja de renovarse.

```bash
dig +short TXT "$DOMINIO"
gcloud domains list-user-verified   # debe listar el dominio
```

**2. Asignar el dominio y `www` al gateway**

```bash
for d in "$DOMINIO" "www.$DOMINIO"; do
  gcloud beta run domain-mappings create --service=gateway --domain="$d" --region="$REGION"
done
for d in "$DOMINIO" "www.$DOMINIO"; do
  echo "== $d"
  gcloud beta run domain-mappings describe --domain="$d" --region="$REGION" --format=json \
    | jq -r '.status.resourceRecords[] | "\(.type)\t\(.name // "@")\t\(.rrdata)"'
done
```

Google pide, para la raíz, 4 registros `A` (`216.239.32.21`, `216.239.34.21`, `216.239.36.21` y `216.239.38.21`)
y 4 `AAAA` (`2001:4860:4802:32::15`, `:34::15`, `:36::15` y `:38::15`), y para `www`, un `CNAME` a
`ghs.googlehosted.com.`.

**3. Registros DNS en el proveedor.** En OVH, en **Web Cloud → Nombres de dominio → dominio → Zona DNS**:

1. Eliminar los registros por defecto que apuntan a la página de bienvenida del proveedor. Son todos los `A` y
   `AAAA` de la raíz y **todas** las filas de `www`, incluido el `TXT "3|welcome"`. Un `CNAME` no puede compartir
   subdominio con ningún otro registro. Si queda alguno, OVH lo rechaza con «A CNAME record cannot share its
   subdomain with any other record».
2. Añadir los 8 registros de la raíz (subdominio `@`) y el `CNAME` de `www`. El destino del `CNAME` lleva el
   **punto final** (`ghs.googlehosted.com.`); sin él, OVH le añade el dominio y el registro queda mal.

```bash
dig +short A "$DOMINIO"; dig +short AAAA "$DOMINIO"; dig +short CNAME "www.$DOMINIO"
# Solo deben aparecer las direcciones de Google: ninguna IP del proveedor.
```

**4. Esperar el certificado.** Tarda de 15 a 60 minutos desde que el DNS es correcto.

```bash
for d in "$DOMINIO" "www.$DOMINIO"; do
  printf '%s: ' "$d"
  gcloud beta run domain-mappings describe --domain="$d" --region="$REGION" --format=json \
    | jq -r '[.status.conditions[] | "\(.type)=\(.status)"] | join(" ")'
done
curl -s "https://$DOMINIO/gateway/salud"; echo   # ok cuando hay certificado
```

Los estados avanzan así:

| Etapa | Estados | Significado |
| --- | --- | --- |
| DNS correcto, certificado en curso | `DomainRoutable=True`, `CertificateProvisioned=Unknown`, `Retry=True` | Normal: Google sigue intentando emitir el certificado |
| Listo | `Ready=True` en ambos dominios | Se puede pasar al punto 5 |

Si pasada una hora sigue en `Unknown` o aparece `False`, el motivo se ve con
`jq -r '.status.conditions[] | select(.status != "True") | "\(.type): \(.message)"'`.

**No se cambia la URL de la aplicación antes de `Ready=True`**: los enlaces y el inicio de sesión llevarían a una
dirección sin certificado.

**5. Cambiar la URL pública de la aplicación**

```bash
ANTES="$URL_PUBLICA"; NUEVA="https://$DOMINIO"
sed -i "s|^export URL_PUBLICA=.*|export URL_PUBLICA=\"$NUEVA\"|" ~/tourismcloud/variables.sh
sed -i "s|$ANTES|$NUEVA|g" ~/tourismcloud/entornos/*.yaml
source ~/tourismcloud/variables.sh; U="$URL_PUBLICA"

gcloud run services update catalogo --update-env-vars="APP_URL=$U"
gcloud run services update backend --update-env-vars="APP_URL=$U,CATALOGO_URL_PUBLICA=$U,GOOGLE_REDIRECT_URI=$U/auth/google/callback"
for j in catalogo-tareas catalogo-mantenimiento; do gcloud run jobs update "$j" --update-env-vars="APP_URL=$U"; done
for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --update-env-vars="APP_URL=$U,CATALOGO_URL_PUBLICA=$U,GOOGLE_REDIRECT_URI=$U/auth/google/callback"
done
gcloud run jobs update pruebas-api --update-env-vars="GATEWAY_URL=$U"

# Clave de Maps: la lista de sitios se reemplaza entera.
CLAVE_MAPS="$(gcloud services api-keys list --filter='displayName=tourismcloud-maps' --format='value(name)')"
gcloud services api-keys update "$CLAVE_MAPS" \
  --allowed-referrers="$U/*,https://www.$DOMINIO/*,$(url gateway)/*" >/dev/null && echo "referentes actualizados"
```

En el cliente OAuth (**Google Auth Platform → Clientes**) se añade la URI de redirección
`https://<dominio>/auth/google/callback` y se conserva la de `run.app`.

**Verificación:** se repite la verificación de F6 con la nueva `URL_PUBLICA`, que incluye la IP real del cliente
en los registros del gateway, ya que la asignación de dominio pasa por otra capa de Google. También se repiten
PA3 y Newman (F8.2), y en el navegador se prueban el inicio de sesión (cuentas demo y Google) y un mapa.

### F6.3 Publicar el inicio de sesión con Google (requiere F6.2)

En modo Prueba solo entran con Google las cuentas de la lista de usuarios de prueba. Para publicar la app, Google
exige 3 cosas: una página principal, una política de privacidad en el mismo dominio y ese dominio autorizado. Con
los permisos básicos (`openid`, `email` y `profile`) no hace falta pasar por la verificación de Google. Desde
`v3.0.0-alpha.13`, el backend incluye la política en `/privacidad`, enlazada desde el pie de página y desde las
pantallas de inicio de sesión. Su correo de contacto es `MAIL_FROM_ADDRESS` (secreto `mail-username`).

**1. Construir y desplegar solo el backend con la versión nueva.** Los demás servicios no cambian.

```bash
NUEVA="v3.0.0-alpha.13"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA"
cat > /tmp/backend-build.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
images: ["$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/backend-build.yaml .

V="${NUEVA#v}"
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
curl -s -o /dev/null -w 'privacidad: %{http_code}\n' "$URL_PUBLICA/privacidad"
curl -s "$URL_PUBLICA/" | grep -o "href=\"$URL_PUBLICA/privacidad\"" | head -1
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `privacidad: 200`, el enlace en la portada y la versión nueva en `/api/version`.

**2. Publicar la app (consola, Google Auth Platform):**

1. **Marca:** página principal `https://<dominio>`, política de privacidad `https://<dominio>/privacidad` y, en
   **Dominios autorizados**, el dominio, que ya está verificado por F6.2. Sin logotipo: exigiría verificar la
   marca.
2. **Público:** **Publicar app** y confirmar. El estado pasa a **En producción**.

Prueba: iniciar sesión con Google con una cuenta que **no** esté en la lista de usuarios de prueba.

### F6.4 RUC y plan Pro con Mercado Pago (backend `v3.0.0-alpha.17`)

Incluye `v3.0.0-alpha.15` (RUC y planes), `v3.0.0-alpha.16` (suscripción con Mercado Pago) y `v3.0.0-alpha.17`
(con Pro, logo y color en el portal y edición de los datos de la empresa). Solo cambia el
backend, con dos migraciones; el gateway ya reenvía la ruta pública del webhook.

**1. Preparar Mercado Pago (navegador, modo de prueba).** Un integrante del grupo, con su cuenta de Mercado Pago
**Perú**, en [Tus integraciones](https://www.mercadopago.com.pe/developers/panel/app):

1. **Cuentas de prueba:** crear dos, ambas con país **Perú** (no se puede cambiar después): **Vendedor** y
   **Comprador**. Anotar sus usuarios y contraseñas en un lugar privado.
2. Abrir una ventana de incógnito, iniciar sesión **con el vendedor de prueba** y crear ahí la aplicación
   «TourismCloud AI» (pagos online o suscripciones). Sus credenciales son las de la cuenta de prueba: copiar el
   **Access Token**, aunque el panel lo muestre como credencial de producción.
3. En esa aplicación, **Webhooks → Configurar notificaciones**: URL `https://<dominio>/webhooks/mercadopago`,
   eventos de **planes y suscripciones** (`subscription_preapproval` y `subscription_authorized_payment`).
   Guardar y copiar la **clave secreta** que se genera.

**2. Registrar los secretos (Cloud Shell).** Se escriben en el aviso de `secreto_escrito`; nunca en un chat.

```bash
secreto_escrito mercadopago-access-token     # Access Token del vendedor de prueba
secreto_escrito mercadopago-webhook-secret   # clave secreta del webhook
for s in mercadopago-access-token mercadopago-webhook-secret; do acceso "$s" backend; done
```

**3. Construir la imagen.** Igual que en el paso 1 de F6.3, con `NUEVA="v3.0.0-alpha.17"` y hasta
`gcloud builds submit` inclusive.

**4. Migrar, completar los datos de la empresa y desplegar.** El orden importa: primero se migra, porque el
código nuevo lee las columnas nuevas; la revisión anterior sigue funcionando con la base migrada.

```bash
V="${NUEVA#v}"
for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run jobs execute backend-tareas --wait
gcloud run jobs execute backend-tareas --wait \
  --args=php,artisan,db:seed,--class=EmpresaSeeder,--force,--no-interaction
registros backend-tareas 300 | grep -E 'DONE|EmpresaSeeder|FAIL|Error' | tail -5

gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V" \
  --update-secrets=MERCADOPAGO_ACCESS_TOKEN=mercadopago-access-token:latest,MERCADOPAGO_WEBHOOK_SECRET=mercadopago-webhook-secret:latest
curl -s "$URL_PUBLICA/api/version"; echo
curl -s -o /dev/null -w 'webhook sin firma: %{http_code}\n' -X POST "$URL_PUBLICA/webhooks/mercadopago?data.id=1&type=subscription_preapproval"
```

Lo esperado: las migraciones `add_ruc_y_plan_to_organizaciones` y `add_suscripcion_mercadopago_to_organizaciones`
en `DONE`, `EmpresaSeeder` terminado, la versión nueva en `/api/version` y `webhook sin firma: 401`. `--args`
solo cambia esa ejecución: el Job sigue migrando por defecto. El seeder solo completa el RUC, el WhatsApp y el
correo de Antonella Tours si están vacíos.

**5. Prueba de pago (navegador):**

1. Como administrador de la empresa, en **Mi empresa**: el plan es Gratis («Personal activo: N de 3»), los datos
   se ven pero el formulario está deshabilitado, y el portal (`/e/<empresa>`) muestra la apariencia estándar,
   sin el logo ni el color de la empresa.
2. En **Correo de tu cuenta de Mercado Pago**, escribir el correo del **comprador de prueba** y pulsar
   **Suscribirse al plan Pro**. En la página de Mercado Pago, iniciar sesión con el comprador de prueba y pagar con
   una tarjeta de prueba de Perú (documentación de Mercado Pago, sección **Tarjetas de prueba**), con `APRO` como
   nombre del titular para que el pago se apruebe.
3. Al volver, el plan debe ser **Pro** con la suscripción **Activa** y la fecha del próximo cobro; el formulario
   de **Mi empresa** se habilita y el portal vuelve a mostrar el logo y el color. Si aún figura
   «Pago pendiente», recargar en unos segundos: el aviso del webhook la actualiza.
4. Como administrador de la plataforma, en **Empresas**: el plan Pro y «Suscripción en Mercado Pago: Activa».
5. **Cancelar la suscripción** desde **Mi empresa**: queda «Cancelada» y el plan Pro sigue hasta su fecha.

Avisos recibidos y rechazados:

```bash
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="backend" AND "Mercado Pago"' \
  --limit=10 --freshness=1h --format='value(timestamp,textPayload,jsonPayload.message)'
```

Sin líneas es lo normal: solo se registran los avisos rechazados y los errores al consultar la API.

---

### F6.5 Firma de los avisos detrás del gateway (backend y gateway `v3.0.0-alpha.18`)

En F6.4, la simulación del panel de Mercado Pago respondió 401: el gateway reemplazaba la cabecera `X-Request-ID`
que Mercado Pago usa en su firma. Desde `v3.0.0-alpha.18` el gateway reenvía la original en `X-Request-ID-Cliente`.
Se construyen y despliegan el backend y el gateway; no hay migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.18"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha18.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/gateway:$NUEVA", "docker/gateway"]
    waitFor: ["-"]
images: ["$IMAGENES/backend:$NUEVA", "$IMAGENES/gateway:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha18.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services update gateway --image="$IMAGENES/gateway:$NUEVA"
curl -s "$URL_PUBLICA/api/version"; echo
curl -s -o /dev/null -w 'salud: %{http_code}\n' "$URL_PUBLICA/gateway/salud"
curl -s -o /dev/null -w 'webhook sin firma: %{http_code}\n' -X POST "$URL_PUBLICA/webhooks/mercadopago?data.id=1&type=subscription_preapproval"
```

Lo esperado: `3.0.0-alpha.18`, `salud: 200` y `webhook sin firma: 401`. Luego, en el panel de Mercado Pago,
**Simular notificación** del evento de suscripciones debe responder **503**: la firma es válida y el backend pide
reintentar porque la suscripción simulada (`123456`) no existe. Un 401 indica que la clave del webhook registrada
no es la de esa aplicación.

---

### F6.6 Respaldo para la demostración del plan Pro

El antifraude del entorno de prueba de Mercado Pago puede rechazar los pagos con tarjeta
(`cc_rejected_high_risk`). Para mostrar el plan Pro de todos modos, el backend (desde `v3.0.0-alpha.19`) tiene un
comando sin botón en la interfaz, que se ejecuta con el Job de tareas y queda en los registros. Requiere el backend
en `v3.0.0-alpha.19` (paso 1 de F6.3 con esa etiqueta, más la actualización de los Jobs y del servicio).

```bash
# Activar Pro por 30 días (por slug o ID de la empresa)
gcloud run jobs execute backend-tareas --wait --args=php,artisan,planes:activar-pro,antonella-tours,--dias=30
# Volver a Gratis después de la demostración
gcloud run jobs execute backend-tareas --wait --args=php,artisan,planes:activar-pro,antonella-tours,--revertir
registros backend-tareas 50 | grep -E 'demostración|No existe|días' | tail -2
```

El comando no toca la suscripción de Mercado Pago. Si después se aprueba un pago real de prueba, el aviso extiende
el plan desde la fecha del próximo cobro.

---

### F6.7 Planes para turistas (backend `v3.0.0-alpha.20`)

Agrega el límite semanal de itinerarios con IA y el plan Pro del turista (S/9.90 al mes). Incluye el comando de
respaldo de `v3.0.0-alpha.19`. Solo cambia el backend; tiene una migración y no necesita secretos nuevos: usa los
de Mercado Pago de F6.4.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.20"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha20.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
images: ["$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha20.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
# Migración (argumentos por defecto del Job): columnas de plan en usuarios y tabla generaciones_ia.
gcloud run jobs execute backend-tareas --wait
registros backend-tareas 50 | grep -E 'add_plan_ia_to_usuarios|FAIL|Error' | tail -2
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
curl -s -o /dev/null -w 'mi-plan sin sesión: %{http_code}\n' "$URL_PUBLICA/mi-plan"
```

Los registros de Cloud Logging tardan unos segundos: si la búsqueda sale vacía, repítela. Lo esperado: la
migración `add_plan_ia_to_usuarios` en `DONE`, `3.0.0-alpha.20` y `mi-plan sin sesión: 302`
(redirige al inicio de sesión). Después, con la cuenta de un turista: **Mi plan** muestra «Esta semana: 0 de 3» y
el botón de suscripción por S/9.90; tras 3 propuestas generadas, la cuarta se rechaza con la fecha de renovación.

Respaldo para la demostración del plan Pro del turista:

```bash
gcloud run jobs execute backend-tareas --wait --args=php,artisan,planes:activar-pro,--turista,<correo-del-turista>,--dias=30
gcloud run jobs execute backend-tareas --wait --args=php,artisan,planes:activar-pro,--turista,<correo-del-turista>,--revertir
```

---

### F6.8 Precio de referencia en dólares (backend `v3.0.0-alpha.21`)

Solo cambia el backend y no hay migraciones. Se usan los comandos de F6.7 con `NUEVA="v3.0.0-alpha.21"` y el
archivo `/tmp/build-alpha21.yaml`, **sin** ejecutar la migración (`gcloud run jobs execute backend-tareas --wait`).
Lo esperado: `/api/version` responde `3.0.0-alpha.21`; en «Mi plan» y en «Mi empresa», debajo del botón de
suscripción aparece «≈ USD … al mes (tasa referencial …)», y al elegir USD en el selector de moneda el precio del
plan sigue en soles.

---

### F6.9 Mejoras de la generación con IA (backend y ai-service `v3.0.0-alpha.23`)

Aviso de carga al generar, mensaje que pide el año en las fechas de las indicaciones y la variable de federación
de `v3.0.0-alpha.22`. Se construyen el backend y ai-service; no hay migraciones. ai-service sigue en Cloud Run
hasta F7, con el modelo de Gemini configurado (`GEMINI_MODEL`, agregado el 20/12/2026).

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.23"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha23.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/ai-service:$NUEVA", "ai-service"]
    waitFor: ["-"]
images: ["$IMAGENES/backend:$NUEVA", "$IMAGENES/ai-service:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha23.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services update ai --image="$IMAGENES/ai-service:$NUEVA" \
  --update-env-vars="APP_VERSION=$V,GEMINI_MODEL=gemini-3.6-flash,GEMINI_MODELOS_AUTORIZADOS=gemini-3.6-flash"
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `3.0.0-alpha.23`. En el navegador, al pulsar **Generar propuesta** aparece el aviso «Generando tu
itinerario…»; con indicaciones sin año («del 24 al 29 de diciembre»), el mensaje pide incluir el año.

### F6.10 Viajes atendidos (backend e itinerary-service `v3.0.0-alpha.24`)

Un viaje que la agencia ya atendió no se puede retirar y el turista lo ve como «Atendido por la agencia». Se
construyen el backend e itinerary-service; no hay migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.24"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha24.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/itinerary-service:$NUEVA", "itinerary-service"]
    waitFor: ["-"]
images: ["$IMAGENES/backend:$NUEVA", "$IMAGENES/itinerary-service:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha24.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services update itinerary --image="$IMAGENES/itinerary-service:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `3.0.0-alpha.24`. En el navegador, como turista, un viaje atendido muestra la etiqueta verde
«Atendido por la agencia» en «Mis itinerarios» y en el detalle, sin el botón «Retirar envío». Un viaje enviado y
aún no atendido sigue mostrando el botón.

### F6.11 Portadas de destinos (catalogo-service, backend y gateway `v3.0.0-alpha.25`)

Cada empresa sube la portada de sus destinos y la ve en la tarjeta del destino de su portal; el botón de la
portada pasa a «Explorar atractivos». Se construyen catalogo-service, el backend y el gateway. El catálogo tiene
una migración (columna `imagen_portada` y tabla `destino_cargas`) que va antes de actualizar su servicio. Las
portadas se guardan en el bucket del catálogo, como las demás imágenes.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.25"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha25.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/catalogo-service:$NUEVA", "catalogo-service"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
    waitFor: ["-"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/gateway:$NUEVA", "docker/gateway"]
    waitFor: ["-"]
images: ["$IMAGENES/catalogo-service:$NUEVA", "$IMAGENES/backend:$NUEVA", "$IMAGENES/gateway:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha25.yaml .

# Catálogo: Jobs con la imagen nueva, migración (argumentos por defecto del Job) y después el servicio.
for j in catalogo-tareas catalogo-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/catalogo-service:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run jobs execute catalogo-tareas --wait
registros catalogo-tareas 50 | grep -E 'add_imagen_portada_to_destinos|FAIL|Error' | tail -2
gcloud run services update catalogo --image="$IMAGENES/catalogo-service:$NUEVA" --update-env-vars="APP_VERSION=$V"

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services update gateway --image="$IMAGENES/gateway:$NUEVA"
curl -s "$URL_PUBLICA/api/version"; echo
curl -s -o /dev/null -w 'salud: %{http_code}\n' "$URL_PUBLICA/gateway/salud"
curl -s -o /dev/null -w 'portada inexistente: %{http_code}\n' "$URL_PUBLICA/storage/destinos/portadas/no-existe.png"
```

Los registros de Cloud Logging tardan unos segundos: si la búsqueda sale vacía, repítela. Lo esperado: la
migración `add_imagen_portada_to_destinos` en `DONE`, `3.0.0-alpha.25`, `salud: 200` y `portada inexistente: 404`
(la respuesta llega desde el catálogo, no desde el backend). Después, como administrador de la empresa: en
**Destinos → Editar**, sube una portada y guarda; la tarjeta del destino en el portal de la empresa
(`/e/<empresa>`) muestra la imagen, y el botón junto al título dice «Explorar atractivos».

### F6.12 Portadas de más de 2 MB (catalogo-service y backend `v3.0.0-alpha.27`)

PHP descartaba los archivos de más de 2 MB (valor de serie de `upload_max_filesize`) antes de validarlos, y la
pantalla mostraba `validation.uploaded`. Las imágenes del backend y del catálogo fijan ahora 5 MB por archivo y
10 MB por petición, el mismo límite que el gateway. Se construyen catalogo-service y el backend; no hay
migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.27"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha27.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/catalogo-service:$NUEVA", "catalogo-service"]
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
    waitFor: ["-"]
images: ["$IMAGENES/catalogo-service:$NUEVA", "$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha27.yaml .

for j in catalogo-tareas catalogo-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/catalogo-service:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update catalogo --image="$IMAGENES/catalogo-service:$NUEVA" --update-env-vars="APP_VERSION=$V"

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `3.0.0-alpha.27`. Después, como administrador de la empresa, en **Destinos → Editar** se sube una
portada de entre 2 y 5 MB y se guarda; la tarjeta del destino la muestra. Una imagen de más de 5 MB se rechaza
con un mensaje legible, no con `validation.uploaded`.

### F6.13 Respaldo de la IA y datos personales (ai-service `v3.0.0-alpha.28`)

Correcciones de la prueba E7 del protocolo de evaluación de la IA. Si Gemini falla por un motivo pasajero y OpenAI,
el respaldo, no tiene clave o modelo (como en este despliegue), se genera la propuesta con los campos del
formulario en lugar de responder 503. Además, los correos y teléfonos de las indicaciones se ocultan antes de
enviarlas al modelo. Se construye solo ai-service; no hay migraciones ni Jobs.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.28"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha28.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/ai-service:$NUEVA", "ai-service"]
images: ["$IMAGENES/ai-service:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha28.yaml .

gcloud run services update ai --image="$IMAGENES/ai-service:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services describe ai --format='value(status.latestReadyRevisionName,spec.template.spec.containers[0].image)'
gcloud run services describe ai --format=json | grep -A1 '"APP_VERSION"' | grep value
curl -s -o /dev/null -w 'salud: %{http_code}\n' "$URL_PUBLICA/gateway/salud"
```

`/api/version` lo responde el backend, que no cambia: la versión de ai se comprueba en su revisión. Lo esperado:
la revisión nueva con la imagen `ai-service:v3.0.0-alpha.28`, `APP_VERSION` en `3.0.0-alpha.28` y `salud: 200`. La
imagen de AWS (F7) sigue en `v3.0.0-alpha.26`, detenida.

### F6.14 Operador activo y Mercado Pago en la privacidad (backend `v3.0.0-alpha.29`)

Al asignar un operador turístico a un destino, el backend exige que la cuenta esté activa (RF-D04), y
`/privacidad` incluye a Mercado Pago entre los proveedores que tratan datos (brecha B5 de la política de
retención). Se construye solo el backend; no hay migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.29"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha29.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
images: ["$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha29.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
curl -s "$URL_PUBLICA/privacidad" | grep -o 'Mercado Pago: procesa el pago de las suscripciones' | head -1
```

Lo esperado: `3.0.0-alpha.29` y la línea «Mercado Pago: procesa el pago de las suscripciones». En el formulario de
un destino, el selector de operadores solo muestra cuentas activas.

### F6.15 Avisos de cuenta desactivada y rol de plataforma (backend `v3.0.0-alpha.30`)

Una cuenta desactivada con la sesión abierta que intenta publicar o eliminar una reseña vuelve a la página del
lugar con un aviso, en lugar de un 403. La cabecera muestra «Admin. de plataforma» bajo el nombre del
administrador de la plataforma. Se construye solo el backend; no hay migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.30"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha30.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
images: ["$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha30.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `3.0.0-alpha.30`. Como `plataforma@tourismcloud.test`, la cabecera muestra «Admin. de plataforma»
bajo el nombre.

### F6.16 Catálogo con una cuenta desactivada (backend `v3.0.0-alpha.31`)

Completa F6.15: con la cuenta desactivada y la sesión abierta, las páginas del catálogo se muestran (antes
respondían 403 porque el botón «Agregar a mi itinerario» consultaba itinerary-service), y el botón de favoritos
indica que la cuenta está desactivada. Se construye solo el backend; no hay migraciones.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.31"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha31.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/backend:$NUEVA", "backend"]
images: ["$IMAGENES/backend:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha31.yaml .

for j in backend-tareas backend-mantenimiento; do
  gcloud run jobs update "$j" --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
done
gcloud run services update backend --image="$IMAGENES/backend:$NUEVA" --update-env-vars="APP_VERSION=$V"
curl -s "$URL_PUBLICA/api/version"; echo
```

Lo esperado: `3.0.0-alpha.31`. Con una cuenta de turista desactivada y su sesión abierta, la página de un
atractivo se muestra; el favorito responde «Tu cuenta está desactivada, así que no puedes guardar favoritos.» y la
reseña vuelve a la página con el aviso de cuenta desactivada.

### F6.17 Máximo de visitas por día y tokens de la IA (ai-service `v3.0.0-alpha.32`)

Si las indicaciones fijan un máximo de atractivos o actividades por día, Gemini lo extrae como
`max_visitas_por_dia` y el optimizador no lo supera; el reparto entre días equilibra primero el número de visitas.
Además, el historial de cada generación en Firestore guarda los tokens de entrada, salida y razonamiento de cada
llamada al modelo (`intentos_llm[].tokens`) y su total (`tokens_llm`). Se construye solo ai-service; no hay
migraciones ni Jobs.

```bash
source ~/tourismcloud/variables.sh
NUEVA="v3.0.0-alpha.32"; V="${NUEVA#v}"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$NUEVA" && git log -1 --format='%h %s'
cat > /tmp/build-alpha32.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/ai-service:$NUEVA", "ai-service"]
images: ["$IMAGENES/ai-service:$NUEVA"]
EOF
gcloud builds submit --config=/tmp/build-alpha32.yaml .

gcloud run services update ai --image="$IMAGENES/ai-service:$NUEVA" --update-env-vars="APP_VERSION=$V"
gcloud run services describe ai --format='value(status.latestReadyRevisionName,spec.template.spec.containers[0].image)'
gcloud run services describe ai --format=json | grep -A1 '"APP_VERSION"' | grep value
curl -s -o /dev/null -w 'salud: %{http_code}\n' "$URL_PUBLICA/gateway/salud"
```

Lo esperado: la revisión nueva con la imagen `ai-service:v3.0.0-alpha.32`, `APP_VERSION` en `3.0.0-alpha.32` y
`salud: 200`. Para comprobar el cambio, generar con indicaciones que pidan «no más de tres atractivos por día»:
ningún día supera 3 visitas (atractivos y actividades cuentan por igual). Los tokens se leen del historial con un
script que pide a Firestore solo los campos `tipo`, `estado`, `created_at` e `historial` (máscara de campos), sin la
entrada del turista ni el resultado. La imagen de AWS (F7) sigue en `v3.0.0-alpha.28`, detenida.

---

## F7. ai-service en AWS

ai-service pasa de Cloud Run a **Amazon ECS Express Mode** en `us-east-2` (Ohio; decisión AD-01). Esta sección es una
**primera versión**: se ajustará con lo que se encuentre al ejecutarla, como las fases anteriores.

```mermaid
flowchart LR
  BE["backend (Cloud Run)"] -- "HTTPS + JWT ai-v1" --> NAT["Cloud NAT · 136.64.158.117"]
  NAT --> ALB["Balanceador de ECS Express<br/>solo admite la IP de NAT"]
  ALB --> AI["ai-service (Fargate)"]
  AI -- "X-Clave-Servicio" --> GW["gateway → catálogo"]
  AI -- "federación de identidades" --> FS["Firestore"]
  AI --> LLM["Gemini / OpenAI"]
```

Cada bloque indica dónde se ejecuta: **Cloud Shell de GCP** o **CloudShell de AWS** (consola de AWS, icono de
terminal arriba a la derecha, región `us-east-2`). Los valores de los secretos nunca se pegan en el chat.

### F7.0 Requisitos

| Requisito | Estado |
| --- | --- |
| Sistema completo funcionando en GCP | Hecho (F1 a F6.8). El plan recomienda pasar F8 antes, para aislar los problemas de la segunda nube |
| Cuenta de AWS con facturación (créditos de cuenta nueva) | Hecho: plan Free con 120 USD de créditos (F7.1) |
| ai-service que lea la federación desde la variable `GOOGLE_CREDENCIALES_FEDERACION` | Hecho en `v3.0.0-alpha.22`; el alcance de la federación se corrigió en `v3.0.0-alpha.26` (F7.4 construye esa imagen) |
| Cloud NAT con IP fija `136.64.158.117` y backend con `--vpc-egress=all-traffic` | Hecho (F1.2 y F5) |
| Secreto `gateway-clave-servicio` con acceso para el gateway | Hecho (F1.3) |

**Federación sin archivos.** La configuración de la federación (un JSON sin secretos) llega a ai-service por la
variable `GOOGLE_CREDENCIALES_FEDERACION`, desde `v3.0.0-alpha.22`: la imagen es la misma en las dos nubes y no
hace falta copiar archivos. Solo acepta el tipo `external_account`; una clave de cuenta de servicio se rechaza.

**Costo.** Mientras el servicio exista, AWS cobra el balanceador, la tarea de Fargate (0,5 vCPU y 1 GB) y las IP
públicas aunque no haya tráfico: ≈ 45–50 USD al mes según el plan (sección 9), cubiertos con los créditos. Se
crea para las pruebas y la demostración, y se elimina después (F7.9).

---

### F7.1 Cuenta de AWS y presupuesto

Con el registro nuevo de AWS, la cuenta se organiza en **proyectos**: cada proyecto es una cuenta de AWS propia,
con una región asignada según el país de la dirección de contacto. Se crea un proyecto para ai-service
(`TourismCloud`, región asignada `us-east-2`) y se trabaja solo en él. No se activan las «funciones avanzadas»
(*advanced features*): no se pueden revertir y no hacen falta.

En la consola de AWS, dentro del proyecto:

1. Elegir la región **EE. UU. Este (Ohio) `us-east-2`** (arriba a la derecha): es la región del proyecto y la más
   cercana a `us-central1`.
2. **Billing and Cost Management → Budgets → Create budget → Monthly cost budget**: 10 USD, con aviso por correo
   al 80 % y al 100 %. Es solo un aviso: no detiene nada.
3. Con el plan de pago (*Paid*), si se ofrece un **límite de gasto** (*spend limit*) del proyecto, fijarlo en unos
   60 USD: al alcanzarlo AWS pausa el proyecto y detendría ai-service.
4. Abrir **CloudShell** y comprobar la cuenta:

```bash
# CloudShell de AWS
aws sts get-caller-identity --query '[Account,Arn]' --output text
echo "AWS_REGION=${AWS_REGION:-sin definir} AWS_DEFAULT_REGION=${AWS_DEFAULT_REGION:-sin definir}"
```

Anotar el número de cuenta (12 dígitos): se usa como `CUENTA_AWS` en GCP. En el registro nuevo, CloudShell entra
con el rol `AccountFullAccessRole` del proyecto, que basta para todo F7.

CloudShell toma la región de la consola en la variable `AWS_REGION`, no del archivo de configuración (por eso
`aws configure get region` sale vacío). Para que ECR, Parameter Store y ECS trabajen siempre en `us-east-2`,
**al abrir CloudShell, y cada vez que se reinicie la sesión**, se fija la región:

```bash
# CloudShell de AWS
export AWS_REGION=us-east-2 AWS_DEFAULT_REGION=us-east-2
aws ec2 describe-availability-zones --query 'AvailabilityZones[].ZoneName' --output text   # us-east-2a us-east-2b us-east-2c
```

---

### F7.2 Roles de IAM en AWS

Dos roles con privilegio mínimo: el de **ejecución** (ECS lo usa para descargar la imagen, leer los parámetros y
escribir los registros) y el de la **tarea** (la identidad de ai-service, que solo sirve para la federación con
GCP: no necesita permisos de AWS).

```bash
# CloudShell de AWS
CUENTA_AWS=$(aws sts get-caller-identity --query Account --output text)
cat > confianza-ecs.json <<'EOF'
{"Version":"2012-10-17","Statement":[{"Effect":"Allow","Principal":{"Service":"ecs-tasks.amazonaws.com"},"Action":"sts:AssumeRole"}]}
EOF
aws iam create-role --role-name tc-ai-tarea --assume-role-policy-document file://confianza-ecs.json --query Role.Arn --output text
aws iam create-role --role-name tc-ai-ejecucion --assume-role-policy-document file://confianza-ecs.json --query Role.Arn --output text
aws iam attach-role-policy --role-name tc-ai-ejecucion \
  --policy-arn arn:aws:iam::aws:policy/service-role/AmazonECSTaskExecutionRolePolicy
aws iam put-role-policy --role-name tc-ai-ejecucion --policy-name parametros-ai --policy-document "{
  \"Version\":\"2012-10-17\",
  \"Statement\":[{\"Effect\":\"Allow\",\"Action\":\"ssm:GetParameters\",
    \"Resource\":\"arn:aws:ssm:us-east-2:$CUENTA_AWS:parameter/tourismcloud/ai/*\"}]}"
```

Lo esperado: los ARN de los dos roles. El rol de infraestructura de ECS Express (administra el balanceador) se
crea desde la consola en F7.5.

---

### F7.3 Federación de identidades AWS → GCP

ai-service escribe en Firestore con la cuenta `tc-ai-service`, sin archivos de clave: el rol `tc-ai-tarea` obtiene
credenciales temporales de Google. Solo ese rol de esa cuenta de AWS puede usar la federación.

```bash
# Cloud Shell de GCP
source ~/tourismcloud/variables.sh
CUENTA_AWS=000000000000   # el número de cuenta de F7.1
gcloud services enable sts.googleapis.com iamcredentials.googleapis.com
gcloud iam workload-identity-pools create aws-tourismcloud --location=global --display-name="ai-service en AWS"
gcloud iam workload-identity-pools providers create-aws aws-ai --location=global \
  --workload-identity-pool=aws-tourismcloud --account-id="$CUENTA_AWS" \
  --attribute-mapping="google.subject=assertion.arn,attribute.aws_role=assertion.arn.contains('assumed-role') ? assertion.arn.extract('{account_arn}assumed-role/') + 'assumed-role/' + assertion.arn.extract('assumed-role/{role_name}/') : assertion.arn" \
  --attribute-condition="attribute.aws_role == 'arn:aws:sts::$CUENTA_AWS:assumed-role/tc-ai-tarea'"
# IAM tarda unos segundos en reconocer el grupo recién creado: sin la espera, el permiso puede fallar con
# PERMISSION_DENIED (iam.serviceAccounts.setIamPolicy) aunque la cuenta sea propietaria. Si pasa, repetir este comando.
sleep 60
gcloud iam service-accounts add-iam-policy-binding "$(sa ai)" --role=roles/iam.workloadIdentityUser \
  --member="principalSet://iam.googleapis.com/projects/$NUMERO/locations/global/workloadIdentityPools/aws-tourismcloud/attribute.aws_role/arn:aws:sts::$CUENTA_AWS:assumed-role/tc-ai-tarea"

# Configuración para ai-service: sin secretos. Sin --enable-imdsv2: en Fargate no hay metadatos de EC2 y la
# librería usa las credenciales del contenedor de ECS.
gcloud iam workload-identity-pools create-cred-config \
  "projects/$NUMERO/locations/global/workloadIdentityPools/aws-tourismcloud/providers/aws-ai" \
  --service-account="$(sa ai)" --aws --output-file="$HOME/tourismcloud/federacion-aws.json"
python3 -m json.tool "$HOME/tourismcloud/federacion-aws.json" > /dev/null && echo "federación lista"
```

---

### F7.4 Imagen en Amazon ECR

Se copia **la misma imagen** de Artifact Registry (mismo digest), sin reconstruirla: es la prueba de portabilidad
de AD-01. La copia se hace desde **CloudShell de AWS**, que trae Docker: ahí el inicio de sesión en ECR no necesita
copiar contraseñas, y para leer de Artifact Registry basta un token temporal de GCP (caduca en 1 hora).

> **Por qué no desde Cloud Shell de GCP.** Se intentó primero así y falló por dos motivos: la contraseña de ECR
> (más de 4.000 caracteres) se corta al pegarla, porque el terminal admite como máximo 4.095 caracteres por línea,
> y Cloud Shell de GCP no logró abrir conexión con ECR (`connection refused`).

```bash
# CloudShell de AWS: repositorio y comprobación de Docker
export AWS_REGION=us-east-2 AWS_DEFAULT_REGION=us-east-2
aws ecr create-repository --repository-name tourismcloud/ai-service \
  --image-scanning-configuration scanOnPush=true --query repository.repositoryUri --output text
docker version --format 'docker {{.Server.Version}}'
df -h / | tail -1
```

```bash
# Cloud Shell de GCP: construir ai-service en Artifact Registry (la imagen v3.0.0-alpha.26 se construye aquí)
source ~/tourismcloud/variables.sh
ETIQUETA_AI="v3.0.0-alpha.26"
cd ~/tourismcloud-ai && git fetch --tags && git checkout "$ETIQUETA_AI" && git log -1 --format='%h %s'
cat > /tmp/build-ai.yaml <<EOF
options: { env: ["DOCKER_BUILDKIT=1"], logging: CLOUD_LOGGING_ONLY }
steps:
  - name: gcr.io/cloud-builders/docker
    args: ["build", "-t", "$IMAGENES/ai-service:$ETIQUETA_AI", "ai-service"]
images: ["$IMAGENES/ai-service:$ETIQUETA_AI"]
EOF
gcloud builds submit --config=/tmp/build-ai.yaml .
```

```bash
# Cloud Shell de GCP: token temporal para leer Artifact Registry (copiarlo; no compartirlo)
gcloud auth print-access-token
```

Los bloques siguientes van en **CloudShell de AWS** y se pegan **uno a uno**: si se pega todo junto, `cat` toma
como token las líneas del propio bloque.

```bash
# A. Variables
CUENTA_AWS=000000000000
ETIQUETA_AI="v3.0.0-alpha.26"
AR_IMAGEN="us-central1-docker.pkg.dev/tourismcloud-ia/tourismcloud/ai-service:$ETIQUETA_AI"
ECR="$CUENTA_AWS.dkr.ecr.us-east-2.amazonaws.com"
```

```bash
# B. Token de GCP: pegarlo, pulsar Enter y luego Ctrl+D. Cloud Shell lo muestra partido en varias líneas;
#    esta lectura junta los trozos.
echo "Pega el token de GCP, pulsa Enter y luego Ctrl+D:"
stty -echo; TOKEN_GCP="$(cat | tr -d '[:space:]')"; stty echo; echo
```

```bash
# C. Leer de Artifact Registry
echo "longitud: ${#TOKEN_GCP} caracteres"   # unos 200-500
printf '%s' "$TOKEN_GCP" | docker login -u oauth2accesstoken --password-stdin https://us-central1-docker.pkg.dev; unset TOKEN_GCP
docker pull "$AR_IMAGEN"
docker logout us-central1-docker.pkg.dev
```

```bash
# D. Subir a ECR y verificar
aws ecr get-login-password | docker login --username AWS --password-stdin "$ECR"
docker tag "$AR_IMAGEN" "$ECR/tourismcloud/ai-service:$ETIQUETA_AI"
docker push "$ECR/tourismcloud/ai-service:$ETIQUETA_AI"
docker logout "$ECR"
aws ecr describe-images --repository-name tourismcloud/ai-service \
  --query 'imageDetails[].[imageTags[0],imageDigest]' --output text
```

Lo esperado: dos `Login Succeeded`; el `pull`, el `push` y `describe-images` muestran **el mismo digest**
`sha256:…`. El aviso `password will be stored unencrypted` es normal: `docker logout` borra la credencial.

---

### F7.5 Parámetros y servicio en ECS Express Mode

**1. Parámetros en Parameter Store.** Los secretos se copian de Secret Manager sin mostrarlos en el chat: en Cloud
Shell de GCP se consulta cada uno y se pega en CloudShell de AWS, que no lo muestra en pantalla. Cada `guardar`
se ejecuta **por separado**, y la lectura quita los saltos de línea que agrega el terminal al copiar textos largos.

```bash
# Cloud Shell de GCP: un secreto a la vez, para copiarlo
gcloud secrets versions access latest --secret=ai-app-key; echo
gcloud secrets versions access latest --secret=ai-identidad-secret; echo
gcloud secrets versions access latest --secret=gemini-api-key; echo
gcloud secrets versions access latest --secret=gateway-clave-servicio; echo
cat "$HOME/tourismcloud/federacion-aws.json"; echo
```

```bash
# CloudShell de AWS
guardar() { echo "Valor de $1: pégalo, pulsa Enter y luego Ctrl+D"
  stty -echo; v="$(cat | tr -d '\r\n')"; stty echo; echo "longitud: ${#v}"
  aws ssm put-parameter --name "/tourismcloud/ai/$1" --type "${2:-SecureString}" --value "$v" --overwrite > /dev/null \
    && echo "$1 guardado"; unset v; }
guardar APP_KEY
guardar AI_IDENTIDAD_FIRMADA_SECRET
guardar GEMINI_API_KEY
guardar CONTEXTO_CATALOGO_CLAVE_GATEWAY
guardar GOOGLE_CREDENCIALES_FEDERACION String   # el JSON completo en una línea; no es secreto
aws ssm get-parameters-by-path --path /tourismcloud/ai --query 'Parameters[].[Name,Type]' --output table
```

Para el JSON de la federación, conviene pegarlo en una sola línea: en Cloud Shell de GCP,
`python3 -c 'import json,sys;print(json.dumps(json.load(open(sys.argv[1])),separators=(",",":")))' ~/tourismcloud/federacion-aws.json`.

**2. Servicio.** En la consola: **Amazon ECS → Express mode → Create**. Valores:

| Campo | Valor |
| --- | --- |
| Imagen | `CUENTA_AWS.dkr.ecr.us-east-2.amazonaws.com/tourismcloud/ai-service:v3.0.0-alpha.26` |
| Puerto del contenedor | `8080` |
| Ruta de salud | `/up` |
| Rol de ejecución | `tc-ai-ejecucion` |
| Rol de infraestructura | Crear el rol sugerido por la consola |
| Rol de la tarea | `tc-ai-tarea` |
| CPU y memoria | 0,5 vCPU y 1 GB |
| Escalado | Mínimo 1 y máximo 1 tarea (la caché local guarda el cortacircuitos y los límites, como en Cloud Run) |
| Registros | CloudWatch Logs (valor por defecto) |

Variables de entorno:

| Variable | Valor |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_VERSION` | `3.0.0-alpha.26` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `info` |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `array` / `file` / `sync` |
| `APACHE_MAX_WORKERS` | `20` |
| `CONTEXTO_CATALOGO_URL` | `https://tourismai.cloud` (el gateway público) |
| `FIREBASE_PROJECT_ID` | `tourismcloud-ia` |
| `LLM_PROVEEDOR` / `LLM_RESPALDO` | `gemini` / `openai` |
| `GEMINI_MODEL` / `GEMINI_MODELOS_AUTORIZADOS` | `gemini-3.6-flash` / `gemini-3.6-flash` |
| `AWS_REGION` | `us-east-2` |

Secretos (tipo *ValueFrom*, con el ARN `arn:aws:ssm:us-east-2:CUENTA_AWS:parameter/tourismcloud/ai/NOMBRE`):
`APP_KEY`, `AI_IDENTIDAD_FIRMADA_SECRET`, `GEMINI_API_KEY`, `CONTEXTO_CATALOGO_CLAVE_GATEWAY` y
`GOOGLE_CREDENCIALES_FEDERACION`.

La consola de ECS puede no cargar con bloqueadores de anuncios (en la ejecución falló en Opera, también en
incógnito); en Chrome de incógnito funcionó. Express nombra el servicio `ai-service-<sufijo>` y crea el grupo de
registros `/aws/ecs/default/<servicio>-<sufijo>`.

```bash
# CloudShell de AWS: estado (esperado: 1 1 y «has reached a steady state»)
export AWS_REGION=us-east-2 AWS_DEFAULT_REGION=us-east-2
SVC=$(aws ecs list-services --cluster default --query 'serviceArns[0]' --output text); SVC=${SVC##*/}; echo "$SVC"
aws ecs describe-services --cluster default --services $SVC --query 'services[0].[runningCount,desiredCount]' --output text
aws ecs describe-services --cluster default --services $SVC --query 'services[0].events[:4].[createdAt,message]' --output text
GRUPO=$(aws logs describe-log-groups --log-group-name-prefix /aws/ecs/default/ --query 'logGroups[0].logGroupName' --output text); echo "$GRUPO"
# En Express, la definición de tarea y la red no están en el servicio: se leen de la tarea en ejecución.
ACTIVA=$(aws ecs list-tasks --cluster default --service-name $SVC --desired-status RUNNING --query 'taskArns[0]' --output text)
TD=$(aws ecs describe-tasks --cluster default --tasks $ACTIVA --query 'tasks[0].taskDefinitionArn' --output text)
aws ecs describe-task-definition --task-definition $TD \
  --query 'taskDefinition.[taskRoleArn,executionRoleArn,containerDefinitions[0].image]' --output text
```

> **La URL queda expuesta a internet hasta F7.6.** En la ejecución, a los pocos segundos de crearse llegaron bots
> que buscaban `/.env`, `/.git/config`, `/server-status` y similares (todos 404 o 403). F7.6 se hace enseguida.

**Actualizar la imagen** (por ejemplo, de `alpha.23` a `alpha.26`): copiar la etiqueta nueva a ECR (F7.4) y, en
**Express mode → servicio → Update**, cambiar solo la imagen y `APP_VERSION`. ECS arranca la tarea nueva, espera a
que pase la salud y retira la anterior (unos 3 a 5 minutos). Después, repetir la comprobación de F7.6: la
actualización no debe restaurar las reglas abiertas.

Antes de comprobar, confirmar que el Update terminó: debe existir una definición nueva y un despliegue propio en
`COMPLETED`. En F7.11 la primera prueba se hizo antes de que el Update quedara guardado y la tarea arrancó con la
imagen anterior.

```bash
aws ecs list-task-definitions --family-prefix default-ai-service-f7cf --sort DESC --no-paginate \
  --query 'taskDefinitionArns[0]' --output text
aws ecs describe-services --cluster default --services ai-service-f7cf \
  --query 'services[0].deployments[].[id,status,rolloutState,createdAt]' --output text
```

Si el servicio está detenido (0/0), la actualización solo deja lista la definición nueva: para comprobarla, escalar a
1 con la función `escalar` de F7.8, esperar a que quede estable y volver a 0. En Express el servicio no informa su
definición de tarea (`taskDefinition` sale `None`); la imagen se lee de la última tarea detenida:

```bash
aws ecs list-tasks --cluster default --desired-status STOPPED --query 'taskArns[0]' --output text | \
  xargs -I{} aws ecs describe-tasks --cluster default --tasks {} \
  --query 'tasks[0].[taskDefinitionArn,containers[0].image,stoppedReason]' --output text
```

Lo esperado: la imagen nueva y el motivo `Scaling activity initiated by (deployment …)`, es decir, se detuvo por el
escalado y no por un fallo. (`list-task-definitions --max-items 1` agrega una línea `None` de paginación a la
variable; si se usa, añadir `--no-paginate` o tomar solo la primera línea.)

---

### F7.6 Filtro de IP en el balanceador

Antes de conectar el backend, el balanceador debe aceptar solo la IP de Cloud NAT. Express abre HTTPS (443) y HTTP
(80) a todo internet, en IPv4 e IPv6; se agrega la regla de Cloud NAT y luego se quitan las abiertas (así el grupo
nunca queda vacío). El backend siempre llama por HTTPS, así que el puerto 80 no se conserva.

```bash
# CloudShell de AWS: balanceador, grupo de seguridad y reglas actuales
aws elbv2 describe-load-balancers --query 'LoadBalancers[].[LoadBalancerName,join(`,`,SecurityGroups)]' --output text
SG=$(aws elbv2 describe-load-balancers --query 'LoadBalancers[0].SecurityGroups[0]' --output text); echo "$SG"
ABIERTAS=$(aws ec2 describe-security-group-rules --filters Name=group-id,Values=$SG \
  --query 'SecurityGroupRules[?IsEgress==`false`].SecurityGroupRuleId' --output text); echo "$ABIERTAS"
aws ec2 authorize-security-group-ingress --group-id $SG \
  --ip-permissions 'IpProtocol=tcp,FromPort=443,ToPort=443,IpRanges=[{CidrIp=136.64.158.117/32,Description="Cloud NAT de GCP (tourismcloud)"}]'
aws ec2 revoke-security-group-ingress --group-id $SG --security-group-rule-ids $ABIERTAS
aws ec2 describe-security-group-rules --filters Name=group-id,Values=$SG \
  --query 'SecurityGroupRules[?IsEgress==`false`].[IpProtocol,FromPort,ToPort,CidrIpv4,CidrIpv6]' --output text
# Esperado: una sola regla, tcp 443 443 136.64.158.117/32
# URL del servicio: el nombre de host de la regla del puerto 443
L443=$(aws elbv2 describe-listeners --load-balancer-arn \
  "$(aws elbv2 describe-load-balancers --query 'LoadBalancers[0].LoadBalancerArn' --output text)" \
  --query 'Listeners[?Port==`443`].ListenerArn' --output text)
aws elbv2 describe-rules --listener-arn $L443 --query 'Rules[].Conditions[].HostHeaderConfig.Values[]' --output text
```

```bash
# Cloud Shell de GCP (su IP no es la de Cloud NAT): debe quedarse sin respuesta
URL_AI_AWS="https://ai-….ecs.us-east-2.on.aws"     # el nombre de host anterior
grep -q '^URL_AI_AWS=' ~/tourismcloud/variables.sh || echo "URL_AI_AWS=\"$URL_AI_AWS\"" >> ~/tourismcloud/variables.sh
curl -s -m 10 -o /dev/null -w 'desde fuera: %{http_code}\n' "$URL_AI_AWS/up"   # esperado: 000
```

Comprobar a los 5 o 10 minutos que la regla no se revirtió (ECS Express administra el balanceador). En la
ejecución se mantuvo, también después de actualizar la imagen.

---

### F7.7 Conectar GCP con ai en AWS

**Cambia la producción:** desde aquí, la generación con IA de `tourismai.cloud` usa ai-service en AWS. La
reversión (F7.9) es un solo comando.

```bash
# Cloud Shell de GCP
source ~/tourismcloud/variables.sh
# URL actual de ai en Cloud Run, para revertir
gcloud run services describe backend --region="$REGION" \
  --format='value(spec.template.spec.containers[0].env.filter(name=AI_SERVICE_URL).extract(value).flatten())'
# El gateway reconoce a ai por la cabecera X-Clave-Servicio y no le aplica el límite por IP.
gcloud run services update gateway --region="$REGION" --update-secrets=GATEWAY_CLAVE_SERVICIO=gateway-clave-servicio:latest
# El backend llama a ai en AWS; su salida pasa por Cloud NAT (IP fija).
gcloud run services update backend --region="$REGION" --update-env-vars="AI_SERVICE_URL=$URL_AI_AWS"
```

---

### F7.8 Verificación

| Prueba | Cómo | Esperado |
| --- | --- | --- |
| PA16 · Filtro de red | `curl` desde Cloud Shell de GCP y desde CloudShell de AWS (F7.6) | `000` en ambos |
| PA14 · IA entre nubes | Un turista genera un itinerario personalizado y lo acepta | `POST /api/ia/itinerarios/generar` 201 en CloudWatch; documento nuevo en Firestore (`solicitudes_ia`) |
| Federación sin claves | Diagnóstico del token (abajo) | `DIAG token OK` |
| ai → catálogo | Registros del gateway | Peticiones desde la IP de la tarea con 200 y sin 429 |
| PA13 · Seguimiento | Buscar el `X-Request-ID` de la generación en las dos nubes | Gateway, backend, catálogo e itinerary en GCP y ai-service en AWS |
| PA15 · Degradación | Escalar a 0, generar y restaurar | 503 controlado al generar; el resto de la app funciona |

```bash
# CloudShell de AWS: peticiones que recibió ai (sin las de salud ni los 404 de los bots)
aws logs tail "$GRUPO" --since 15m | grep -v '"GET /up ' | grep -v ' 404 ' | tail -20
```

```bash
# Cloud Shell de GCP: errores del backend y consultas de ai al catálogo por el gateway
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="backend" AND severity>=WARNING' \
  --freshness=15m --limit=10 --format='value(timestamp,severity,jsonPayload.message)'
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="gateway" AND httpRequest.userAgent:"GuzzleHttp"' \
  --freshness=15m --limit=10 --format='value(timestamp,httpRequest.status,httpRequest.remoteIp,httpRequest.requestUrl)'
```

**Si ai responde 503 al instante.** ai-service registra cada afirmación de identidad en Firestore antes de
atender la petición; si no obtiene el token de Google responde «identidad no disponible» sin registrar el motivo.
El motivo se obtiene con una tarea suelta (misma imagen, roles y red; menos de un centavo) que pide el token e
imprime el resultado o el error. `tinker` no sirve: PsySH no puede escribir su configuración con `www-data`.

```bash
# CloudShell de AWS (con SVC, ACTIVA y TD de F7.5): red de la tarea en ejecución
ENI=$(aws ecs describe-tasks --cluster default --tasks $ACTIVA \
  --query 'tasks[0].attachments[0].details[?name==`networkInterfaceId`].value' --output text)
read SUBRED SG_TAREA IP_PUB <<< "$(aws ec2 describe-network-interfaces --network-interface-ids $ENI \
  --query 'NetworkInterfaces[0].[SubnetId,Groups[0].GroupId,Association.PublicIp]' --output text)"
echo "{\"awsvpcConfiguration\":{\"subnets\":[\"$SUBRED\"],\"securityGroups\":[\"$SG_TAREA\"],\"assignPublicIp\":\"ENABLED\"}}" > /tmp/red.json
cat > /tmp/diag.py <<'EOF'
import json
php = r"""require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try { $t = $app->make(App\Modules\SolicitudesIA\Repositories\CredencialesFirestore::class)->token(); echo "DIAG token OK, longitud ".strlen($t).PHP_EOL; }
catch (Throwable $e) { do { echo "DIAG ".get_class($e).": ".substr($e->getMessage(), 0, 700).PHP_EOL; } while ($e = $e->getPrevious()); }"""
print(json.dumps({"containerOverrides": [{"name": "Main", "command": ["php", "-r", php]}]}))
EOF
python3 /tmp/diag.py > /tmp/overrides.json
TAREA=$(aws ecs run-task --cluster default --task-definition $TD --launch-type FARGATE \
  --network-configuration file:///tmp/red.json --overrides file:///tmp/overrides.json --query 'tasks[0].taskArn' --output text)
aws ecs wait tasks-stopped --cluster default --tasks "$TAREA"
aws logs tail "$GRUPO" --since 10m --log-stream-names "ecs/Main/${TAREA##*/}" | tail -5
```

Con `v3.0.0-alpha.23` el diagnóstico mostró `iamcredentials … 403 «Request had insufficient authentication
scopes»`: la federación pedía el token con el alcance `datastore`. Desde `v3.0.0-alpha.26` pide `cloud-platform`
y el diagnóstico responde `DIAG token OK`.

**PA13: seguir una petición.** El identificador de la generación aparece al final de su línea en CloudWatch. Se
busca como texto en las dos nubes:

```bash
RID=…   # 32 caracteres hexadecimales
# Cloud Shell de GCP
gcloud logging read "\"$RID\"" --freshness=1d --order=asc --limit=50 \
  --format='table(timestamp,resource.labels.service_name,textPayload)'
# CloudShell de AWS
aws logs filter-log-events --log-group-name "$GRUPO" --filter-pattern "\"$RID\"" \
  --query 'events[].message' --output text | cut -c1-300
```

Las consultas de ai al catálogo no llevan ese identificador: entran por el gateway público, que por seguridad
asigna uno nuevo a cada petición externa. Se correlacionan por la IP de la tarea y la hora.

**PA15: degradación.** El escalado automático de Express (mínimo 1) volvería a encender la tarea; por eso se
lleva a 0 el escalado y no solo las tareas deseadas. Los mismos comandos sirven para detener y reanudar (F7.9).

```bash
# CloudShell de AWS
RECURSO="service/default/$SVC"
escalar() { aws application-autoscaling register-scalable-target --service-namespace ecs --resource-id $RECURSO \
    --scalable-dimension ecs:service:DesiredCount --min-capacity $1 --max-capacity $1 > /dev/null
  aws ecs update-service --cluster default --service $SVC --desired-count $1 --query 'service.desiredCount' --output text; }
escalar 0; sleep 60
aws ecs describe-services --cluster default --services $SVC --query 'services[0].[runningCount,desiredCount]' --output text   # 0 0
# ... generar en la app (503 controlado) y navegar el resto ...
escalar 1; aws ecs wait services-stable --cluster default --services $SVC                                                     # 1 1
```

**Latencia entre nubes (AD-01).** Un Job temporal dentro de la VPC (sale por Cloud NAT, la única IP admitida)
mide `/up` en ai de AWS y en ai de Cloud Run; desde CloudShell de AWS se mide el gateway. Se descarta la primera
repetición de cada destino (resolución de nombres, arranque en frío y, en el Job, la red de salida aún sin
preparar: la primera conexión a AWS tardó 51,8 s).

```bash
# Cloud Shell de GCP
SCRIPT='for i in $(seq 11); do for u in "$URL_AWS" "$URL_GCP"; do curl -s -o /dev/null -w "%{url_effective} tcp=%{time_connect} tls=%{time_appconnect} ttfb=%{time_starttransfer} total=%{time_total} http=%{http_code}\n" "$u/up"; done; done'
gcloud run jobs create latencia-nubes --region="$REGION" --image=curlimages/curl:8.11.1 \
  --service-account="$(sa pruebas)" $VPC --max-retries=0 --task-timeout=300 \
  --set-env-vars="URL_AWS=$URL_AI_AWS,URL_GCP=$(url ai)" --command=sh --args="^@^-c@$SCRIPT"
gcloud run jobs execute latencia-nubes --region="$REGION" --wait
gcloud logging read 'resource.type="cloud_run_job" AND resource.labels.job_name="latencia-nubes"' \
  --freshness=15m --order=asc --limit=30 --format='value(textPayload)' | grep tcp=
gcloud run jobs delete latencia-nubes --region="$REGION" --quiet
```

```bash
# CloudShell de AWS
for i in $(seq 11); do curl -s -o /dev/null -w "tcp=%{time_connect} tls=%{time_appconnect} total=%{time_total} http=%{http_code}\n" https://tourismai.cloud/gateway/salud; done
```

Cada itinerario de prueba consume la cuota semanal del turista; para varias pruebas, activar Pro con
`planes:activar-pro --turista` (F6.7).

---

### F7.9 Reversión, pausa y apagado

**Volver a ai en Cloud Run** (sigue desplegado desde F5 y escala a cero). Siempre antes de detener AWS:

```bash
# Cloud Shell de GCP
gcloud run services update backend --region="$REGION" --update-env-vars="AI_SERVICE_URL=$(url ai)"
```

**Pausar AWS entre sesiones de prueba:** `escalar 0` (F7.8). Deja de cobrar la tarea, pero el balanceador y sus IP
públicas siguen cobrando (≈0,8 a 0,9 USD por día). A cambio, la URL y el filtro de IP se conservan y reanudar toma
unos 2 minutos: `escalar 1`, comprobar la regla del grupo de seguridad (F7.6) y volver a apuntar el backend con
`AI_SERVICE_URL=$URL_AI_AWS` (F7.7).

**Apagar AWS al terminar la parte multinube** (no queda nada que cobre): en **Amazon ECS → Express mode**,
eliminar el servicio, y comprobar que no quedó nada:

```bash
# CloudShell de AWS: todo vacío
aws ecs list-services --cluster default --output text
aws elbv2 describe-load-balancers --query 'LoadBalancers[].LoadBalancerName' --output text
aws ec2 describe-network-interfaces --filters Name=status,Values=in-use --query 'NetworkInterfaces[].NetworkInterfaceId' --output text
```

Se conservan el repositorio de ECR (céntimos al mes), los parámetros, los roles, el grupo de registros (evidencia)
y la federación en GCP: no tienen costo relevante. Recrear el servicio repite el formulario de F7.5 y los pasos
F7.6 y F7.7, con una URL y un grupo de seguridad nuevos (unos 15 a 20 minutos).

---

## F8. Datos de demostración y pruebas de aceptación

### F8.1 Datos de demostración

En este orden: el catálogo referencia usuarios del backend e itinerarios consulta el catálogo en vivo.

```bash
sembrar() { gcloud run jobs execute "$1-tareas" --args=php,artisan,db:seed,--force,--no-interaction --wait; }
sembrar backend && sembrar catalogo \
  && { sembrar itinerary || { echo "Reintento: el catálogo ya arrancó"; sembrar itinerary; }; }
for s in backend catalogo itinerary; do echo "== $s"; registros "$s-tareas" 300 | grep -E 'Seeder|FAIL|Error' | tail -3; done
```

El seeder de itinerarios consulta el servicio `catalogo`, que está en 0 instancias. Su arranque en frío supera los
5 segundos que espera el cliente, así que el primer intento puede fallar con «No se pudo consultar Catálogo»
(`ItinerarySeeder.php` línea 33). Esa llamada despierta el catálogo y el reintento funciona. El seeder es
idempotente y no escribe nada antes de consultar el catálogo. Los registros del Job muestran todas sus ejecuciones,
por eso el error del primer intento puede seguir apareciendo junto al `DONE` del segundo.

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
  --args=-c,'newman run "$COLECCION" -e "$ENTORNO" --folder "Flujo de demostración" --env-var "gatewayUrl=$GATEWAY_URL" --env-var "catalogoUrl=$CATALOGO_URL" --env-var "itineraryUrl=$ITINERARY_URL" --env-var "aiUrl=$AI_URL" --env-var "catalogoSecreto=$CATALOGO_SECRETO" --env-var "itinerarySecreto=$ITINERARY_SECRETO" --env-var "aiSecreto=$AI_SECRETO" --env-var "demoPassword=$DEMO_PASSWORD" --env-var "umbralRespuestaMs=$UMBRAL_MS" --reporters cli --color off'

# La primera ejecución despierta los servicios (arranque en frío); la que cuenta es la segunda.
# Newman imprime cientos de líneas: el resumen se lee desde el final de cada ejecución.
for i in 1 2; do
  gcloud run jobs execute pruebas-api --wait >/dev/null 2>&1
  ej="$(gcloud run jobs executions list --job=pruebas-api --limit=1 --format='value(metadata.name)')"
  sleep 20
  echo "===== ejecución $i: $ej"
  gcloud logging read "resource.type=\"cloud_run_job\" AND labels.\"run.googleapis.com/execution_name\"=\"$ej\"" \
    --limit=60 --freshness=1h --order=desc --format='value(textPayload)' | tac | grep -v '^$' | tail -25
done
```

Criterio (PA1): `requests` y `assertions` con 0 fallos en la segunda ejecución. En la primera es normal que
fallen aserciones de tiempo («Responde en menos de 2000 ms») por el arranque en frío de los servicios.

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

### F8.4 Carga y escalado (PA6 y PA7)

El mismo escenario de k6 que en local (`pruebas-carga/avalancha-catalogo.js`, ver su README), desde un Job en la
VPC: la **avalancha** (150 usuarios durante 60 s, sin pausa) va directa al catálogo por su URL interna, como un
ataque distribuido al que no frena el límite por IP del gateway; el **sondeo** (un administrador inicia sesión y
abre el panel de usuarios cada 4 s) entra por el gateway público. Criterios: sondeo exitoso > 99 % y p95 del
login y del panel < 2 s (PA6); Cloud Run sube instancias del catálogo sin errores de conexión a la base (PA7).
El Job lee el script de GitHub en `REF_CARGA`: una rama o un commit que ya lea la contraseña de `SONDEO_PASSWORD`
(desde el commit que preparó esta sección; las etiquetas anteriores tienen la contraseña de local fija).

**Genera costo:** unos minutos de Cloud Run y del Job (céntimos). La avalancha pone el catálogo al máximo de
instancias durante un minuto: avisar al equipo si alguien está usando la app.

```bash
# Cloud Shell de GCP
source ~/tourismcloud/variables.sh
REF_CARGA="feature/microservicios"
SCRIPT_K6="https://raw.githubusercontent.com/AngeloMR2002/tourismcloud-ai/$REF_CARGA/pruebas-carga/avalancha-catalogo.js"
curl -s "$SCRIPT_K6" | grep -c SONDEO_PASSWORD                  # esperado: 2 o más
curl -s -o /dev/null -w 'script: %{http_code}\n' "$SCRIPT_K6"   # esperado: 200
gcloud run jobs create pruebas-carga --image=docker.io/grafana/k6:0.54.0 --service-account="$(sa pruebas)" \
  $VPC --max-retries=0 --task-timeout=10m --memory=2Gi --cpu=2 \
  --set-env-vars="GATEWAY=$URL_PUBLICA,CATALOGO=$(url catalogo)" \
  --set-secrets="$(secretos SONDEO_PASSWORD=demo-password)" \
  --args=run,--quiet,--no-color,"$SCRIPT_K6"

# 1. Línea base (despierta los servicios y mide sin avalancha)
gcloud run jobs execute pruebas-carga --update-env-vars=AVALANCHA=no --wait
# 2. Con avalancha (mientras corre, mirar el dashboard de F9.4: instancias, latencia y conexiones a Cloud SQL)
gcloud run jobs execute pruebas-carga --update-env-vars=AVALANCHA=si --wait

# Resumen de k6 de cada ejecución (la más reciente primero)
for ej in $(gcloud run jobs executions list --job=pruebas-carga --limit=2 --format='value(metadata.name)'); do
  echo "===== $ej"
  gcloud logging read "resource.type=\"cloud_run_job\" AND labels.\"run.googleapis.com/execution_name\"=\"$ej\"" \
    --limit=80 --freshness=1h --order=desc --format='value(textPayload)' | tac \
    | grep -E 'sondeo_|avalancha_|http_req_duration|http_reqs|checks|✓|✗' | tail -20
done

# PA7: errores de conexión a la base y respuestas 429/5xx del catálogo durante la avalancha
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="catalogo" AND (textPayload:"SQLSTATE" OR severity>=ERROR)' \
  --freshness=30m --limit=5 --format='value(timestamp,textPayload)'
gcloud logging read 'resource.type="cloud_run_revision" AND resource.labels.service_name="catalogo" AND httpRequest.status>=429' \
  --freshness=30m --limit=200 --format='value(httpRequest.status)' | sort | uniq -c

gcloud run jobs delete pruebas-carga --quiet
```

En el dashboard (F9.4), las capturas útiles para el registro son **Instancias por servicio** (el catálogo sube
hasta su máximo de 2 y vuelve a 0), **Cloud SQL: conexiones por base** (por debajo de la línea de 100) y
**Latencia p95** del backend durante la avalancha.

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

Verificación (PA8): Scheduler lanza cada Job con su cuenta y el mantenimiento termina con `exit(0)`.

```bash
for s in backend catalogo itinerary; do gcloud scheduler jobs run "$s-mantenimiento" --location="$REGION"; done
sleep 90
for s in backend catalogo itinerary; do
  echo "== $s"
  gcloud scheduler jobs describe "$s-mantenimiento" --location="$REGION" --format='value(lastAttemptTime,status.code,status.message)'
  gcloud run jobs executions list --job="$s-mantenimiento" --limit=1 \
    --format='table(metadata.name,status.succeededCount,status.failedCount)'
  registros "$s-mantenimiento" 200 | grep -v '^$' | tail -5
done
```

`executions list` sin `--job` no ordena por fecha: se filtra por Job para ver la ejecución recién lanzada.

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
# PA10: respaldo manual y restauración a un punto en el tiempo en una instancia nueva
# (genera costo mientras exista; se borra al terminar).
gcloud sql backups create --instance="$INSTANCIA_SQL" --description="PA10 restauración"
gcloud sql backups list --instance="$INSTANCIA_SQL" --format='table(id,type,status,endTime)'
# Unos minutos después del respaldo: el punto de restauración debe ser posterior a él.
PUNTO="$(date -u -d '-1 minute' +%Y-%m-%dT%H:%M:%SZ)"; echo "Punto de restauración: $PUNTO"
gcloud sql instances clone "$INSTANCIA_SQL" tourismcloud-sql-restaurada --point-in-time="$PUNTO" --async
until [ "$(gcloud sql instances describe tourismcloud-sql-restaurada --format='value(state)' 2>/dev/null)" = RUNNABLE ]; do
  sleep 30; printf '.'; done; echo " lista"
export IP_COPIA="$(gcloud sql instances describe tourismcloud-sql-restaurada --format='value(ipAddresses[0].ipAddress)')"

# Comparación: filas por tabla de las 3 bases y una huella de los conteos, sin las tablas que cambian solas.
SCRIPT="$(cat <<'EOF'
for db in tourism_backend tourism_catalogo tourism_itinerary; do
  psql -d "$db" -Atc "WITH t AS (SELECT table_name AS tabla, (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM public.%I', table_name), false, true, '')))[1]::text::bigint AS filas FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' AND table_name NOT IN ('cache', 'cache_locks', 'sessions', 'identidad_afirmaciones_cache')) SELECT 'comparar: $db ' || count(*) || ' tablas, ' || sum(filas) || ' filas, huella ' || left(md5(string_agg(tabla || '=' || filas, ',' ORDER BY tabla)), 12) FROM t"
done
EOF
)"
# ^@^ indica a gcloud que separe los argumentos con @, porque el SQL lleva comas.
gcloud run jobs create postgres-comparar --image="$IMAGENES/postgres-preparar:$ETIQUETA" \
  --service-account="$(sa preparar)" $VPC --max-retries=0 --task-timeout=2m \
  --set-env-vars="PGHOST=$DB_IP,PGUSER=postgres,PGSSLMODE=require" \
  --set-secrets="$(secretos PGPASSWORD=db-admin-password)" \
  --command=sh --args="^@^-c@$SCRIPT"
gcloud run jobs execute postgres-comparar --wait
gcloud run jobs execute postgres-comparar --update-env-vars="PGHOST=$IP_COPIA" --wait
sleep 20
registros postgres-comparar 50 | grep '^comparar:'   # la misma huella por base en la original y en la copia
# Confirmar a qué host apuntó cada ejecución (la segunda debe ser la copia):
for ej in $(gcloud run jobs executions list --job=postgres-comparar --limit=2 --format='value(metadata.name)'); do
  printf '%s -> ' "$ej"; gcloud run jobs executions describe "$ej" --format=json \
    | jq -r '.spec.template.spec.containers[0].env[] | select(.name=="PGHOST") | .value'
done
gcloud sql instances delete tourismcloud-sql-restaurada --quiet

# PA11: volver a la revisión anterior de un servicio (inmediato).
gcloud run revisions list --service=backend --format='value(metadata.name)' --limit=2
gcloud run services update-traffic backend --to-revisions=<REVISION_ANTERIOR>=100
gcloud run services update-traffic backend --to-latest
```

### F9.4 Dashboard de operación

Un dashboard de Cloud Monitoring reúne en una sola vista la salud del sistema. Sin costo: los dashboards son
gratuitos y todas las métricas son las que Cloud Run, Cloud SQL y la comprobación de disponibilidad publican solas.
La definición está en el repositorio:
[`docs/migracion/dashboard-cloud-monitoring.json`](dashboard-cloud-monitoring.json). Por qué se eligió cada métrica:
[plan de migración, sección 4.4](plan-de-migracion.md#44-observabilidad-qué-se-mide-y-por-qué).

| Fila | Gráficos |
| --- | --- |
| Resumen | Disponibilidad del gateway en la última hora · respuestas 5xx en la última hora · latencia p95 del gateway |
| Tráfico | Peticiones por servicio · respuestas 3xx, 4xx y 5xx por servicio |
| Rendimiento | Latencia p95 por servicio (con la línea del objetivo de 2 s) · instancias por servicio (escalado) |
| Recursos | CPU p95 y memoria p95 por servicio |
| Cloud SQL | CPU · conexiones por base (con la línea de `max_connections` = 100) · uso del disco |
| Operación | Ejecuciones de los Jobs por resultado · registros de error de servicios y Jobs |

```bash
curl -fsSL -o ~/tourismcloud/dashboard.json \
  https://raw.githubusercontent.com/AngeloMR2002/tourismcloud-ai/feature/microservicios/docs/migracion/dashboard-cloud-monitoring.json
gcloud monitoring dashboards create --config-from-file="$HOME/tourismcloud/dashboard.json"
```

**Verificación F9.4:**

```bash
gcloud monitoring dashboards list --format='table(displayName,name.basename())'
echo "https://console.cloud.google.com/monitoring/dashboards?project=$PROYECTO"
```

Se abre «TourismCloud AI · Operación» en la consola y se navega la aplicación uno o dos minutos para que los
gráficos de tráfico tengan datos. Para cambiar el dashboard se edita el JSON del repositorio y se reemplaza el
existente (`dashboards delete` con el ID de la lista y otra vez `create`).

---

## F10. Práctica de Kubernetes (GKE)

Prueba puntual, según lo indicado por el docente: se crea un clúster Autopilot, se ejecuta en él la imagen del
gateway desde Artifact Registry, se toman capturas como evidencia y se elimina el clúster en la misma sesión. El
gateway del clúster reenvía al gateway público de Cloud Run, así que la aplicación también se ve a través de GKE.
Costo: menos de 1 USD si se elimina dentro de la hora (la tarifa de gestión de un clúster la cubre el crédito
gratuito mensual de GKE; se pagan los pods y el balanceador mientras existen).

```bash
gcloud services enable container.googleapis.com
gcloud container clusters create-auto tourismcloud-practica --region="$REGION"   # 5-10 minutos
gcloud container clusters get-credentials tourismcloud-practica --region="$REGION"

kubectl create namespace tourismcloud
kubectl -n tourismcloud create deployment gateway --image="$IMAGENES/gateway:$ETIQUETA" --replicas=2 --port=80
kubectl -n tourismcloud set env deployment/gateway GATEWAY_DESTINO_BACKEND="$URL_PUBLICA" \
  GATEWAY_DESTINO_CATALOGO="$URL_PUBLICA" GATEWAY_HOST_ENVIADO=destino
kubectl -n tourismcloud expose deployment gateway --type=LoadBalancer --port=80 --target-port=80
kubectl -n tourismcloud rollout status deployment/gateway --timeout=10m
until IP_GKE="$(kubectl -n tourismcloud get service gateway -o jsonpath='{.status.loadBalancer.ingress[0].ip}')" \
  && [ -n "$IP_GKE" ]; do sleep 15; done; echo "IP del balanceador: $IP_GKE"
```

**Evidencias (capturas):**

```bash
kubectl get nodes
kubectl -n tourismcloud get deployments,pods,services -o wide
curl -s "http://$IP_GKE/gateway/salud"; echo
curl -s -o /dev/null -w 'inicio por GKE: %{http_code}\n' "http://$IP_GKE/"
```

También la página de inicio en el navegador con `http://<IP_GKE>/` y la consola en **Kubernetes Engine →
Clústeres** y **Cargas de trabajo**. Nombres de las capturas: `F10-01-gke-kubectl-recursos-y-salud.png`,
`F10-02-gke-aplicacion-por-balanceador.png`, `F10-03-gke-consola-cluster-autopilot.png` y
`F10-04-gke-consola-carga-gateway.png`. Antes de guardarlas, se oculta el correo de la cuenta. Por GKE se navega sin HTTPS: las páginas cargan, pero el inicio de sesión
solo funciona por la URL pública, porque las cookies son `secure`.

**Eliminación (el mismo día):**

```bash
kubectl delete namespace tourismcloud            # borra también el balanceador
gcloud container clusters delete tourismcloud-practica --region="$REGION" --quiet
gcloud container clusters list
gcloud compute forwarding-rules list            # no debe quedar ningún balanceador de la práctica
```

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
# El mantenimiento programado (F9.1) se pausa también: sin base de datos, cada ejecución fallaría.
gcloud sql instances patch "$INSTANCIA_SQL" --activation-policy=NEVER
for s in backend catalogo itinerary; do gcloud scheduler jobs pause "$s-mantenimiento" --location="$REGION"; done
# Reanudar (unos minutos):
gcloud sql instances patch "$INSTANCIA_SQL" --activation-policy=ALWAYS
for s in backend catalogo itinerary; do gcloud scheduler jobs resume "$s-mantenimiento" --location="$REGION"; done
```

## Eliminar todo al cerrar el proyecto

En orden inverso a la creación: programaciones y comprobación de disponibilidad, servicios y Jobs de Cloud Run,
instancia de Cloud SQL, buckets, Firestore, secretos, Cloud NAT, router e IP estática, emparejamiento y rango
reservado, subred y red, repositorio de Artifact Registry y cuentas de servicio. La forma más segura es
**cerrar el proyecto** (`gcloud projects delete "$PROYECTO"`), que elimina todos sus recursos.
