# TourismCloud AI

Plataforma web para planificación turística: permite consultar y administrar destinos,
atractivos, establecimientos, actividades y rutas, registrar preferencias del turista y
construir itinerarios persistentes que respetan presupuesto, horarios e intereses.

Proyecto del curso **Aplicaciones en la Nube** — Universidad Nacional del Santa.

- **Repositorio:** https://github.com/AngeloMR2002/tourismcloud-ai

> La generación avanzada de itinerarios con IA (LLM + optimización de restricciones) está
> planificada para la Unidad II. En esta entrega, la composición de visitas del itinerario
> se realiza con una regla determinista a partir de los datos y preferencias registrados.

## Estructura del repositorio

| Carpeta | Contenido |
| --- | --- |
| `backend/` | Aplicación web Laravel + Blade que actúa como BFF: sesión, usuarios, roles y pantallas. Puerto 8000. [README](backend/README.md) |
| `catalogo-service/` | Microservicio del catálogo turístico: destinos, atractivos, establecimientos, actividades, rutas y valoraciones. Puerto 8001. [README](catalogo-service/README.md) |
| `itinerary-service/` | Microservicio de preferencias e itinerarios. Puerto 8002. [README](itinerary-service/README.md) |
| `ai-service/` | Microservicio de IA: generación de itinerarios con LLM y recomendaciones. Puerto 8003. [README](ai-service/README.md) |
| `frontend/` | Documento de intención de una SPA (sin implementación todavía). |

El navegador solo se comunica con `backend/`. Cada servicio tiene su propia base de datos y su README
con endpoints, variables y pruebas. La forma más sencilla de levantar el sistema completo es con Docker
(siguiente sección). Las secciones posteriores describen la instalación manual de `backend/`.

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

Cada servicio aplica sus migraciones al arrancar y espera a que sus dependencias estén sanas.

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
| `/storage/{atractivos,establecimientos,rutas,actividades,actividades-rutas-demo}/*` | catalogo-service | Imágenes |

`itinerary-service`, `ai-service` y las rutas firmadas del catálogo no son accesibles desde fuera. Cada
respuesta lleva una cabecera `X-Request-ID` que también aparece en los logs del gateway y del backend
(`docker compose logs gateway backend`).

### Límites frente a sobrecarga

| Capa | Límite |
| --- | --- |
| Gateway, por IP | 20 peticiones/s en general; 5/s en `/api/catalogo/*`; 20 `POST`/min en login, registro y recuperación; 10 `POST`/min al generar itinerarios. Al superarlo responde `429`. |
| Backend, por cuenta | Login: 5 fallos/min por correo e IP. Recuperación: 3 envíos de código cada 15 min y 5 intentos por código. Generación con IA: una en curso por turista, 3/min y 20/h. |
| ai-service, por usuario | 6 generaciones/min y 40/h. |
| PostgreSQL, por servicio | Conexiones: backend 35, catálogo 30, itinerary 20 (de 100). Consultas de hasta 5 s. Los aplica `postgres-limites` en cada arranque. |
| Apache, por contenedor | Procesos simultáneos (`APACHE_MAX_WORKERS`) por debajo del cupo de conexiones: ante un pico, las peticiones esperan en lugar de fallar. |

### Usar Firestore real en lugar del emulador

Define `FIREBASE_PROJECT_ID` y `FIRESTORE_CREDENCIALES_ARCHIVO` (ruta al JSON de la cuenta de servicio)
en `.env` y añade el archivo de configuración correspondiente:

```bash
docker compose -f docker-compose.yml -f docker-compose.firestore-real.yml up -d
```

### Detener y limpiar

```bash
docker compose down        # detiene y elimina los contenedores; conserva los datos
docker compose down -v     # además borra las bases de datos y las imágenes subidas
```

### Problemas comunes

| Síntoma | Causa y solución |
| --- | --- |
| `Genera el .env con scripts/generar-env-docker.php` | Falta el `.env` de la raíz: ejecuta el paso 1. |
| El puerto 8080 está ocupado | Cambia `GATEWAY_PORT` en `.env` y abre ese puerto. |
| Un servicio no llega a «healthy» | Revisa sus logs: `docker compose logs <servicio>`. |
| Cambiaste contraseñas en `.env` y PostgreSQL las rechaza | Las bases se crean solo la primera vez: `docker compose down -v` y vuelve a levantar. |

## Requisitos

- **PHP 8.4** con extensiones habituales de Laravel (`pdo_pgsql`, `mbstring`, `openssl`, `ctype`, `fileinfo`, `tokenizer`, `xml`, `curl`).
- **Composer 2.x**
- **Node.js 20+** y **npm** (para compilar los recursos con Vite + Tailwind).
- **PostgreSQL 16** (la aplicación y las pruebas usan PostgreSQL; no SQLite).

Dependencias principales declaradas en `backend/composer.json`: Laravel `^13.17`, Sanctum `^4.3`,
Socialite `^5.31`. Las versiones instaladas quedan fijadas en `composer.lock` / `package-lock.json`.

## Instalación y configuración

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

El seeder carga usuarios de prueba con datos **sintéticos**. Todos usan la contraseña `password`
y son válidos solo en entornos de desarrollo:

| Rol | Email | Panel |
| --- | --- | --- |
| Administrador | `admin@tourismcloud.test` | Usuarios, destinos y supervisión general |
| Operador turístico | `operador@tourismcloud.test` | Atractivos, actividades y rutas propias |
| Proveedor | `proveedor@tourismcloud.test` | Establecimientos y tendencias de preferencias |
| Turista | `turista@tourismcloud.test` | Catálogo, preferencias, itinerarios y agenda |

## Datos de prueba

Los datos cargados por los seeders son **sintéticos** y coherentes con el dominio turístico
(destinos del Perú, atractivos, establecimientos, etc.); no representan oferta comercial real.

- `DatabaseSeeder` ejecuta `BackendSeeder`, que registra organizaciones y usuarios de demostración en entornos `local` y `testing`. En producción, el seeder predeterminado deja la base sin cuentas demo.
- `php artisan migrate` en `backend` crea `organizaciones`, `usuarios`, `password_reset_tokens` y `favoritos`, más el historial `migrations` de Laravel. En una base existente, el comando conserva las tablas históricas ya creadas.
- En producción, `backend` usa las APIs de preferencias e itinerarios. Configura los orígenes y la firma entre servicios en el entorno desplegado.

Para reconstruir desde cero en una base limpia:

```bash
php artisan migrate:fresh --seed
```

## Flujo principal del negocio

1. El turista explora los catálogos públicos (atractivos, establecimientos, actividades, rutas).
2. Registra sus preferencias (presupuesto, días, horarios e intereses).
3. Crea un itinerario: el sistema vincula su preferencia y compone visitas por día respetando
   presupuesto, horario preferido y categorías de interés, y las persiste.
4. Consulta el itinerario y la agenda posteriormente.

El control de acceso se aplica por rol y por propiedad del dato (cada operador/proveedor gestiona
solo lo suyo; cada turista accede solo a sus preferencias e itinerarios).

## API REST disponible

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/exchange-rate/pen-usd` | Tipo de cambio USD→PEN (base USD, quote PEN) con fecha y fuente; responde `503` si no hay cotización válida. |

Ejemplo:

```bash
curl -H "Accept: application/json" http://localhost:8000/api/exchange-rate/pen-usd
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

Filtrar una prueba concreta:

```bash
php artisan test --filter=PreferenciasAccesoTest
```

## Seguridad

- El archivo `.env` está ignorado por Git; solo se versiona `.env.example` con **marcadores**, sin secretos reales.
- No se suben al repositorio contraseñas, claves API ni credenciales de base de datos.
- Las claves de servicios externos (Google OAuth, Google Maps) se inyectan por variables de entorno.

## Módulos

Usuarios, Destinos, Atractivos, Establecimientos, Actividades, Rutas, Preferencias, Itinerarios,
Agenda, Valoraciones y Dashboard. El módulo de IA está preparado como estructura para la evolución
de la Unidad II.
