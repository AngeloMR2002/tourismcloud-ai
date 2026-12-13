# itinerary-service — TourismCloud AI

Microservicio dueño de las **preferencias del turista** y de los **itinerarios**: días, visitas,
agenda y resúmenes. También guarda las propuestas de IA que el turista acepta.

| | |
| --- | --- |
| **Puerto local** | `8002` |
| **Persistencia** | PostgreSQL (base propia, por defecto `tourism_itinerary`) |
| **Lo consume** | `backend` |
| **Depende de** | `catalogo-service`, para validar categorías, destinos y visitas |

Este servicio no se expone al navegador: solo lo llama `backend`.

## Datos que gestiona

| Tabla | Contenido |
| --- | --- |
| `preferencias_turista`, `preferencia_categoria` | Presupuesto, días, horario preferido e intereses del turista. |
| `itinerarios`, `itinerario_dias`, `itinerario_items` | Itinerarios con sus días y visitas. `propuesta_id` enlaza con la propuesta de IA aceptada. |
| `identidad_afirmaciones_cache` | Tokens ya usados (protección contra reutilización). |

Los turistas, destinos y recursos del catálogo se referencian por ID, sin claves foráneas entre servicios.

## Autenticación

Todas las rutas exigen una **identidad firmada** por `backend`: un JWT HS256 de un solo uso, válido
30 segundos, con audiencia `tourismcloud-itinerary` y ligado al método, la ruta y el hash del cuerpo.
Cada grupo de rutas exige un rol concreto y una cuenta activa.

Para consultar el catálogo, este servicio firma sus propias peticiones con
`CATALOGO_IDENTIDAD_FIRMADA_SECRET` en nombre del usuario que hizo la solicitud.

## Endpoints

| Método | Ruta | Rol | Descripción |
| --- | --- | --- | --- |
| `GET`, `PUT` | `/api/turista/preferencias/mia` | turista | Consulta y guarda sus preferencias. |
| `GET` | `/api/turista/contexto-generacion` | turista | Preferencias y reglas de composición que `backend` envía a `ai-service`. |
| `GET`, `POST` | `/api/turista/itinerarios` | turista | Lista y crea itinerarios (composición determinista). |
| `POST` | `/api/turista/itinerarios/propuestas/aceptar` | turista | Guarda una propuesta de IA aceptada. Es idempotente por `propuesta_id`. |
| `GET` | `/api/turista/itinerarios/agenda`, `/resumen`, `/opciones` | turista | Agenda, resumen y opciones de formulario. |
| `GET`, `DELETE` | `/api/turista/itinerarios/{id}` | turista | Detalle y eliminación de un itinerario propio. |
| `POST`, `PUT`, `DELETE` | `/api/turista/itinerarios/{id}/items[/{itemId}]` | turista | Gestión de visitas. |
| `GET`, `POST`, `PUT`, `DELETE` | `/api/admin/preferencias[/{id}]` | administrador | Gestión de preferencias. |
| `GET` | `/api/admin/itinerarios/resumen` | administrador | Resumen global. |
| `GET` | `/api/proveedor/preferencias/recientes` | proveedor | Tendencias de preferencias. |
| `GET` | `/up` | — | Comprobación de salud. |

## Variables de entorno

Copia `.env.example` a `.env`. Además de las variables `DB_*`:

| Variable | Descripción |
| --- | --- |
| `ITINERARY_IDENTIDAD_FIRMADA_SECRET` | Secreto con el que `backend` firma sus llamadas; debe ser **igual** en ambos. Mínimo 32 caracteres. |
| `CATALOGO_URL` | Origen del catálogo, sin `/api` (por defecto `http://127.0.0.1:8001`). |
| `CATALOGO_IDENTIDAD_FIRMADA_SECRET` | Debe ser **igual** al de `catalogo-service`. |
| `ITINERARY_DEMO_TURISTA_ID` | Opcional; ver «Datos de demostración». |

Genera un secreto con: `php -r "echo bin2hex(random_bytes(32));"`

## Puesta en marcha local

Requisitos: PHP 8.4, Composer 2, PostgreSQL 16 y `catalogo-service` en ejecución.

```bash
cd itinerary-service
composer install
cp .env.example .env
php artisan key:generate
createdb -U postgres tourism_itinerary
php artisan migrate
php artisan serve --port=8002
```

## Datos de demostración

Carga antes `BackendSeeder` en `backend` y `CatalogoSeeder` en `catalogo-service`, y deja el catálogo
en ejecución: el seeder lo consulta para resolver los IDs de categorías y visitas.

```bash
php artisan db:seed
```

En local se usa por defecto el turista demo de `BackendSeeder` (ID 4), también si la variable está
vacía. En un despliegue de pruebas con `APP_ENV=production`, define `ITINERARY_DEMO_TURISTA_ID` con el
ID de esa cuenta en `backend` y ejecuta:

```bash
php artisan migrate --force
php artisan db:seed --class=ItinerarySeeder --force
```

Inicia sesión en `backend` con ese turista para ver **Demo · Dos días en Chimbote** en Itinerarios y
Agenda. Si el turista ya tiene preferencias, el seeder las conserva.

## Pruebas

```bash
php artisan test
```

Las pruebas de integración usan PostgreSQL real en un esquema temporal que se borra al terminar. Se
omiten si no defines la base de pruebas:

| Variable | Valor por defecto |
| --- | --- |
| `PREFERENCIAS_TEST_DB_DATABASE` | (obligatoria) |
| `PREFERENCIAS_TEST_DB_HOST` | `127.0.0.1` |
| `PREFERENCIAS_TEST_DB_PORT` | `5432` |
| `PREFERENCIAS_TEST_DB_USERNAME` | `postgres` |
| `PREFERENCIAS_TEST_DB_PASSWORD` | vacío |
