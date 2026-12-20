# TourismCloud AI

Plataforma de turismo para varias empresas (SaaS): cada agencia u operador publica su oferta (destinos,
atractivos, establecimientos, actividades y rutas) en su propio portal, y los turistas la exploran, arman
itinerarios que respetan su presupuesto, horario e intereses, los generan con inteligencia artificial y los
envían a la agencia para concretar el viaje.

Proyecto del curso **Aplicaciones en la Nube** — Universidad Nacional del Santa.

- **En la nube:** https://tourismai.cloud (Google Cloud; ver [Despliegue en la nube](#despliegue-en-la-nube))
- **Repositorio:** https://github.com/AngeloMR2002/tourismcloud-ai
- **Versiones:** la 1.0 es el monolito (etiqueta `v1.0.0`), la 2.0 los microservicios (`v2.0.0`) y la 3.0, en
  curso (`3.0.0-alpha.N`), la plataforma para varias empresas en la nube. Historial en
  [CHANGELOG.md](CHANGELOG.md).

## Estructura del repositorio

| Carpeta | Contenido |
| --- | --- |
| `backend/` | Aplicación web Laravel + Blade que actúa como BFF: sesión, usuarios, roles y pantallas. Puerto 8000. [README](backend/README.md) |
| `catalogo-service/` | Microservicio del catálogo turístico: destinos, atractivos, establecimientos, actividades, rutas y valoraciones. Puerto 8001. [README](catalogo-service/README.md) |
| `itinerary-service/` | Microservicio de preferencias e itinerarios. Puerto 8002. [README](itinerary-service/README.md) |
| `ai-service/` | Microservicio de IA: generación de itinerarios con LLM y recomendaciones. Puerto 8003. [README](ai-service/README.md) |
| `docs/api/` | Contratos OpenAPI 3.1 de los cuatro servicios. Ver [Contratos de API](#contratos-de-api-openapi). |
| `docs/diagramas/` | Diagramas de arquitectura, de secuencia (IA, envío a la agencia y pago), modelo entidad-relación y despliegue en Kubernetes (fuente Mermaid y PNG). Ver [docs/diagramas](docs/diagramas). |
| `docs/arquitectura/` | Decisiones de arquitectura: ai-service en AWS (multinube) y estrategia para varias empresas (multiempresa, RLS), con comparación de costos. [Modelo y diccionario de datos](docs/arquitectura/modelo-de-datos.md) de las 3 bases y Firestore. |
| `docs/migracion/` | [Plan de migración](docs/migracion/plan-de-migracion.md) a la nube (GCP y ai-service en AWS; versión 2.0, con los cambios respecto al [plan inicial](docs/migracion/plan-de-migracion-v1.md)) y [manual de despliegue](docs/migracion/manual-de-despliegue.md) con los comandos para Cloud Shell. |
| `docker/` | Imagen del API Gateway (Nginx) y scripts de PostgreSQL: una base y un usuario por servicio, sus límites de conexiones y la imagen `cloud-sql/` que prepara Cloud SQL (rol dueño y rol de aplicación por servicio). |
| `cloudbuild.yaml` | Construcción de las 6 imágenes en Cloud Build para el despliegue en GCP (ver el manual de despliegue). |
| `scripts/` | `generar-env-docker.php`: crea el `.env` de Docker con contraseñas y secretos aleatorios. |
| `k8s/` | Manifiestos de Kubernetes (Kustomize) y scripts para desplegar el sistema completo. Ver [k8s/README.md](k8s/README.md). |
| `pruebas-api/` | Colección de Postman generada desde los contratos y ejecución con Newman. [README](pruebas-api/README.md) |
| `pruebas-carga/` | Prueba de carga con k6 (aislamiento entre servicios). [README](pruebas-carga/README.md) |
| `version.env` | Versión vigente de la plataforma (`APP_VERSION`), leída por docker-compose y Kubernetes. Historial en [CHANGELOG.md](CHANGELOG.md). |

El navegador solo se comunica con `backend/`. Cada servicio tiene su propia base de datos y su README
con endpoints, variables y pruebas. La forma más sencilla de levantar el sistema completo en un equipo es con
Docker (ver [Ejecutar con Docker](#ejecutar-con-docker)). Las secciones posteriores describen la instalación
manual de `backend/`.

## Despliegue en la nube

La versión publicada en https://tourismai.cloud corre en **Google Cloud** (región `us-central1`). Se despliega a
mano desde Cloud Shell, siempre desde una etiqueta de Git, con los comandos del
[manual de despliegue](docs/migracion/manual-de-despliegue.md). Las decisiones, los costos y el registro de cada
paso ejecutado están en el [plan de migración](docs/migracion/plan-de-migracion.md).

| Pieza | Servicio en la nube |
| --- | --- |
| gateway, backend, catalogo-service, itinerary-service y ai-service | Cloud Run. Solo el gateway recibe tráfico de internet, con el dominio propio; el resto solo admite tráfico interno |
| Bases de datos | Cloud SQL para PostgreSQL: una base, un rol dueño y un rol de aplicación por servicio |
| Propuestas de IA y firmas ya usadas de ai-service | Firestore |
| Imágenes del catálogo y logos de las empresas | Cloud Storage (un bucket privado por servicio, montado en el contenedor) |
| Contraseñas, claves y secretos de firma | Secret Manager |
| Migraciones, datos iniciales y mantenimiento horario | Cloud Run Jobs, con Cloud Scheduler para el mantenimiento |
| Salida a internet con IP fija | VPC con Cloud NAT |
| Imágenes de contenedor | Cloud Build y Artifact Registry |
| Disponibilidad | Comprobación de `/gateway/salud` cada 5 minutos con alerta por correo |

ai-service está previsto en **AWS** (ECS Express Mode) como despliegue multinube, accediendo a Firestore por
federación de identidades, sin archivos de clave (decisión AD-01 en
[docs/arquitectura](docs/arquitectura/multinube-y-multiempresa.md)). Mientras tanto funciona en Cloud Run.

Las cuentas de la nube son reales y no se publican; las [credenciales de demostración](#credenciales-de-demostración)
son solo para instalaciones locales.

## Ejecutar con Docker

Levanta los cuatro servicios, PostgreSQL, el emulador de Firestore y el API Gateway con un solo comando.
Solo se necesita **Docker Desktop** (o Docker Engine con Compose v2); no hace falta PHP, Node ni PostgreSQL.

```
Navegador ──► gateway (Nginx, puerto 8080)
                ├── /                          → backend
                ├── /api/catalogo/*  (lectura) → catalogo-service
                └── /storage/<imágenes>/*      → catalogo-service
   backend ──► catalogo-service · itinerary-service · ai-service   (red interna, JWT firmado)
   postgres: una base y un usuario por servicio · firestore: emulador para ai-service
```

### 1. Generar la configuración (una sola vez)

```bash
docker run --rm -v "${PWD}:/app" -w /app php:8.4-cli php scripts/generar-env-docker.php
```

Crea un `.env` en la raíz a partir de `.env.docker.example`, con contraseñas, claves de Laravel y secretos
de firma aleatorios. Ese archivo está excluido de Git. Para usar IA real, añade en él `GEMINI_API_KEY` u
`OPENAI_API_KEY` junto con su modelo (`GEMINI_MODEL` u `OPENAI_MODEL`). Sin claves, los itinerarios se generan
con los campos del formulario; las indicaciones en texto libre necesitan un proveedor LLM configurado.

### 2. Levantar el sistema

```bash
docker compose up -d --build
docker compose ps        # todos los servicios deben aparecer como «healthy»
```

Antes de arrancar cada servicio, una tarea aparte (`backend-migraciones`, `catalogo-migraciones`,
`itinerary-migraciones`) aplica sus migraciones y termina. El servicio solo arranca si su tarea terminó bien
y sus dependencias están sanas.

### 3. Cargar los datos de prueba

El orden importa: el catálogo referencia las cuentas del backend, y los itinerarios consultan el catálogo.

```bash
docker compose exec backend php artisan db:seed --force
docker compose exec catalogo php artisan db:seed --force
docker compose exec itinerary php artisan db:seed --force
```

Abre **http://localhost:8080** e inicia sesión con las [credenciales de demostración](#credenciales-de-demostración).

### Qué expone el gateway

| Ruta | Destino | Acceso |
| --- | --- | --- |
| `/` | backend | Páginas, sesión y API propia |
| `/api/catalogo/*` | catalogo-service | Solo `GET`/`HEAD` (ej.: `curl http://localhost:8080/api/catalogo/destinos`) |
| `/storage/{destinos,atractivos,establecimientos,rutas,actividades,actividades-rutas-demo}/*` | catalogo-service | Imágenes |

`itinerary-service`, `ai-service` y las rutas firmadas del catálogo no son accesibles desde fuera. Cada
respuesta lleva una cabecera `X-Request-ID` que también aparece en los logs del gateway y del backend
(`docker compose logs gateway backend`).

#### Configurar el gateway fuera de docker compose

El gateway es una imagen propia (`docker/gateway`): Nginx con la configuración como plantilla. Sus valores por
defecto son los de docker compose; en la nube se apunta a los servicios cambiando solo variables de entorno.
Un valor no válido impide que el contenedor arranque.

| Variable | Por defecto | Ejemplo en Cloud Run |
| --- | --- | --- |
| `GATEWAY_DESTINO_BACKEND` | `http://backend:8080` | `https://backend-xxxx.a.run.app` |
| `GATEWAY_DESTINO_CATALOGO` | `http://catalogo:8080` | `https://catalogo-xxxx.a.run.app` |
| `GATEWAY_HOST_ENVIADO` | `publico`: el `Host` del navegador | `destino`: el del servicio, que Cloud Run necesita para enrutar; el público viaja en `X-Forwarded-Host` |
| `GATEWAY_PROXIES_CONFIABLES` | Vacío | Rangos del balanceador de Google, separados por comas (p. ej. `35.191.0.0/16,130.211.0.0/22`) |
| `GATEWAY_PUERTO` | `PORT` si existe; si no, `80` | Sin definir: Cloud Run define `PORT` |
| `GATEWAY_RESOLVER` | El DNS del contenedor | Sin definir, o el DNS del clúster en Kubernetes |
| `GATEWAY_CLAVE_SERVICIO` | Vacío: nadie queda exento | Secreto de 32 a 128 caracteres compartido con ai-service (`CONTEXTO_CATALOGO_CLAVE_GATEWAY`): con la cabecera `X-Clave-Servicio` correcta no se le aplica el límite por IP. El gateway no la reenvía |

- **Destinos por HTTPS**: el gateway envía el nombre del servidor (SNI) y verifica su certificado.
- **IP real del cliente**: detrás de un balanceador, todas las peticiones llegarían desde su IP y los límites por
  IP afectarían a todos los usuarios a la vez. Solo cuando la petición llega desde un proxy de
  `GATEWAY_PROXIES_CONFIABLES` se toman la IP de `X-Forwarded-For` y el protocolo de `X-Forwarded-Proto`; de
  cualquier otro origen se ignoran, para que nadie pueda saltarse los límites falseando la cabecera. Los rangos
  exactos de la plataforma se confirman en el despliegue.
- **DNS**: los destinos se vuelven a resolver cada 10 s, así que el gateway sigue a los servicios aunque cambien
  de IP o se añadan réplicas.

### Límites frente a sobrecarga

| Capa | Límite |
| --- | --- |
| Gateway, por IP | 20 peticiones/s en general; 5/s en `/api/catalogo/*`; 20 `POST`/min en login, registro y recuperación; 10 `POST`/min al generar itinerarios. Al superarlo responde `429`. |
| Backend, por cuenta | Login: 5 fallos/min por correo e IP. Recuperación: 3 envíos de código cada 15 min y 5 intentos por código. Generación con IA: una en curso por turista, 3/min y 20/h. |
| ai-service, por usuario | 6 generaciones/min y 40/h. |
| PostgreSQL, por servicio | Conexiones: backend 35, catálogo 30, itinerary 20 (de 100). Consultas de hasta 5 s. Los aplica `postgres-limites` en cada arranque. |
| Apache, por contenedor | Procesos simultáneos (`APACHE_MAX_WORKERS`) por debajo del cupo de conexiones: ante un pico, las peticiones esperan en lugar de fallar. |

### Varias instancias y despliegue en la nube

Los servicios no guardan estado en el contenedor, así que se puede levantar varias instancias de cada uno:

```bash
docker compose up -d --scale backend=2 --scale catalogo=2 --scale itinerary=2
```

El gateway reparte entre ellas e incorpora las nuevas sin reiniciarse. Con 2 instancias se verificó que la
sesión, el token CSRF, los límites de login y de generación con IA, el bloqueo de una generación en curso, el
rechazo de una firma reutilizada y las imágenes del catálogo funcionan igual que con una sola, y que al caer
una instancia el usuario sigue trabajando sin perder la sesión.

ai-service se puede escalar igual; su límite propio por usuario se cuenta por instancia (ver abajo).

#### Migraciones como tarea aparte

Las instancias no migran al arrancar: si lo hicieran, varias réplicas competirían por aplicar los mismos
cambios. La migración se ejecuta **una vez por despliegue**, antes de poner en marcha la nueva versión:

| Entorno | Cómo se ejecuta |
| --- | --- |
| Docker Compose | Servicios `*-migraciones`, de los que dependen los servicios con `service_completed_successfully` |
| Cloud Run | Un *Cloud Run Job* con la misma imagen y la orden `php artisan migrate --force`, antes de desplegar la revisión |
| Kubernetes | Un `Job` por servicio antes de actualizar el `Deployment`; no un `initContainer`, que correría en cada réplica |

Para ejecutarlas a mano: `docker compose run --rm catalogo-migraciones`.

Mientras dura un despliegue conviven la versión anterior y la nueva sobre la misma base, así que cada
migración debe ser compatible con ambas (*expandir y contraer*): primero se añade lo nuevo (columnas
opcionales, tablas nuevas), se despliega el código que lo usa y, en un despliegue posterior, se retira lo
antiguo. Renombrar o borrar una columna en un solo paso rompería las instancias que aún no se actualizaron.

`EJECUTAR_MIGRACIONES=true` hace que el contenedor migre al arrancar; solo es adecuado con una única instancia.

#### Estado compartido entre instancias

Ninguna instancia guarda estado propio, así que se puede añadir réplicas
(`docker compose up -d --scale catalogo=2`):

| Estado | Dónde se guarda |
| --- | --- |
| Sesión del usuario (backend) | Tabla `sessions` de la base del backend |
| Límites de intentos, bloqueos y caché (backend, catálogo, itinerary) | Tablas `cache` y `cache_locks` de la base de cada servicio |
| Firmas entre servicios ya usadas | Catálogo e itinerary: caché en PostgreSQL. ai-service: Firestore |
| Límite de generaciones del ai-service | Memoria de cada instancia: con N instancias el límite efectivo es N veces el configurado; el backend aplica antes su propio límite compartido |
| Imágenes del catálogo | Volumen `catalogo-archivos` (ver abajo) |

#### Tareas de mantenimiento

Cada servicio con base SQL tiene una orden que ejecuta una vez todo su mantenimiento y termina:
`php artisan mantenimiento:ejecutar`. Solo borra lo que ya caducó, así que repetirla no tiene efectos.

| Servicio | Qué limpia |
| --- | --- |
| catalogo-service | Cargas temporales de imágenes caducadas o usadas, caché caducada y JWT ya usados caducados |
| itinerary-service | Caché caducada y JWT ya usados caducados |
| backend | Caché caducada (las sesiones caducadas las borra Laravel mientras atiende peticiones) |

Laravel solo elimina una entrada caducada de la caché en base de datos cuando alguien vuelve a leerla; sin
esta orden, los límites por IP o correo y los identificadores de cada JWT recibido se acumularían para siempre.

| Entorno | Quién la ejecuta cada hora |
| --- | --- |
| Docker Compose | `catalogo-programador`, `itinerary-programador` y `backend-programador`: la imagen de cada servicio con `schedule:work` |
| Cloud Run | Cloud Scheduler lanza un Cloud Run Job por servicio con `php artisan mantenimiento:ejecutar` |
| Kubernetes | Un `CronJob` por servicio con `concurrencyPolicy: Forbid` |

Aunque haya varios programadores, solo uno ejecuta cada hora: el turno se reserva en la tabla `cache_locks`
compartida. Para lanzarla a mano: `docker compose exec catalogo-programador php artisan mantenimiento:ejecutar`.

ai-service no tiene base SQL: guarda los JWT ya usados en la colección de Firestore `afirmaciones_usadas`.
En la nube, una política TTL de Firestore sobre su campo `expira_en` los borra sin ninguna tarea
(`gcloud firestore fields ttls update expira_en --collection-group=afirmaciones_usadas --enable-ttl`).

#### Archivos del catálogo

Solo catalogo-service guarda archivos; el resto de servicios no escribe en disco (sus logs salen por la
consola). Ambas carpetas viven en `storage/app`, montada sobre el volumen `catalogo-archivos`, que comparten
todas las instancias de `catalogo` y `catalogo-programador`:

| Carpeta | Contenido |
| --- | --- |
| `storage/app/private` | Imágenes recién subidas, en espera de guardarse en un registro. El mantenimiento horario borra las caducadas o ya usadas. |
| `storage/app/public` | Imágenes guardadas en destinos (portadas), atractivos, establecimientos, rutas y actividades. El catálogo las sirve por el gateway en `/storage/...`. |

Así, una imagen subida en una instancia puede guardarse desde otra y cualquiera puede servirla.

En la nube el disco de cada instancia es propio y efímero, así que esa carpeta se monta desde un bucket de
Cloud Storage con *Cloud Storage FUSE*, sin cambios en el código:

| Entorno | Montaje de `/var/www/html/storage/app` |
| --- | --- |
| Cloud Run | Volumen de tipo Cloud Storage en el servicio `catalogo` y en el Job de limpieza, con `uid=33,gid=33` (usuario `www-data`) |
| GKE | Driver CSI de Cloud Storage FUSE en el pod de `catalogo` |
| Kubernetes de Docker Desktop | Un volumen persistente local: tiene un solo nodo |

El bucket es privado: las imágenes siguen pasando por el catálogo, que valida la ruta y el tipo. FUSE es más
lento que un disco local, suficiente para imágenes de hasta 5 MB; servirlas directamente desde el bucket o una
CDN requeriría cambiar a un driver de almacenamiento de Laravel.

### Usar Firestore real en lugar del emulador

Define `FIREBASE_PROJECT_ID` y `FIRESTORE_CREDENCIALES_ARCHIVO` (ruta al JSON de la cuenta de servicio)
en `.env` y añade el archivo de configuración correspondiente:

```bash
docker compose -f docker-compose.yml -f docker-compose.firestore-real.yml up -d
```

### Publicar en un servidor con Docker

Para que otras personas abran el sistema desde su navegador (por ejemplo, en el servidor del curso). El despliegue
en Google Cloud es otro procedimiento (ver [Despliegue en la nube](#despliegue-en-la-nube)).

**Requisitos del servidor.** Docker Engine con Compose v2 y el puerto del gateway abierto en el firewall
(`GATEWAY_PORT`, 8080 por defecto). Con el flujo completo de pruebas en marcha, los 11 contenedores usan unos
730 MiB de RAM; el más pesado es el emulador de Firestore (unos 250 MiB). Conviene un servidor con al menos 2 GB
de RAM y 2 CPU, y unos 6 GB de disco para las imágenes de Docker (5,4 GB según `docker images`; el emulador de
Firestore ocupa 1,7 GB), más el espacio de los datos.

1. Copia el repositorio y genera el `.env` (paso 1 de arriba). Antes de levantar el sistema, edítalo:

   | Variable | Valor en el servidor | Si no se define |
   | --- | --- | --- |
   | `URL_PUBLICA` | Dirección con la que se abre el sistema, sin `/` final: `http://IP-del-servidor:8080` o, con dominio, `https://turismo.ejemplo.edu.pe` | Las imágenes del catálogo y el retorno del login con Google apuntan a `localhost`, que solo funciona en el propio equipo |
   | `DEMO_PASSWORD` | Contraseña de al menos 12 caracteres para las cuentas de demostración | Quedan con `password`: cualquiera podría entrar como administrador de la plataforma |
   | `MAIL_*` | Servidor SMTP real (ver `.env.docker.example`) | Los correos van a Mailpit, que en el servidor solo se ve desde la propia máquina: la verificación del registro de empresas, la recuperación de contraseña y los avisos del calendario no llegan a nadie |
   | `GEMINI_API_KEY` u `OPENAI_API_KEY` y su modelo | Clave del proveedor de IA | Los itinerarios se generan solo con los campos del formulario |

2. Levanta el sistema y carga los datos (pasos 2 y 3). Define `DEMO_PASSWORD` **antes** de cargar los datos. Si
   ya los cargaste con `password`, defínela, recrea el backend (`docker compose up -d backend`) y repite
   `docker compose exec backend php artisan db:seed --force`: las cuentas que aún tienen `password` pasan a la
   nueva contraseña, y las que ya se cambiaron no se tocan.
3. Comprueba desde otro equipo que abre `URL_PUBLICA` y que se ven el logo y las imágenes del catálogo.

El servidor también necesita **HTTPS**. Sin él, las contraseñas viajan sin cifrar y Google no permite iniciar
sesión con una dirección que no sea `localhost`. El gateway ya reenvía `X-Forwarded-Proto`, así que basta poner
delante un proxy con certificado. Se configurará cuando se conozcan los datos del servidor.

**Datos que se pierden al reiniciar.** El emulador de Firestore guarda en memoria las propuestas de IA y la
configuración de IA elegida en el panel. Al reiniciar, la configuración vuelve a la del `.env`. Para conservarlas,
usa [Firestore real](#usar-firestore-real-en-lugar-del-emulador).

#### Respaldo y restauración

Las bases de PostgreSQL y los volúmenes de archivos (imágenes del catálogo y logos) se respaldan por separado:

```bash
# Respaldo (con el sistema en marcha)
for base in tourism_backend tourism_catalogo tourism_itinerary; do
  docker compose exec -T postgres pg_dump -U postgres -Fc "$base" > "respaldo-$base.dump"
done
for volumen in catalogo-archivos backend-archivos; do
  docker run --rm -v "tourismcloud_$volumen:/datos:ro" alpine tar czf - -C /datos . > "respaldo-$volumen.tgz"
done

# Restauración (detén antes los servicios que usan cada base)
docker compose stop backend backend-programador catalogo catalogo-programador itinerary itinerary-programador ai gateway
for base in tourism_backend tourism_catalogo tourism_itinerary; do
  docker compose exec -T postgres pg_restore -U postgres --clean --if-exists -d "$base" < "respaldo-$base.dump"
done
for volumen in catalogo-archivos backend-archivos; do
  docker run --rm -i -v "tourismcloud_$volumen:/datos" alpine tar xzf - -C /datos < "respaldo-$volumen.tgz"
done
docker compose up -d
```

En Windows con Git Bash, antepón `MSYS_NO_PATHCONV=1` a las órdenes `docker run` para que no reescriba `/datos`.
Los archivos de respaldo contienen datos personales (cuentas y correos): guárdalos fuera del repositorio.

### Detener y limpiar

```bash
docker compose down        # detiene y elimina los contenedores; conserva los datos
docker compose down -v     # además borra las bases de datos y las imágenes subidas
```

### Problemas comunes

| Síntoma | Causa y solución |
| --- | --- |
| `Genera el .env con scripts/generar-env-docker.php` | Falta el `.env` de la raíz: ejecuta el paso 1. |
| El puerto 8080 está ocupado | Cambia `GATEWAY_PORT` en `.env` (y el puerto de `URL_PUBLICA`, si la definiste) y abre ese puerto. |
| Desde otro equipo no se ven las imágenes, o el login con Google vuelve a `localhost` | Falta `URL_PUBLICA` en `.env`: defínela y recrea los servicios con `docker compose up -d`. |
| Un servicio no llega a «healthy» | Revisa sus logs: `docker compose logs <servicio>`. |
| Un servicio se queda en «Created» | Falló su tarea de migraciones: `docker compose logs <servicio>-migraciones`. |
| Cambiaste contraseñas en `.env` y PostgreSQL las rechaza | Las bases se crean solo la primera vez: `docker compose down -v` y vuelve a levantar. |

## Requisitos

- **PHP 8.4** con extensiones habituales de Laravel (`pdo_pgsql`, `mbstring`, `openssl`, `ctype`, `fileinfo`, `tokenizer`, `xml`, `curl`).
- **Composer 2.x**
- **Node.js 20+** y **npm** (para compilar los recursos con Vite + Tailwind).
- **PostgreSQL 16** (la aplicación y las pruebas usan PostgreSQL; no SQLite).

Dependencias principales declaradas en `backend/composer.json`: Laravel `^13.17`, Sanctum `^4.3`,
Socialite `^5.31`. Las versiones instaladas quedan fijadas en `composer.lock` / `package-lock.json`.

## Instalación y configuración

> Esta instalación sin Docker levanta **solo el backend** y sirve para desarrollar en tu equipo. El sistema
> completo (los cuatro servicios, el gateway y Firestore) se instala con [Docker](#ejecutar-con-docker). La
> instalación manual de todos los servicios en un servidor sin Docker aún no está documentada.

Desde la raíz del repositorio:

```bash
cd backend
```

1. Instalar dependencias de PHP:

```bash
composer install
```

2. Crear el archivo de entorno a partir del ejemplo y generar la clave de la aplicación:

```bash
cp .env.example .env
php artisan key:generate
```

3. Crear la base de datos en PostgreSQL (una vez):

```bash
createdb -U postgres tourismcloud_ai
```

4. Configurar la conexión en `.env` (valores por defecto del ejemplo) con la contraseña de tu
   PostgreSQL local. El `.env` está en `.gitignore` y nunca debe subirse al repositorio.

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=tourismcloud_ai
DB_USERNAME=postgres
DB_PASSWORD=tu_password_local
```

5. Ejecutar las migraciones y cargar los datos de demostración:

```bash
php artisan migrate
php artisan db:seed
```

6. Instalar dependencias de frontend y compilar los recursos:

```bash
npm install
npm run build
```

> Atajo: `composer run setup` ejecuta en una sola orden los pasos 1, 2, 5 (migraciones) y 6.

## Ejecución

```bash
php artisan serve
```

La aplicación queda disponible en `http://localhost:8000`.

Para desarrollo con recarga de recursos, en una segunda terminal:

```bash
npm run dev
```

(o `composer run dev`, que levanta servidor y recursos en paralelo).

## Credenciales de demostración

El seeder carga cuentas de prueba **ficticias**. Todas usan la contraseña `password` y solo se crean en
entornos de desarrollo; en producción, el administrador de la plataforma se crea con
`php artisan plataforma:crear-administrador {email}`:

| Rol | Email | Panel |
| --- | --- | --- |
| Administrador de la plataforma | `plataforma@tourismcloud.test` | Empresas (incluida la dirección de su portal), todos los usuarios y configuración de IA |
| Administrador de empresa | `admin@tourismcloud.test` | Personal, destinos y portal de Antonella Tours (`/admin/empresa`) |
| Operador turístico | `operador@tourismcloud.test` | Atractivos, actividades y rutas propias |
| Proveedor | `proveedor@tourismcloud.test` | Establecimientos y tendencias de preferencias |
| Turista | `turista@tourismcloud.test` | Catálogo, preferencias, itinerarios y agenda |

Cada empresa tiene su portal público en `/e/{empresa}`, con su catálogo, logo, color, idioma y botón de
WhatsApp; `/` lista las empresas activas. En local: `/e/antonella-tours` y `/e/agencia-de-prueba-andes`.
Las direcciones anteriores `/catalogo/...` redirigen (301) al portal de la empresa inicial.

Una empresa nueva se registra en `/registro-empresa`: confirma su correo y el administrador de la plataforma
aprueba o rechaza la solicitud en **Empresas → Solicitudes**. En Docker, si `.env` no define un servidor
SMTP, los correos llegan a Mailpit (http://localhost:8025) y no salen a internet. Para enviarlos de verdad,
define en `.env` las variables `MAIL_*` (ver `.env.docker.example`); la contraseña nunca se sube al repositorio.

## Datos de prueba

El catálogo proviene del levantamiento de información con **Antonella Tours** (Chimbote): lugares,
paquetes, duraciones, reseñas publicadas de la agencia y coordenadas de los atractivos (tomadas en
Google Maps). Los destinos nacionales se cargan inactivos hasta registrar sus lugares.

**Logo de la empresa.** `EmpresaSeeder` copia `backend/database/seeders/recursos/antonella-tours-logo.png` al
disco de logos (`EMPRESAS_DISCO`: el volumen `backend-archivos` en Docker y Cloud Storage en la nube). Solo lo
hace si la empresa no tiene logo o si su archivo se perdió; nunca reemplaza el que se subió desde «Mi empresa».
Para cambiar el logo de una instalación nueva, reemplaza ese archivo (PNG, JPG o WebP, hasta 1 MB y
1024×1024 px, las mismas reglas del panel) y ejecuta `php artisan db:seed --class=EmpresaSeeder --force`.

**Precios y horarios** (el operador y el proveedor los ajustan desde su panel):

| Registro | Precio | Horario |
| --- | --- | --- |
| Plaza Mayor, Plaza Grau y Malecón | Gratuito | Todos los días, 06:00–22:00 |
| Cerro de la Juventud | Gratuito | Todos los días, 07:00–18:00 |
| Caleta Colorada | Gratuito | Todos los días, 06:00–18:00 |
| Catedral de Nuevo Chimbote | Gratuito | Lunes a sábado 07:00–19:00; domingo 07:00–13:00 |
| Tour Isla Blanca | S/ 80 por persona | Sábado y domingo, 07:00–12:00 |
| Cerro de la Juventud y experiencia gastronómica | S/ 60 por persona | Todos los días, 09:00–13:00 |
| Caleta Colorada diferenciado | S/ 50 por persona | Sábado y domingo, 06:00–11:00 |
| City Tour Chimbote y Nuevo Chimbote | S/ 35 por persona | Todos los días, 09:00–13:00 |
| Salón de la Causa | Rango bajo | Martes a domingo, 10:00–17:00 |
| Hotel Remanso | Rango medio | Todos los días, todo el día |
| Antonella Tours (agencia) | Rango medio | Lunes a viernes 09:00–19:00; sábado 09:00–13:00 |
| *Andes:* Laguna Parón / Plaza de Armas de Caraz | S/ 30 / gratuito | 07:00–17:00 / 06:00–22:00 |

Al volver a ejecutar el seeder sobre una base existente, un precio u horario solo se actualiza si conserva
el valor de la carga inicial: no se pisan los cambios hechos desde los paneles.

- `DatabaseSeeder` ejecuta `EmpresaSeeder` en todos los entornos: crea la organización Antonella Tours (ID 1) y las cuentas inactivas, sin contraseña, que firman sus reseñas (IDs 101–103, nombre e inicial del apellido). En `local` y `testing` ejecuta además `BackendSeeder`, que agrega las cuentas demo y una empresa ficticia de prueba (Agencia de prueba · Andes).
- `php artisan migrate` en `backend` crea `organizaciones`, `usuarios`, `password_reset_tokens` y `favoritos`, las tablas de sesión y caché (`sessions`, `cache`, `cache_locks`) y el historial `migrations` de Laravel. En una base existente, el comando conserva las tablas históricas ya creadas.
- En producción, `backend` usa las APIs de preferencias e itinerarios. Configura los orígenes y la firma entre servicios en el entorno desplegado.

Para reconstruir desde cero en una base limpia:

```bash
php artisan migrate:fresh --seed
```

## Flujo principal del negocio

**Empresas**

1. Una agencia u operador se registra en `/registro-empresa` con su **RUC**, confirma su correo y el
   administrador de la plataforma aprueba la solicitud.
2. El administrador de la empresa da de alta a su personal y registra sus destinos, cada uno con su **portada**
   (opcional) y su operador. Los operadores registran atractivos, actividades y rutas, y los proveedores, sus
   establecimientos. Todo queda en el portal de la empresa (`/e/{empresa}`).

**Turistas**

3. El turista explora el catálogo del portal (atractivos, establecimientos, actividades y rutas), guarda
   favoritos y deja valoraciones.
4. Registra sus preferencias (presupuesto, días, horarios e intereses) y recibe recomendaciones.
5. Arma un itinerario de dos formas:
   - **Manual:** elige el destino y las fechas, y el sistema compone las visitas de cada día respetando su
     presupuesto, horario e intereses; después puede ajustarlas.
   - **Con IA:** escribe indicaciones en texto libre (las fechas, con el año) y ai-service genera una propuesta
     con Gemini a partir del catálogo; el turista la revisa y la acepta o la descarta. Sin indicaciones, la
     propuesta se arma sin llamar al modelo de lenguaje.
6. Envía el plan a la agencia («Enviar a la agencia»): acepta que la agencia vea su nombre, su correo y el
   plan con sus fechas, y puede dejar un teléfono o WhatsApp. El plan queda fijo; puede retirar el envío antes
   de la fecha de inicio y mientras la agencia no lo haya atendido.
7. La agencia lo ve en su **Calendario de viajes** (`/operador/calendario` con los destinos asignados al
   operador; `/admin/calendario` con toda la empresa), en vista mensual o semanal. Desde el detalle contacta
   al turista, lo marca como atendido (el turista lo ve como «Atendido por la agencia») o lo cancela con un
   motivo que el turista recibe por correo. El operador asignado al destino (o, si no hay uno, los
   administradores) recibe un correo con cada viaje nuevo.

**Planes**

| Plan | Precio | Incluye |
| --- | --- | --- |
| Empresa Gratis / Pro | S/0 / S/99 al mes | 3 / 10 personas activas; con Pro, logo y color propios en el portal y edición de los datos de la empresa |
| Turista Gratis / Pro | S/0 / S/9.90 al mes | 3 / 5 itinerarios con IA por semana (se renueva el lunes a las 00:00, hora de Lima) |

El cobro es una suscripción mensual en soles con **Mercado Pago** (modo de prueba), que confirma el pago con un
aviso firmado; junto al precio se muestra una referencia en dólares con la tasa del BCRP/SBS. Se configura con
`MERCADOPAGO_ACCESS_TOKEN` y `MERCADOPAGO_WEBHOOK_SECRET` en el backend; para demostraciones sin pago existe
`php artisan planes:activar-pro`. Detalles en las secciones 11.1 y 11.2 del
[plan de migración](docs/migracion/plan-de-migracion.md).

El control de acceso se aplica por empresa, por rol y por propiedad del dato: cada empresa ve solo su
catálogo y sus viajes; cada operador o proveedor gestiona solo lo suyo, y cada turista accede solo a sus
preferencias e itinerarios.

## Contratos de API (OpenAPI)

Cada servicio publica su contrato OpenAPI 3.1 en [`docs/api/`](docs/api). Lo genera
[Scramble](https://scramble.dedoc.co) a partir del código (rutas, reglas de validación y recursos), así que no
se mantiene a mano. Lo valida [Redocly](https://redocly.com/docs/cli) y lo comprueban contra el sistema en
ejecución las [pruebas de API](pruebas-api/README.md).

| Servicio | Operaciones | Autenticación | Contrato |
| --- | --- | --- | --- |
| catalogo-service | 67 | Lecturas públicas del catálogo (`/api/catalogo/*`); el resto, identidad firmada | [catalogo-service.openapi.json](docs/api/catalogo-service.openapi.json) |
| itinerary-service | 27 | Identidad firmada (turista, operador, administrador o proveedor según la ruta) | [itinerary-service.openapi.json](docs/api/itinerary-service.openapi.json) |
| ai-service | 6 | Identidad firmada (turista o administrador) | [ai-service.openapi.json](docs/api/ai-service.openapi.json) |
| backend (API JSON) | 3 | Tipo de cambio público; aceptar una propuesta exige sesión y token CSRF | [backend.openapi.json](docs/api/backend.openapi.json) |

**Identidad firmada.** El backend envía a cada microservicio un JWT HS256 con el usuario, su rol y su estado.
Cada servicio tiene su propio secreto y su audiencia (`aud`). El JWT dura 30 s, se acepta una sola vez (`jti`)
y queda ligado al método, la ruta, el `Content-Type` y el hash del cuerpo. Los claims están detallados en el
esquema de seguridad de cada contrato.

**Respuestas de error comunes:**

| Código | Cuándo | Cuerpo |
| --- | --- | --- |
| `401` | Falta la identidad firmada, no es válida, venció o ya se usó | `{"error": {"codigo": "identidad_no_autenticada", "mensaje": "…"}}` |
| `403` | El rol no corresponde, la cuenta está inactiva o el recurso es de otro usuario | `{"error": {"codigo": "acceso_denegado", "mensaje": "…"}}` |
| `404` | El recurso no existe o no es del usuario (no se distinguen) | `{"message": "Not Found"}` |
| `419` | backend: falta el token CSRF o no es válido | `{"message": "CSRF token mismatch."}` |
| `422` | Datos no válidos | `{"message": "…", "errors": {"campo": ["…"]}}` (actividades: `{"error": {"codigo": "datos_invalidos", "campos": {…}}}`) |
| `429` | Se superó un límite (ver [Límites frente a sobrecarga](#límites-frente-a-sobrecarga)); `Retry-After` indica la espera | `{"message": "Too Many Attempts."}` |
| `503` | La verificación de identidad o una dependencia no está disponible | `{"error": {"codigo": "identidad_no_disponible", "mensaje": "…"}}` |

### Consultar la documentación

```bash
docker compose --profile docs up -d documentacion     # Swagger UI con los cuatro contratos: http://localhost:8081
```

Para probar los microservicios directamente, el archivo `docker-compose.depuracion.yml` publica sus puertos
solo en `127.0.0.1`: catálogo en 8001, itinerarios en 8002 e IA en 8003. Las rutas protegidas siguen
exigiendo la identidad firmada; la [colección de Postman](pruebas-api/README.md) la genera sola.

```bash
docker compose -f docker-compose.yml -f docker-compose.depuracion.yml up -d
```

### Regenerar y validar los contratos

Scramble es una dependencia de desarrollo: no está en las imágenes de Docker, y su configuración (un
`DocumentacionApiServiceProvider` por servicio) no hace nada sin ella. Después de cambiar una ruta, una regla
de validación o un recurso:

```bash
cd catalogo-service && php artisan scramble:export --path=../docs/api/catalogo-service.openapi.json
cd itinerary-service && php artisan scramble:export --path=../docs/api/itinerary-service.openapi.json
cd ai-service && php artisan scramble:export --path=../docs/api/ai-service.openapi.json
cd backend && php artisan scramble:export --path=../docs/api/backend.openapi.json

npx @redocly/cli@1.34.5 lint --config docs/api/redocly.yaml docs/api/*.openapi.json
node pruebas-api/generar-coleccion.mjs
```

### Versionado

La plataforma sigue versionado semántico y su versión vigente está en [`version.env`](version.env)
(la `1.0.0` es el monolito, etiqueta `v1.0.0`; la `2.0.0`, los microservicios; la 3.0.0 se publica por etapas
`3.0.0-alpha.N`). Los contratos usan esa versión como
`info.version`: al regenerarlos, exporta con `APP_VERSION` definida (p. ej. `APP_VERSION=2.0.0 php artisan
scramble:export ...`). Los cambios de cada versión están en [CHANGELOG.md](CHANGELOG.md), y
`GET /api/version` devuelve la versión desplegada. Las rutas no llevan versión (`/api/...`): sus únicos
consumidores son el backend y los otros servicios, que se despliegan juntos.

- **Cambios compatibles**, como un campo o una ruta nuevos, solo suben la versión menor.
- **Cambios incompatibles en las APIs internas** siguen el patrón expandir y contraer: se añade lo nuevo, se
  migran los consumidores y luego se retira lo antiguo, sin romper un despliegue a medias.
- **El prefijo `/api/v1`** se introducirá cuando la API pública (la lectura del catálogo por el gateway) tenga
  consumidores externos que no se desplieguen con el sistema.

Ejemplo:

```bash
curl -H "Accept: application/json" http://localhost:8080/api/exchange-rate/pen-usd
```

## Pruebas

Las pruebas corren sobre PostgreSQL en una base **exclusiva cuyo nombre termina en `_test`**
(configurada en `backend/phpunit.xml` como `tourismcloud_ai_test`). Créala una vez:

```bash
createdb -U postgres tourismcloud_ai_test
```

Ejecutar la suite:

```bash
php artisan test
```

Las pruebas que necesitan PostgreSQL en catalogo-service, itinerary-service y la del mantenimiento
(`MantenimientoTest`, en los tres servicios) se omiten si no se define su conexión. `MANTENIMIENTO_TEST_DB` es un
JSON con `host`, `port`, `database`, `username` y `password`; cada prueba crea un esquema temporal y lo borra al
terminar.

Filtrar una prueba concreta:

```bash
php artisan test --filter=PreferenciasAccesoTest
```

## Seguridad

- El archivo `.env` está ignorado por Git; solo se versiona `.env.example` con **marcadores**, sin secretos reales.
- No se suben al repositorio contraseñas, claves API ni credenciales de base de datos.
- Las claves de servicios externos (Google OAuth, Google Maps, Gemini, Mercado Pago) se inyectan por variables
  de entorno; en la nube llegan desde Secret Manager.
- Los servicios internos solo aceptan peticiones con identidad firmada (JWT de un solo uso), y los avisos de
  Mercado Pago solo se aceptan con su firma.

## Módulos

Usuarios y empresas (incluidos los planes y el cobro), Destinos, Atractivos, Establecimientos, Actividades,
Rutas, Valoraciones, Preferencias, Itinerarios (manuales, con IA y envío a la agencia), Calendario de viajes,
Agenda y Dashboard. La generación con IA vive en `ai-service`.
