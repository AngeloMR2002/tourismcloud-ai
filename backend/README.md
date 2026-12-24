# backend — TourismCloud AI

Aplicación web principal (Laravel + Blade). Funciona como **BFF (Backend for Frontend)**: atiende al
navegador, gestiona la sesión, los usuarios y los roles, y compone cada pantalla con los datos de los
microservicios. La lógica de negocio del catálogo, los itinerarios y la IA vive en esos servicios.

| | |
| --- | --- |
| **Puerto local** | `8000` |
| **Persistencia** | PostgreSQL (`organizaciones`, `usuarios`, `favoritos`) |
| **Lo consume** | El navegador |
| **Depende de** | `catalogo-service` (8001), `itinerary-service` (8002) y `ai-service` (8003) |

## Responsabilidades

- **Identidad:** inicio de sesión con correo o con Google (Socialite), roles (administrador, operador
  turístico, proveedor y turista) y estado de la cuenta.
- **Presentación:** vistas Blade de todos los módulos (Destinos, Atractivos, Establecimientos,
  Actividades, Rutas, Valoraciones, Preferencias, Itinerarios, Agenda, Recomendaciones, IA y Dashboard).
- **Orquestación:** cada llamada a un microservicio lleva una identidad firmada con el usuario de la
  sesión. Por ejemplo, al generar un itinerario con IA, obtiene las preferencias de
  `itinerary-service` y las envía a `ai-service` dentro del cuerpo firmado.

## Comunicación con los microservicios

Cada llamada lleva un JWT HS256 de un solo uso, válido 30 segundos, ligado al método, la ruta y el
hash del cuerpo. Cada servicio tiene **su propio secreto**:

| Servicio | URL | Secreto | Debe coincidir con |
| --- | --- | --- | --- |
| Catálogo | `CATALOGO_URL` | `CATALOGO_IDENTIDAD_FIRMADA_SECRET` | `catalogo-service` e `itinerary-service` |
| Itinerarios | `ITINERARY_URL` | `ITINERARY_IDENTIDAD_FIRMADA_SECRET` | `itinerary-service` |
| IA | `AI_SERVICE_URL` | `AI_IDENTIDAD_FIRMADA_SECRET` | `ai-service` |

Cada secreto debe tener al menos 32 caracteres y ser distinto de `APP_KEY`; si no, la llamada no se
envía. Usa además un secreto distinto para cada servicio: los clientes de itinerarios y de IA
rechazan uno repetido. Genera uno con: `php -r "echo bin2hex(random_bytes(32));"`

## Endpoints JSON

Además de las páginas web, expone:

| Método | Ruta | Autenticación | Descripción |
| --- | --- | --- | --- |
| `GET` | `/api/exchange-rate/pen-usd` | Pública | Tipo de cambio USD→PEN (BCRP/SBS); `503` si no hay cotización válida. |
| `POST` | `/api/ia/itinerarios/propuestas/{id}/aceptar` | Sesión de turista | Acepta una propuesta de IA y la guarda en `itinerary-service`. |
| `GET` | `/up` | Pública | Comprobación de salud. |

## Puesta en marcha local

Requisitos: PHP 8.4, Composer 2, Node.js 20+ y PostgreSQL 16. Los microservicios deben estar en
ejecución para usar los módulos que dependen de ellos.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
createdb -U postgres tourismcloud_ai
php artisan migrate
php artisan db:seed
npm install && npm run build
php artisan serve
```

`php artisan db:seed` crea las cuentas demo (contraseña `password`, solo en `local` y `testing`) con
IDs fijos que usan los seeders de los demás servicios: operador 1, proveedor 2, administrador 3 y
turista 4. Carga después `CatalogoSeeder` y luego `ItinerarySeeder`.

### Límites de subida de archivos

La subida de imágenes se ajusta a los valores por defecto de PHP:

- **Por imagen:** máximo 2 MB (`imagen_portada` y cada elemento de `galeria`).
- **Galería:** imagen de portada más hasta 5 imágenes.
- **Total por envío:** máximo 8 MB.
- Coincide con `upload_max_filesize=2M` y `post_max_size=8M`, así que no requiere configurar el servidor.

## Pruebas

Las pruebas usan una base PostgreSQL exclusiva cuyo nombre termina en `_test`
(`tourismcloud_ai_test`, configurada en `phpunit.xml`):

```bash
createdb -U postgres tourismcloud_ai_test
php artisan test
```

Los microservicios se simulan con `Http::fake`. La suite `ConsumidoresCatalogoTest` necesita además
`CONSUMIDORES_TEST_DB` con un JSON de conexión PostgreSQL; sin esa variable se omite.
