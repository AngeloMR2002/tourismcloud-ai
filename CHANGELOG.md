# Historial de versiones

Todas las versiones de TourismCloud AI. El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y la numeración, [versionado semántico](https://semver.org/lang/es/) (`MAYOR.MENOR.PARCHE`):

- **MAYOR**: cambios incompatibles en la arquitectura, el modelo de datos o las direcciones públicas.
- **MENOR**: funciones nuevas compatibles con la versión anterior.
- **PARCHE**: correcciones que no cambian el comportamiento esperado.

La versión vigente está en [`version.env`](version.env); los servicios la reciben como `APP_VERSION`, el
backend la muestra en el pie de página y en `GET /api/version`, y los contratos OpenAPI la usan como
`info.version`. Cada versión publicada lleva una etiqueta de Git `vX.Y.Z`.

## [Sin publicar]

Rumbo a **3.0.0 (SaaS multiempresa)**: varias empresas de turismo en la misma plataforma, cada una con su
catálogo aislado, su portal (`/e/{empresa}`) y su configuración (nombre, logo e idioma).

### Añadido
- Versionamiento de la plataforma: `version.env`, `GET /api/version`, versión en el pie de página y en los
  contratos OpenAPI, y este historial.
- Datos por empresa ([AD-02](docs/arquitectura/multinube-y-multiempresa.md), revisada):
  - La identidad firmada lleva la empresa del usuario (claim `org`) hacia catálogo e itinerary, como ya hacía
    hacia ai-service.
  - Destinos, atractivos, establecimientos, actividades, rutas e itinerarios pertenecen a una empresa
    (`organizacion_id`). Cada empresa solo ve y modifica lo suyo; un recurso de otra empresa responde 404.
  - Los paneles de operador y proveedor exigen una cuenta de empresa; el administrador sin empresa administra
    la plataforma.
  - Filtro `organizacion_id` en el catálogo público y en la consulta interna, para el portal de cada empresa.
  - Las tendencias del proveedor solo cuentan a los turistas que planificaron con su empresa.
  - En local, una segunda empresa de prueba (Agencia de prueba · Andes) con su propio catálogo.

### Cambiado
- AD-02: de «silo primero» a tablas compartidas con aislamiento en la aplicación y claves foráneas compuestas;
  RLS queda como segunda capa.
- Los datos existentes pasan a la empresa inicial (`EMPRESA_ORGANIZACION_ID`, por defecto Antonella Tours) con
  una migración, sin recrear las bases.
- Solo el administrador de plataforma crea preferencias en nombre de un turista; el administrador de una
  empresa gestiona las de quienes planificaron con ella.

## [2.0.0] - Sin publicar

Se publica al unir la rama `feature/microservicios` con `main`.

### Cambiado
- La aplicación monolítica se divide en microservicios, cada uno con su propia base PostgreSQL:
  - **backend**: páginas web (BFF), sesión, usuarios, organizaciones y favoritos.
  - **catalogo-service**: destinos, atractivos, establecimientos, actividades, rutas, horarios y valoraciones.
  - **itinerary-service**: preferencias de los turistas, itinerarios y agenda.
  - **ai-service**: generación y optimización de itinerarios y recomendaciones, con historial en Firestore.
- Las llamadas entre servicios usan identidad firmada (JWT HS256) con un secreto por servicio receptor.

### Añadido
- Generación de itinerarios con optimización determinista e integración de Gemini (principal) y OpenAI
  (respaldo); el módulo de IA del monolito estaba vacío.
- Horarios semanales en actividades, atractivos y establecimientos.
- API Gateway (Nginx) como única entrada, con límites de peticiones y trazabilidad por `request_id`.
- Contenedores Docker y `docker-compose.yml` para todo el sistema; manifiestos de Kubernetes probados en local.
- Contratos OpenAPI por servicio, pruebas de contrato con Newman y pruebas de carga con k6.
- Diagramas de arquitectura, plan de migración a GCP y decisiones de arquitectura (multinube y multiempresa).
- Datos reales de la empresa Antonella Tours (Chimbote): catálogo, reseñas y coordenadas.
- Portada con los destinos de la empresa e indicador Disponible o Cerrado temporalmente.
- Inicio de sesión con Google con validación del parámetro `state` y verificación TLS.

## [1.0.0] - 2026-11-14

Etiqueta `v1.0.0` (commit `c2c0e16`).

### Añadido
- Aplicación Laravel monolítica en `backend/`, con PostgreSQL y vistas Blade.
- Módulos de destinos, atractivos, establecimientos, actividades, rutas y valoraciones.
- Preferencias de los turistas, recomendaciones, itinerarios, agenda y panel.
- Usuarios con roles de administrador, operador turístico, proveedor y turista.
