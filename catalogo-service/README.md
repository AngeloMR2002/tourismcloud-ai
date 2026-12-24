# catalogo-service — TourismCloud AI

Microservicio dueño de la **oferta turística**: destinos, categorías de interés, atractivos,
establecimientos, actividades, rutas con sus paradas, horarios, imágenes y valoraciones.

| | |
| --- | --- |
| **Puerto local** | `8001` |
| **Persistencia** | PostgreSQL (base propia, por defecto `tourism_catalogo`) e imágenes en `storage/app` |
| **Lo consumen** | `backend`, `itinerary-service` y `ai-service` |
| **Depende de** | Ningún otro servicio |

Los usuarios viven en `backend`. El catálogo guarda solo sus identificadores (`operador_id`,
`proveedor_id`, `usuario_id`) como referencias lógicas, sin claves foráneas entre servicios.

## Autenticación

- Las rutas `/api/catalogo/*` son **públicas** y solo devuelven información visible.
- El resto exige una **identidad firmada**: un JWT HS256 de un solo uso, válido 30 segundos, con
  audiencia `tourismcloud-catalogo` y ligado al método, la ruta y el hash del cuerpo. Lo firman
  `backend` e `itinerary-service` con el mismo secreto (`CATALOGO_IDENTIDAD_FIRMADA_SECRET`).
- El catálogo comprueba la **propiedad** de cada recurso (un operador solo modifica lo suyo) y, en
  actividades, que el operador esté activo. En `/api/admin/destinos` solo verifica la firma: el rol
  de administrador lo exige `backend` antes de firmar.

## Endpoints

**Públicos**

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/catalogo/estado` | Estado del servicio. |
| `GET` | `/api/catalogo/destinos`, `/api/catalogo/destinos/{id}` | Destinos. |
| `GET` | `/api/catalogo/atractivos`, `.../opciones`, `.../{id}` | Atractivos, opciones de filtro (destinos y categorías) y detalle. |
| `GET` | `/api/catalogo/establecimientos`, `.../opciones`, `.../{id}` | Establecimientos. |
| `GET` | `/api/catalogo/actividades`, `.../{id}` | Actividades. |
| `GET` | `/api/catalogo/rutas`, `.../opciones`, `.../{id}` | Rutas y sus paradas. |
| `GET` | `/api/catalogo/valoraciones/resumenes`, `.../{tipo}/{recursoId}` | Valoraciones de atractivos y establecimientos. |
| `GET` | `/storage/{atractivos,establecimientos,rutas}/...` | Imágenes publicadas. |

**Con identidad firmada**

| Prefijo | Usuario previsto | Operaciones |
| --- | --- | --- |
| `/api/admin/destinos` | administrador | Listar, ver, crear, editar (con portada opcional) y cambiar estado. |
| `/api/operador/atractivos` | operador turístico | CRUD, estado, portada, galería y cargas temporales de imágenes. |
| `/api/operador/actividades` | operador turístico activo | CRUD, estado, portada y opciones (destinos y categorías). |
| `/api/operador/rutas` | operador turístico | CRUD, estado, opciones y portada. |
| `/api/proveedor/establecimientos` | proveedor | CRUD, estado, portada, galería y cargas temporales. |
| `/api/usuario/valoraciones/...` | usuario autenticado | Ver, guardar y eliminar su valoración. |
| `/api/moderacion/valoraciones/{id}` | administrador | Eliminar la valoración de otro usuario. Exige en el token la acción `valoraciones.eliminar_terceros`, que `backend` solo concede a administradores. |
| `/api/consulta-catalogo/{tipo}` | servicios internos | Búsqueda por IDs o filtros de destinos, categorías, atractivos, actividades, establecimientos y rutas. |

## Variables de entorno

Copia `.env.example` a `.env`. Además de las variables `DB_*`:

| Variable | Descripción |
| --- | --- |
| `APP_URL` | Origen público del servicio (`http://localhost:8001`); se usa para las URLs de las imágenes. |
| `CATALOGO_IDENTIDAD_FIRMADA_SECRET` | Debe ser **igual** en `backend` e `itinerary-service`. Mínimo 32 caracteres. El nombre anterior, `IDENTIDAD_FIRMADA_SECRET`, se sigue aceptando. |
| `CATALOGO_DEMO_*_ID` | Opcionales; ver «Datos de demostración». |

Genera un secreto con: `php -r "echo bin2hex(random_bytes(32));"`

## Puesta en marcha local

Requisitos: PHP 8.4, Composer 2 y PostgreSQL 16.

```bash
cd catalogo-service
composer install
cp .env.example .env
php artisan key:generate
createdb -U postgres tourism_catalogo
php artisan migrate
php artisan serve --port=8001
```

Las cargas temporales de imágenes que no se confirman se eliminan cada hora con tareas programadas.
En desarrollo, ejecútalas en otra terminal con `php artisan schedule:work`.

## Datos de demostración

Ejecuta primero el seeder de `backend`, porque el catálogo referencia sus cuentas (demo y autores de reseñas). Luego:

```bash
php artisan db:seed
```

El seeder usa por defecto los IDs del operador y del proveedor demo de `BackendSeeder` (1 y 2),
también si las variables están vacías. Si tus cuentas tienen otros IDs, configura
`CATALOGO_DEMO_OPERADOR_ID` y `CATALOGO_DEMO_PROVEEDOR_ID`.

En un despliegue de pruebas con `APP_ENV=production`, configura los dos IDs y carga el seeder de
forma explícita:

```bash
php artisan migrate --force
php artisan db:seed --class=CatalogoSeeder --force
```

Los datos provienen del levantamiento de información con Antonella Tours. **Chimbote** es el único
destino activo: seis atractivos, los cuatro paquetes locales como actividades con horario, el Salón de
la Causa, el Hotel Remanso, la agencia con sus reseñas publicadas y la ruta del City Tour. Los nueve
destinos nacionales (entre ellos **Tumbes**) quedan inactivos y sin operador hasta registrar sus lugares.
Los atractivos, el Hotel Remanso y la agencia tienen coordenadas tomadas en Google Maps; precios en 0 y
horarios supuestos quedan pendientes de confirmar con la empresa.
Para probar Recomendaciones, registra en `backend` un interés **Playas** o **Cultura e historia**.

## Pruebas

```bash
php artisan test
```

Las suites que necesitan PostgreSQL real se omiten si no defines su variable. Cada una crea un
esquema temporal y lo borra al terminar. El valor es un JSON con la conexión:

```bash
export CONSULTA_CATALOGO_TEST_DB='{"host":"127.0.0.1","port":5432,"database":"tourism_catalogo_test","username":"postgres","password":"..."}'
```

Variables disponibles: `ACTIVIDADES_HORARIOS_TEST_DB`, `ATRACTIVOS_TEST_DB`,
`CATALOGO_SEEDER_TEST_DB`, `CONSULTA_CATALOGO_TEST_DB`, `ESTABLECIMIENTOS_TEST_DB`,
`RUTAS_TEST_DB` y `VALORACIONES_TEST_DB`.
