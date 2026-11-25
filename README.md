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
| `backend/` | Aplicación Laravel (monolito modular con vistas Blade). Es la app ejecutable. |
| `frontend/` | Documento de intención de una SPA (sin implementación todavía). |
| `ai-service/` | Documento de arquitectura del futuro servicio de IA (sin implementación todavía). |

La interfaz ejecutable y verificable está en `backend/`. Los pasos siguientes aplican sobre esa carpeta.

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

4. Configurar la conexión en `.env` (valores por defecto del ejemplo). **No** uses `DB_PASSWORD=secret`
   en un entorno real: reemplázalo por la contraseña de tu PostgreSQL local. El `.env` está en `.gitignore`
   y nunca debe subirse al repositorio.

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
