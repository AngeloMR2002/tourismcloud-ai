# Modelo de datos y diccionario de datos

> Generado a partir de las migraciones de Laravel de cada servicio, ejecutadas en bases PostgreSQL 16/17 vacías
> y leídas desde `information_schema` y `pg_catalog`. Coincide con la estructura desplegada en Cloud SQL
> (versión `3.0.0-alpha.25`). Diagramas: [modelo general](../diagramas/modelo-datos.png),
> [backend](../diagramas/modelo-datos-backend.png), [catálogo](../diagramas/modelo-datos-catalogo.png) e
> [itinerarios](../diagramas/modelo-datos-itinerarios.png).

## Contenido

1. [Visión general](#1-visión-general)
2. [Decisiones de diseño y normalización](#2-decisiones-de-diseño-y-normalización)
3. [Referencias lógicas entre bases](#3-referencias-lógicas-entre-bases)
4. [Base `tourism_backend` (backend)](#4-base-tourism_backend-backend)
5. [Base `tourism_catalogo` (catalogo-service)](#5-base-tourism_catalogo-catalogo-service)
6. [Base `tourism_itinerary` (itinerary-service)](#6-base-tourism_itinerary-itinerary-service)
7. [Firestore (ai-service)](#7-firestore-ai-service)
8. [Tablas técnicas](#8-tablas-técnicas)
9. [Reconstruir la base](#9-reconstruir-la-base)

## 1. Visión general

Cada microservicio es dueño de sus datos (patrón *database per service*): ningún servicio lee la base de otro;
los datos ajenos se piden por API con un JWT firmado. En la nube las tres bases viven en la misma instancia de
Cloud SQL, cada una con su rol dueño (migraciones) y su rol de aplicación (sin permisos para alterar tablas).

| Almacén | Servicio | Contenido | Tablas de dominio | Tablas técnicas |
| --- | --- | --- | --- | --- |
| PostgreSQL `tourism_backend` | backend | Identidad, empresas, favoritos, planes y cuota de IA | 4 | 5 |
| PostgreSQL `tourism_catalogo` | catalogo-service | Catálogo turístico de cada empresa | 17 | 4 |
| PostgreSQL `tourism_itinerary` | itinerary-service | Preferencias, itinerarios y envíos a la agencia | 5 | 4 |
| Firestore (nativo) | ai-service | Solicitudes de IA y su trazabilidad, afirmaciones usadas, configuración del LLM | 3 colecciones | — |
| Cloud Storage | backend y catalogo-service | Logos de empresas; portadas y galerías del catálogo (en la base solo se guarda la ruta) | — | — |

**Convenciones.** Claves primarias `bigint` autoincrementales (salvo las cargas temporales, con `uuid`); importes
en `numeric(10,2)` en soles; coordenadas en `numeric(10,7)`; fechas en UTC; nombres en español y en `snake_case`.
Las restricciones de dominio (estados, rangos, formatos) se aplican en la base con `CHECK`, además de validarse
en la aplicación.

## 2. Decisiones de diseño y normalización

| Decisión | Justificación |
| --- | --- |
| Tercera forma normal en las entidades de dominio | Cada atributo depende solo de la clave: las categorías, horarios, paradas, días y visitas están en tablas propias y no en listas dentro de una columna |
| Tablas intermedias para muchos a muchos (`*_categoria`) con clave primaria compuesta | Un atractivo, establecimiento, actividad o preferencia tiene varias categorías y una categoría se usa en muchos registros; la clave compuesta impide duplicados |
| Clave foránea compuesta `(destino_id, organizacion_id)` hacia `destinos(id, organizacion_id)` | Garantiza en la base que un atractivo, establecimiento, actividad o ruta pertenezca a la misma empresa que su destino: aislamiento entre empresas (AD-02) |
| `organizacion_id` repetido en las tablas del catálogo y en `itinerarios` | Desnormalización controlada: permite filtrar por empresa con un índice en cada consulta sin cruzar bases; la clave compuesta anterior mantiene la coherencia |
| `horarios` con tres claves foráneas excluyentes (`CHECK num_nonnulls(...) = 1`) | Un solo modelo de horario para tres entidades, con integridad referencial real (a diferencia de una asociación polimórfica) |
| Asociaciones polimórficas (`imagenes`, `valoraciones`, `itinerario_items`, `favoritos`) | El recurso puede ser de varios tipos; el tipo se restringe con `CHECK` o en la aplicación y hay índice por `(tipo, id)` |
| Sin claves foráneas entre bases | Cada servicio tiene su base; las referencias a otro servicio se validan por API al escribir (p. ej. itinerary-service consulta el catálogo antes de aceptar una visita) |
| Imágenes como archivos en Cloud Storage y ruta en la base | No se guardan binarios en tablas; las cargas pasan por una tabla temporal con caducidad de 1 h y se publican dentro de la transacción |
| Borrado lógico (`deleted_at`) en atractivos, establecimientos y actividades | Los itinerarios ya guardados conservan sus referencias aunque el recurso se retire del catálogo |
| Reglas de negocio como `CHECK` | Plan Pro con fecha de vencimiento, suscripción de Mercado Pago completa, rol coherente con la empresa, envío con fechas, atención con autor, cancelación con motivo, horas de fin posteriores al inicio |
| Resultado de la IA en Firestore y no en PostgreSQL | Documento semiestructurado (entrada, propuesta, historial de etapas) que solo lee ai-service; el itinerario aceptado se normaliza en `itinerarios`, `itinerario_dias` e `itinerario_items` con `propuesta_id` para la trazabilidad |

## 3. Referencias lógicas entre bases

No son claves foráneas (están en bases distintas). Se representan con líneas punteadas en el diagrama general.

| Tabla (servicio) | Columna | Referencia a | Cómo se garantiza |
| --- | --- | --- | --- |
| `destinos` (catalogo-service) | `organizacion_id` | `organizaciones` (backend) | Se toma de la identidad firmada (JWT), no del cuerpo de la petición |
| `destinos` (catalogo-service) | `operador_id` | `usuarios` (backend) | El backend valida que el usuario sea operador de la misma empresa |
| `establecimientos` (catalogo-service) | `proveedor_id` | `usuarios` (backend) | Se toma de la identidad firmada del proveedor |
| `valoraciones` (catalogo-service) | `usuario_id` | `usuarios` (backend) | Se toma de la identidad firmada del turista |
| `favoritos` (backend) | `recurso_id + tipo` | `atractivos, actividades, rutas, establecimientos` (catalogo-service) | El backend consulta el recurso en el catálogo antes de guardarlo |
| `itinerarios` (itinerary-service) | `turista_id` | `usuarios` (backend) | Se toma de la identidad firmada del turista |
| `itinerarios` (itinerary-service) | `atendido_por` | `usuarios` (backend) | Se toma de la identidad firmada del usuario de la empresa |
| `itinerarios` (itinerary-service) | `organizacion_id` | `organizaciones` (backend) | Se toma de la identidad firmada (JWT), no del cuerpo de la petición |
| `itinerarios` (itinerary-service) | `destino_id` | `destinos` (catalogo-service) | itinerary-service consulta el catálogo: el destino debe estar activo y ser de la empresa |
| `itinerarios` (itinerary-service) | `propuesta_id` | `solicitudes_ia` (ai-service (Firestore)) | El backend lee la propuesta de ai-service; índice único por turista: se acepta una sola vez |
| `preferencias_turista` (itinerary-service) | `turista_id` | `usuarios` (backend) | Se toma de la identidad firmada del turista |
| `preferencia_categoria` (itinerary-service) | `categoria_id` | `categorias_interes` (catalogo-service) | Se valida contra el catálogo al guardar las preferencias |
| `itinerario_items` (itinerary-service) | `entidad_id + entidad_tipo` | `atractivos, establecimientos, actividades` (catalogo-service) | itinerary-service valida cada visita en el catálogo (existe, pertenece al destino y respeta horarios) |

## 4. Base `tourism_backend` (backend)

Identidad, empresas, favoritos, planes y cuota de IA. Diagrama: [modelo-datos-backend.png](../diagramas/modelo-datos-backend.png).

### 4.1 `organizaciones`

Empresas turísticas (inquilinos). Cada una tiene su portal, su catálogo y su plan.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `nombre` | varchar(150) | No |  |  | Nombre comercial. |
| `tipo` | varchar(50) | No |  |  | `agencia_viajes`, `operador_turistico` o `proveedor_servicios` (validado en la aplicación). |
| `descripcion` | text | Sí |  |  | Descripción. |
| `estado` | varchar(20) | No | `'activo'` |  | `pendiente` (solicitud en revisión), `activo`, `inactivo` o `rechazada`. |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `slug` | varchar(60) | No |  | UK | Identificador en la URL del portal de la empresa. |
| `logo_ruta` | varchar(255) | Sí |  |  | Ruta del logo en el bucket del backend (plan Pro). |
| `idioma` | varchar(2) | No | `'es'` |  | Idioma del portal: `es` o `en`. |
| `color_primario` | varchar(7) | Sí |  |  | Color del portal en hexadecimal (plan Pro). |
| `whatsapp` | varchar(15) | Sí |  |  | Número de WhatsApp de contacto, con código de país. |
| `correo_contacto` | varchar(150) | Sí |  |  | Correo de contacto público de la empresa. |
| `revisada_at` | timestamp | Sí |  |  | Fecha en que el administrador de plataforma revisó la solicitud. |
| `revisada_por` | bigint | Sí |  | FK | Administrador de plataforma que revisó la solicitud. |
| `motivo_rechazo` | varchar(500) | Sí |  |  | Motivo del rechazo; obligatorio si el estado es `rechazada`. |
| `ruc` | varchar(11) | Sí |  | UK | RUC peruano de 11 dígitos. |
| `plan` | varchar(10) | No | `'gratis'` |  | Plan de la empresa: `gratis` o `pro`. |
| `plan_vence_el` | date | Sí |  |  | Fin del plan Pro; obligatorio si el plan es `pro`. |
| `mp_suscripcion_id` | varchar(64) | Sí |  | UK | ID de la suscripción en Mercado Pago (preapproval). |
| `mp_suscripcion_estado` | varchar(20) | Sí |  |  | Estado en Mercado Pago: `pending`, `authorized`, `paused` o `cancelled`. |
| `mp_proximo_cobro_el` | date | Sí |  |  | Fecha del próximo cobro informada por Mercado Pago. |

| Restricción o índice | Definición |
| --- | --- |
| FK `revisada_por` | → `usuarios(id)` al borrar: SET NULL · cardinalidad 0..1:N |
| Check `chk_organizaciones_color` | `CHECK (((color_primario IS NULL) OR (color_primario ~ '^#[0-9a-f]{6}$')))` |
| Check `chk_organizaciones_estado` | `CHECK ((estado IN ('pendiente', 'activo', 'inactivo', 'rechazada')))` |
| Check `chk_organizaciones_idioma` | `CHECK ((idioma IN ('es', 'en')))` |
| Check `chk_organizaciones_mp_completa` | `CHECK (((mp_suscripcion_id IS NULL) = (mp_suscripcion_estado IS NULL)))` |
| Check `chk_organizaciones_mp_estado` | `CHECK (((mp_suscripcion_estado IS NULL) OR (mp_suscripcion_estado IN ('pending', 'authorized', 'paused', 'cancelled'))))` |
| Check `chk_organizaciones_plan` | `CHECK ((plan IN ('gratis', 'pro')))` |
| Check `chk_organizaciones_plan_vence` | `CHECK (((plan = 'pro') = (plan_vence_el IS NOT NULL)))` |
| Check `chk_organizaciones_rechazo` | `CHECK (((estado = 'rechazada') = (motivo_rechazo IS NOT NULL)))` |
| Check `chk_organizaciones_ruc` | `CHECK (((ruc IS NULL) OR (ruc ~ '^(10\|15\|17\|20)[0-9]{9}$')))` |
| Check `chk_organizaciones_slug` | `CHECK ((slug ~ '^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$'))` |
| Check `chk_organizaciones_whatsapp` | `CHECK (((whatsapp IS NULL) OR (whatsapp ~ '^[1-9][0-9]{7,14}$')))` |
| Única `uq_organizaciones_mp_suscripcion` | `UNIQUE mp_suscripcion_id` |
| Única `uq_organizaciones_ruc` | `UNIQUE ruc` |
| Única `uq_organizaciones_slug` | `UNIQUE slug` |
| Índice `idx_organizaciones_solicitudes` | `(created_at)` — parcial: `WHERE (estado IN ('pendiente', 'rechazada'))` |

### 4.2 `usuarios`

Cuentas de la plataforma: administrador de plataforma, turistas y personal de las empresas.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `organizacion_id` | bigint | Sí |  | FK | Empresa del usuario; nula para turistas y el administrador de plataforma. |
| `nombre` | varchar(100) | No |  |  | Nombres. |
| `apellido` | varchar(100) | No |  |  | Apellidos. |
| `email` | varchar(150) | No |  | UK | Correo de acceso (único). |
| `google_id` | varchar(255) | Sí |  |  | Identificador de la cuenta de Google, si inicia sesión con Google. |
| `email_verified_at` | timestamp | Sí |  |  | Fecha de verificación del correo. |
| `password` | varchar(255) | Sí |  |  | Hash de la contraseña; nulo si solo usa Google. |
| `rol` | varchar(30) | No |  |  | `administrador_plataforma`, `turista`, `administrador`, `operador_turistico` o `proveedor`. |
| `estado` | varchar(20) | No | `'activo'` |  | `activo` o `inactivo`. |
| `remember_token` | varchar(100) | Sí |  |  | Token de la opción «recordarme». |
| `created_at` | timestamp | Sí |  |  | Fecha de creación. |
| `updated_at` | timestamp | Sí |  |  | Fecha de la última modificación. |
| `plan` | varchar(10) | No | `'gratis'` |  | Plan del turista: `gratis` o `pro` (solo turistas pueden tener `pro`). |
| `plan_vence_el` | date | Sí |  |  | Fin del plan Pro del turista. |
| `mp_suscripcion_id` | varchar(64) | Sí |  | UK | ID de la suscripción del turista en Mercado Pago. |
| `mp_suscripcion_estado` | varchar(20) | Sí |  |  | Estado de la suscripción en Mercado Pago. |
| `mp_proximo_cobro_el` | date | Sí |  |  | Fecha del próximo cobro. |

| Restricción o índice | Definición |
| --- | --- |
| FK `organizacion_id` | → `organizaciones(id)` al borrar: RESTRICT · cardinalidad 0..1:N |
| Check `chk_usuarios_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Check `chk_usuarios_mp_completa` | `CHECK (((mp_suscripcion_id IS NULL) = (mp_suscripcion_estado IS NULL)))` |
| Check `chk_usuarios_mp_estado` | `CHECK (((mp_suscripcion_estado IS NULL) OR (mp_suscripcion_estado IN ('pending', 'authorized', 'paused', 'cancelled'))))` |
| Check `chk_usuarios_plan` | `CHECK ((plan IN ('gratis', 'pro')))` |
| Check `chk_usuarios_plan_turista` | `CHECK (((plan = 'gratis') OR (rol = 'turista')))` |
| Check `chk_usuarios_plan_vence` | `CHECK (((plan = 'pro') = (plan_vence_el IS NOT NULL)))` |
| Check `chk_usuarios_rol` | `CHECK ((rol IN ('administrador_plataforma', 'turista', 'administrador', 'operador_turistico', 'proveedor')))` |
| Check `chk_usuarios_rol_empresa` | `CHECK ((((rol IN ('administrador_plataforma', 'turista')) AND (organizacion_id IS NULL)) OR ((rol IN ('administrador', 'operador_turistico', 'proveedor')) AND (organizacion_id IS NOT NULL))))` |
| Única `uq_usuarios_mp_suscripcion` | `UNIQUE mp_suscripcion_id` |
| Única `usuarios_email_unique` | `UNIQUE email` |

### 4.3 `favoritos`

Recursos del catálogo que un turista marcó como favoritos.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `usuario_id` | bigint | No |  | FK | Turista. |
| `tipo` | varchar(24) | No |  |  | `atractivo`, `actividad`, `ruta` o `establecimiento` (validado en la aplicación). |
| `recurso_id` | bigint | No |  |  | ID del recurso en el catálogo (referencia lógica a catalogo-service). |
| `created_at` | timestamp | Sí |  |  | Fecha de creación. |
| `updated_at` | timestamp | Sí |  |  | Fecha de la última modificación. |

| Restricción o índice | Definición |
| --- | --- |
| FK `usuario_id` | → `usuarios(id)` al borrar: CASCADE · cardinalidad 1:N |
| Única `favoritos_usuario_id_tipo_recurso_id_unique` | `UNIQUE (usuario_id, tipo, recurso_id)` |

### 4.4 `generaciones_ia`

Registro de cada generación con IA, para la cuota semanal del plan del turista.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `usuario_id` | bigint | No |  | FK | Turista que generó. |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Momento de la generación (se cuentan las de la semana). |

| Restricción o índice | Definición |
| --- | --- |
| FK `usuario_id` | → `usuarios(id)` al borrar: CASCADE · cardinalidad 1:N |
| Índice `idx_generaciones_ia_usuario_fecha` | `(usuario_id, created_at)` |

## 5. Base `tourism_catalogo` (catalogo-service)

Catálogo turístico de cada empresa. Diagrama: [modelo-datos-catalogo.png](../diagramas/modelo-datos-catalogo.png).

### 5.1 `destinos`

Destinos turísticos de una empresa (ciudad o zona que agrupa el resto del catálogo).

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `organizacion_id` | bigint | No |  |  | Empresa dueña del registro (referencia lógica a `organizaciones` del backend). |
| `operador_id` | bigint | Sí |  |  | Operador turístico asignado (referencia lógica a `usuarios`); recibe los avisos de viajes. |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `pais` | varchar(100) | No |  |  | País. |
| `region` | varchar(100) | Sí |  |  | Región o departamento. |
| `ciudad` | varchar(100) | Sí |  |  | Ciudad. |
| `latitud` | numeric(10,7) | Sí |  |  | Latitud (WGS84). |
| `longitud` | numeric(10,7) | Sí |  |  | Longitud (WGS84). |
| `estado` | varchar(20) | No | `'activo'` |  | Estado: `activo` o `inactivo` (los inactivos no se muestran al turista). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `imagen_portada` | varchar(500) | Sí |  |  | Ruta de la portada en el almacenamiento de archivos (bucket del catálogo). |

| Restricción o índice | Definición |
| --- | --- |
| Check `chk_destinos_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Check `chk_destinos_latitud` | `CHECK (((latitud IS NULL) OR ((latitud >= (-90)) AND (latitud <= (90)))))` |
| Check `chk_destinos_longitud` | `CHECK (((longitud IS NULL) OR ((longitud >= (-180)) AND (longitud <= (180)))))` |
| Check `chk_destinos_organizacion` | `CHECK (organizacion_id > 0)` |
| Única `uq_destinos_id_organizacion` | `UNIQUE (id, organizacion_id)` |
| Índice `idx_destinos_operador` | `(operador_id)` |
| Índice `idx_destinos_organizacion` | `(organizacion_id)` |

### 5.2 `categorias_interes`

Categorías de interés compartidas (cultura, aventura, gastronomía...).

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `nombre` | varchar(100) | No |  | UK | Nombre de la categoría (único). |
| `descripcion` | text | Sí |  |  | Descripción. |

| Restricción o índice | Definición |
| --- | --- |
| Única `categorias_interes_nombre_key` | `UNIQUE nombre` |

### 5.3 `atractivos`

Lugares que se visitan en un destino.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `destino_id` | bigint | No |  | FK | Destino al que pertenece. |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `costo_entrada` | numeric(10,2) | No | `0` |  | Costo de la entrada en soles (0 si es gratuito). |
| `duracion_estimada_min` | integer | Sí |  |  | Duración estimada en minutos. |
| `latitud` | numeric(10,7) | Sí |  |  | Latitud (WGS84). |
| `longitud` | numeric(10,7) | Sí |  |  | Longitud (WGS84). |
| `imagen_portada` | varchar(500) | Sí |  |  | Ruta de la portada en el almacenamiento de archivos (bucket del catálogo). |
| `estado` | varchar(20) | No | `'activo'` |  | Estado: `activo` o `inactivo` (los inactivos no se muestran al turista). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `deleted_at` | timestamp | Sí |  |  | Fecha de borrado lógico; nulo si está vigente. |
| `organizacion_id` | bigint | No |  | FK | Empresa dueña del registro (referencia lógica a `organizaciones` del backend). |

| Restricción o índice | Definición |
| --- | --- |
| FK `destino_id, organizacion_id` | → `destinos(id, organizacion_id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_atractivos_costo` | `CHECK ((costo_entrada >= (0)))` |
| Check `chk_atractivos_duracion` | `CHECK (((duracion_estimada_min IS NULL) OR (duracion_estimada_min > 0)))` |
| Check `chk_atractivos_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Check `chk_atractivos_latitud` | `CHECK (((latitud IS NULL) OR ((latitud >= (-90)) AND (latitud <= (90)))))` |
| Check `chk_atractivos_longitud` | `CHECK (((longitud IS NULL) OR ((longitud >= (-180)) AND (longitud <= (180)))))` |
| Índice `idx_atractivos_destino` | `(destino_id)` |
| Índice `idx_atractivos_estado` | `(estado)` |
| Índice `idx_atractivos_organizacion` | `(organizacion_id)` |

### 5.4 `atractivo_categoria`

Relación muchos a muchos entre atractivos y categorías de interés.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `atractivo_id` | bigint | No |  | PK, FK | Atractivo. |
| `categoria_id` | bigint | No |  | PK, FK | Categoría de interés. |

| Restricción o índice | Definición |
| --- | --- |
| FK `atractivo_id` | → `atractivos(id)` al borrar: CASCADE · cardinalidad 1:N |
| FK `categoria_id` | → `categorias_interes(id)` al borrar: CASCADE · cardinalidad 1:N |
| Índice `idx_atractivo_categoria_categoria` | `(categoria_id)` |

### 5.5 `establecimientos`

Hoteles, restaurantes, transportes y otros servicios de un destino.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `destino_id` | bigint | No |  | FK | Destino al que pertenece. |
| `proveedor_id` | bigint | Sí |  |  | Proveedor que lo administra (referencia lógica a `usuarios`). |
| `tipo` | varchar(50) | No |  |  | `hotel`, `restaurante`, `transporte`, `agencia` u `otro` (validado en la aplicación). |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `direccion` | varchar(255) | Sí |  |  | Dirección. |
| `latitud` | numeric(10,7) | Sí |  |  | Latitud (WGS84). |
| `longitud` | numeric(10,7) | Sí |  |  | Longitud (WGS84). |
| `rango_precio` | varchar(50) | Sí |  |  | Rango de precios orientativo. |
| `imagen_portada` | varchar(500) | Sí |  |  | Ruta de la portada en el almacenamiento de archivos (bucket del catálogo). |
| `estado` | varchar(20) | No | `'activo'` |  | Estado: `activo` o `inactivo` (los inactivos no se muestran al turista). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `deleted_at` | timestamp | Sí |  |  | Fecha de borrado lógico; nulo si está vigente. |
| `organizacion_id` | bigint | No |  | FK | Empresa dueña del registro (referencia lógica a `organizaciones` del backend). |

| Restricción o índice | Definición |
| --- | --- |
| FK `destino_id, organizacion_id` | → `destinos(id, organizacion_id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_establecimientos_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Check `chk_establecimientos_latitud` | `CHECK (((latitud IS NULL) OR ((latitud >= (-90)) AND (latitud <= (90)))))` |
| Check `chk_establecimientos_longitud` | `CHECK (((longitud IS NULL) OR ((longitud >= (-180)) AND (longitud <= (180)))))` |
| Índice `idx_establecimientos_destino` | `(destino_id)` |
| Índice `idx_establecimientos_estado` | `(estado)` |
| Índice `idx_establecimientos_organizacion` | `(organizacion_id)` |
| Índice `idx_establecimientos_proveedor` | `(proveedor_id)` |

### 5.6 `establecimiento_categoria`

Relación muchos a muchos entre establecimientos y categorías de interés.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `establecimiento_id` | bigint | No |  | PK, FK | Establecimiento. |
| `categoria_id` | bigint | No |  | PK, FK | Categoría de interés. |

| Restricción o índice | Definición |
| --- | --- |
| FK `categoria_id` | → `categorias_interes(id)` al borrar: CASCADE · cardinalidad 1:N |
| FK `establecimiento_id` | → `establecimientos(id)` al borrar: CASCADE · cardinalidad 1:N |
| Índice `idx_establecimiento_categoria_categoria` | `(categoria_id)` |

### 5.7 `actividades`

Experiencias con costo y horario (tours, talleres, paseos) de un destino.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `destino_id` | bigint | No |  | FK | Destino al que pertenece. |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `costo` | numeric(10,2) | No | `0` |  | Costo por persona en soles. |
| `duracion_estimada_min` | integer | Sí |  |  | Duración estimada en minutos. |
| `latitud` | numeric(10,7) | Sí |  |  | Latitud (WGS84). |
| `longitud` | numeric(10,7) | Sí |  |  | Longitud (WGS84). |
| `estado` | varchar(20) | No | `'activo'` |  | Estado: `activo` o `inactivo` (los inactivos no se muestran al turista). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `deleted_at` | timestamp | Sí |  |  | Fecha de borrado lógico; nulo si está vigente. |
| `imagen_portada` | varchar(500) | Sí |  |  | Ruta de la portada en el almacenamiento de archivos (bucket del catálogo). |
| `horarios_configurados` | boolean | No | `false` |  | Indica si la actividad ya tiene horarios propios. |
| `organizacion_id` | bigint | No |  | FK | Empresa dueña del registro (referencia lógica a `organizaciones` del backend). |

| Restricción o índice | Definición |
| --- | --- |
| FK `destino_id, organizacion_id` | → `destinos(id, organizacion_id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_actividades_costo` | `CHECK ((costo >= (0)))` |
| Check `chk_actividades_duracion` | `CHECK (((duracion_estimada_min IS NULL) OR (duracion_estimada_min > 0)))` |
| Check `chk_actividades_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Check `chk_actividades_latitud` | `CHECK (((latitud IS NULL) OR ((latitud >= (-90)) AND (latitud <= (90)))))` |
| Check `chk_actividades_longitud` | `CHECK (((longitud IS NULL) OR ((longitud >= (-180)) AND (longitud <= (180)))))` |
| Índice `idx_actividades_destino` | `(destino_id)` |
| Índice `idx_actividades_organizacion` | `(organizacion_id)` |

### 5.8 `actividad_categoria`

Relación muchos a muchos entre actividades y categorías de interés.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `actividad_id` | bigint | No |  | PK, FK | Actividad. |
| `categoria_id` | bigint | No |  | PK, FK | Categoría de interés. |

| Restricción o índice | Definición |
| --- | --- |
| FK `actividad_id` | → `actividades(id)` al borrar: CASCADE · cardinalidad 1:N |
| FK `categoria_id` | → `categorias_interes(id)` al borrar: CASCADE · cardinalidad 1:N |
| Índice `actividad_categoria_categoria_id_index` | `(categoria_id)` |

### 5.9 `horarios`

Horario de atención por día de un atractivo, establecimiento o actividad (solo uno de ellos).

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `establecimiento_id` | bigint | Sí |  | FK | Establecimiento (excluyente con atractivo y actividad). |
| `atractivo_id` | bigint | Sí |  | FK | Atractivo (excluyente con establecimiento y actividad). |
| `dia` | varchar(15) | No |  |  | Día de la semana, de `lunes` a `domingo`. |
| `hora_inicio` | time | No |  |  | Hora de apertura. |
| `hora_fin` | time | No |  |  | Hora de cierre (posterior a la apertura). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `actividad_id` | bigint | Sí |  | FK | Actividad (excluyente; un horario por día). |

| Restricción o índice | Definición |
| --- | --- |
| FK `actividad_id` | → `actividades(id)` al borrar: CASCADE · cardinalidad 0..1:N |
| FK `atractivo_id` | → `atractivos(id)` al borrar: CASCADE · cardinalidad 0..1:N |
| FK `establecimiento_id` | → `establecimientos(id)` al borrar: CASCADE · cardinalidad 0..1:N |
| Check `chk_horarios_dia` | `CHECK ((dia IN ('lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo')))` |
| Check `chk_horarios_entidad` | `CHECK ((num_nonnulls(establecimiento_id, atractivo_id, actividad_id) = 1))` |
| Check `chk_horarios_horas` | `CHECK (hora_fin > hora_inicio)` |
| Índice `idx_horarios_actividad` | `(actividad_id)` |
| Índice `idx_horarios_atractivo` | `(atractivo_id)` |
| Índice `idx_horarios_dia` | `(dia)` |
| Índice `idx_horarios_establecimiento` | `(establecimiento_id)` |
| Índice único `uq_horarios_actividad_dia` | `(actividad_id, dia)` — parcial: `WHERE (actividad_id IS NOT NULL)` |

### 5.10 `imagenes`

Galería de imágenes de destinos, atractivos y establecimientos (referencias a archivos, no binarios).

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `entidad_tipo` | varchar(30) | No |  |  | `destino`, `atractivo` o `establecimiento`. |
| `entidad_id` | bigint | No |  |  | ID del registro al que pertenece (asociación polimórfica). |
| `url` | varchar(500) | No |  |  | Ruta o URL de la imagen. |
| `orden` | integer | No | `0` |  | Posición en la galería. |
| `alt_text` | varchar(255) | Sí |  |  | Texto alternativo (accesibilidad). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |

| Restricción o índice | Definición |
| --- | --- |
| Check `chk_imagenes_entidad_tipo` | `CHECK ((entidad_tipo IN ('destino', 'atractivo', 'establecimiento')))` |
| Check `chk_imagenes_orden` | `CHECK (orden >= 0)` |
| Índice `idx_imagenes_entidad` | `(entidad_tipo, entidad_id)` |

### 5.11 `rutas`

Recorridos sugeridos dentro de un destino.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `destino_id` | bigint | No |  | FK | Destino al que pertenece. |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `distancia_km` | numeric(10,2) | Sí |  |  | Distancia total en kilómetros. |
| `duracion_estimada_min` | integer | Sí |  |  | Duración estimada en minutos. |
| `estado` | varchar(20) | No | `'activo'` |  | Estado: `activo` o `inactivo` (los inactivos no se muestran al turista). |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `imagen_portada` | varchar(500) | Sí |  |  | Ruta de la portada en el almacenamiento de archivos (bucket del catálogo). |
| `organizacion_id` | bigint | No |  | FK | Empresa dueña del registro (referencia lógica a `organizaciones` del backend). |

| Restricción o índice | Definición |
| --- | --- |
| FK `destino_id, organizacion_id` | → `destinos(id, organizacion_id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_rutas_distancia` | `CHECK (((distancia_km IS NULL) OR (distancia_km >= (0))))` |
| Check `chk_rutas_duracion` | `CHECK (((duracion_estimada_min IS NULL) OR (duracion_estimada_min > 0)))` |
| Check `chk_rutas_estado` | `CHECK ((estado IN ('activo', 'inactivo')))` |
| Índice `idx_rutas_destino` | `(destino_id)` |
| Índice `idx_rutas_organizacion` | `(organizacion_id)` |

### 5.12 `ruta_paradas`

Atractivos que forman una ruta, en orden.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `ruta_id` | bigint | No |  | FK | Ruta. |
| `atractivo_id` | bigint | No |  | FK | Atractivo de la parada. |
| `orden` | integer | No |  |  | Posición de la parada (única dentro de la ruta). |

| Restricción o índice | Definición |
| --- | --- |
| FK `atractivo_id` | → `atractivos(id)` al borrar: CASCADE · cardinalidad 1:N |
| FK `ruta_id` | → `rutas(id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_ruta_paradas_orden` | `CHECK (orden > 0)` |
| Única `uq_ruta_paradas_orden` | `UNIQUE (ruta_id, orden)` |
| Índice `idx_ruta_paradas_atractivo` | `(atractivo_id)` |

### 5.13 `valoraciones`

Puntuación y comentario de un turista sobre un atractivo o establecimiento.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `usuario_id` | bigint | No |  |  | Turista (referencia lógica a `usuarios`). |
| `valorable_type` | varchar(255) | No |  |  | `atractivo` o `establecimiento` (mapa polimórfico). |
| `valorable_id` | bigint | No |  |  | ID del atractivo o establecimiento. |
| `puntuacion` | smallint | No |  |  | Puntuación de 1 a 5 (validada en la aplicación). |
| `comentario` | text | Sí |  |  | Comentario opcional. |
| `visita_verificada` | boolean | No | `false` |  | Marca de visita verificada; reservada para una mejora futura: la aplicación la guarda en `false`. |
| `created_at` | timestamp | Sí |  |  | Fecha de creación. |
| `updated_at` | timestamp | Sí |  |  | Fecha de la última modificación. |

| Restricción o índice | Definición |
| --- | --- |
| Única `uq_valoraciones_usuario_valorable` | `UNIQUE (usuario_id, valorable_type, valorable_id)` |
| Índice `valoraciones_valorable_type_valorable_id_index` | `(valorable_type, valorable_id)` |

### 5.14 `destino_cargas`

Cargas temporales de la portada de un destino (1 h) antes de publicarse.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | uuid | No |  | PK | Identificador. |
| `usuario_id` | bigint | No |  |  | Administrador de la empresa que subió la imagen. |
| `ruta` | varchar(500) | No |  |  | Ruta del archivo temporal en el almacenamiento. |
| `expira_at` | timestamp | No |  |  | Hora en que la carga caduca (1 h después de subirla). |
| `consumida_at` | timestamp | Sí |  |  | Hora en que la carga se publicó; nula si aún no se usa. |
| `created_at` | timestamp | No |  |  | Fecha de creación. |

| Restricción o índice | Definición |
| --- | --- |
| Índice `destino_cargas_expira_at_index` | `(expira_at)` |
| Índice `destino_cargas_usuario_id_index` | `(usuario_id)` |

### 5.15 `atractivo_cargas`

Cargas temporales de imágenes de atractivos (1 h) antes de publicarse.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | uuid | No |  | PK | Identificador. |
| `operador_id` | bigint | No |  |  | Operador que subió la imagen. |
| `tipo` | varchar(10) | No |  |  | `portada` o `galeria`. |
| `ruta` | varchar(500) | No |  |  | Ruta del archivo temporal en el almacenamiento. |
| `expira_at` | timestamp | No |  |  | Hora en que la carga caduca (1 h después de subirla). |
| `consumida_at` | timestamp | Sí |  |  | Hora en que la carga se publicó; nula si aún no se usa. |
| `created_at` | timestamp | No |  |  | Fecha de creación. |

| Restricción o índice | Definición |
| --- | --- |
| Índice `atractivo_cargas_expira_at_index` | `(expira_at)` |
| Índice `atractivo_cargas_operador_id_index` | `(operador_id)` |

### 5.16 `establecimiento_cargas`

Cargas temporales de imágenes de establecimientos (1 h) antes de publicarse.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | uuid | No |  | PK | Identificador. |
| `proveedor_id` | bigint | No |  |  | Proveedor que subió la imagen. |
| `tipo` | varchar(10) | No |  |  | `portada` o `galeria`. |
| `ruta` | varchar(500) | No |  |  | Ruta del archivo temporal en el almacenamiento. |
| `expira_at` | timestamp | No |  |  | Hora en que la carga caduca (1 h después de subirla). |
| `consumida_at` | timestamp | Sí |  |  | Hora en que la carga se publicó; nula si aún no se usa. |
| `created_at` | timestamp | No |  |  | Fecha de creación. |

| Restricción o índice | Definición |
| --- | --- |
| Índice `establecimiento_cargas_expira_at_index` | `(expira_at)` |
| Índice `establecimiento_cargas_proveedor_id_index` | `(proveedor_id)` |

### 5.17 `ruta_cargas`

Cargas temporales de la portada de una ruta (1 h) antes de publicarse.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | uuid | No |  | PK | Identificador. |
| `operador_id` | bigint | No |  |  | Operador que subió la imagen. |
| `tipo` | varchar(10) | No |  |  | `portada`. |
| `ruta` | varchar(500) | No |  |  | Ruta del archivo temporal en el almacenamiento. |
| `expira_at` | timestamp | No |  |  | Hora en que la carga caduca (1 h después de subirla). |
| `consumida_at` | timestamp | Sí |  |  | Hora en que la carga se publicó; nula si aún no se usa. |
| `created_at` | timestamp | No |  |  | Fecha de creación. |

| Restricción o índice | Definición |
| --- | --- |
| Índice `ruta_cargas_expira_at_index` | `(expira_at)` |
| Índice `ruta_cargas_operador_id_index` | `(operador_id)` |

## 6. Base `tourism_itinerary` (itinerary-service)

Preferencias, itinerarios y envíos a la agencia. Diagrama: [modelo-datos-itinerarios.png](../diagramas/modelo-datos-itinerarios.png).

### 6.1 `preferencias_turista`

Preferencias de viaje de cada turista (una por turista).

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `turista_id` | bigint | No |  | UK | Turista (referencia lógica a `usuarios`; una preferencia por turista). |
| `presupuesto_max` | numeric(10,2) | Sí |  |  | Presupuesto máximo del viaje en soles. |
| `dias_disponibles` | integer | Sí |  |  | Días disponibles para viajar. |
| `hora_inicio_preferida` | time | Sí |  |  | Hora preferida para empezar el día. |
| `hora_fin_preferida` | time | Sí |  |  | Hora preferida para terminar el día. |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |

| Restricción o índice | Definición |
| --- | --- |
| Check `chk_preferencias_dias` | `CHECK (((dias_disponibles IS NULL) OR (dias_disponibles > 0)))` |
| Check `chk_preferencias_horas` | `CHECK (((hora_inicio_preferida IS NULL) OR (hora_fin_preferida IS NULL) OR (hora_fin_preferida > hora_inicio_preferida)))` |
| Check `chk_preferencias_presupuesto` | `CHECK (((presupuesto_max IS NULL) OR (presupuesto_max >= (0))))` |
| Única `preferencias_turista_turista_id_key` | `UNIQUE turista_id` |

### 6.2 `preferencia_categoria`

Categorías de interés elegidas en las preferencias del turista.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `preferencia_id` | bigint | No |  | PK, FK | Preferencia del turista. |
| `categoria_id` | bigint | No |  | PK | Categoría de interés (referencia lógica a catalogo-service). |

| Restricción o índice | Definición |
| --- | --- |
| FK `preferencia_id` | → `preferencias_turista(id)` al borrar: CASCADE · cardinalidad 1:N |
| Índice `idx_preferencia_categoria_categoria` | `(categoria_id)` |

### 6.3 `itinerarios`

Itinerarios guardados por los turistas y su envío a la agencia.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `turista_id` | bigint | No |  |  | Turista dueño (referencia lógica a `usuarios`). |
| `destino_id` | bigint | No |  |  | Destino (referencia lógica a `destinos` del catálogo). |
| `preferencia_id` | bigint | Sí |  | FK | Preferencias usadas al crearlo. |
| `nombre` | varchar(150) | No |  |  | Nombre. |
| `descripcion` | text | Sí |  |  | Descripción. |
| `presupuesto_total` | numeric(10,2) | Sí |  |  | Costo total estimado en soles. |
| `dias` | integer | No |  |  | Número de días. |
| `estado` | varchar(20) | No | `'generado'` |  | `generado`, `guardado`, `activo`, `confirmado` (enviado a la agencia), `finalizado` o `cancelado`. |
| `created_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de creación. |
| `updated_at` | timestamp | No | `CURRENT_TIMESTAMP` |  | Fecha de la última modificación. |
| `propuesta_id` | uuid | Sí |  |  | Propuesta de IA de la que proviene (documento de `solicitudes_ia` en Firestore); única por turista. |
| `organizacion_id` | bigint | No |  |  | Empresa del portal donde se planificó; recibe el envío. |
| `enviado_at` | timestamp | Sí |  |  | Fecha del envío a la agencia. |
| `fecha_inicio` | date | Sí |  |  | Fecha de inicio del viaje (obligatoria al enviarlo). |
| `fecha_fin` | date | Sí |  |  | Fecha de fin del viaje. |
| `contacto_telefono` | varchar(20) | Sí |  |  | Teléfono opcional del turista para la agencia. |
| `atendido_at` | timestamp | Sí |  |  | Fecha en que la agencia lo marcó como atendido. |
| `atendido_por` | bigint | Sí |  |  | Usuario de la empresa que lo atendió (referencia lógica a `usuarios`). |
| `motivo_cancelacion` | varchar(500) | Sí |  |  | Motivo de la cancelación por la agencia (solo si está `cancelado`). |

| Restricción o índice | Definición |
| --- | --- |
| FK `preferencia_id` | → `preferencias_turista(id)` al borrar: SET NULL · cardinalidad 0..1:N |
| Check `chk_itinerarios_cancelacion` | `CHECK (((motivo_cancelacion IS NULL) OR (estado = 'cancelado')))` |
| Check `chk_itinerarios_dias` | `CHECK (dias > 0)` |
| Check `chk_itinerarios_envio` | `CHECK ((((estado <> 'confirmado') OR ((enviado_at IS NOT NULL) AND (fecha_inicio IS NOT NULL) AND (fecha_fin IS NOT NULL))) AND ((enviado_at IS NOT NULL) OR ((fecha_inicio IS NULL) AND (fecha_fin IS NULL) AND (contacto_telefono IS NULL) AND (atendido_at IS NULL) AND (atendido_por IS NULL) AND (motivo_cancelacion IS NULL))) AND ((fecha_fin IS NULL) OR (fecha_fin >= fecha_inicio)) AND ((atendido_at IS NULL) = (atendido_por IS NULL))))` |
| Check `chk_itinerarios_estado` | `CHECK ((estado IN ('generado', 'guardado', 'activo', 'confirmado', 'finalizado', 'cancelado')))` |
| Check `chk_itinerarios_organizacion` | `CHECK (organizacion_id > 0)` |
| Check `chk_itinerarios_presupuesto` | `CHECK (((presupuesto_total IS NULL) OR (presupuesto_total >= (0))))` |
| Única `itinerarios_turista_id_propuesta_id_unique` | `UNIQUE (turista_id, propuesta_id)` |
| Índice `idx_itinerarios_calendario` | `(organizacion_id, fecha_inicio, fecha_fin)` — parcial: `WHERE (enviado_at IS NOT NULL)` |
| Índice `idx_itinerarios_destino` | `(destino_id)` |
| Índice `idx_itinerarios_organizacion_preferencia` | `(organizacion_id, preferencia_id)` |
| Índice `idx_itinerarios_preferencia` | `(preferencia_id)` |
| Índice `idx_itinerarios_turista` | `(turista_id)` |

### 6.4 `itinerario_dias`

Días de un itinerario.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `itinerario_id` | bigint | No |  | FK | Itinerario. |
| `numero_dia` | integer | No |  |  | Número de día (1, 2, ...), único en el itinerario. |
| `fecha` | date | Sí |  |  | Fecha del día, si el viaje tiene fechas. |

| Restricción o índice | Definición |
| --- | --- |
| FK `itinerario_id` | → `itinerarios(id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_itinerario_dias_numero` | `CHECK (numero_dia > 0)` |
| Única `uq_itinerario_dias_numero` | `UNIQUE (itinerario_id, numero_dia)` |
| Índice `idx_itinerario_dias_itinerario` | `(itinerario_id)` |

### 6.5 `itinerario_items`

Visitas programadas en un día del itinerario.

| Columna | Tipo | Nulo | Por defecto | Clave | Descripción |
| --- | --- | --- | --- | --- | --- |
| `id` | bigint | No | autoincremental | PK | Identificador. |
| `itinerario_dia_id` | bigint | No |  | FK | Día del itinerario. |
| `entidad_tipo` | varchar(30) | No |  |  | `atractivo`, `establecimiento` o `actividad`. |
| `entidad_id` | bigint | No |  |  | ID del recurso en el catálogo (referencia lógica polimórfica). |
| `hora_inicio` | time | No |  |  | Hora de inicio de la visita. |
| `hora_fin` | time | No |  |  | Hora de fin (posterior al inicio). |
| `orden` | integer | No |  |  | Posición de la visita en el día. |
| `costo_estimado` | numeric(10,2) | No | `0` |  | Costo estimado en soles. |

| Restricción o índice | Definición |
| --- | --- |
| FK `itinerario_dia_id` | → `itinerario_dias(id)` al borrar: CASCADE · cardinalidad 1:N |
| Check `chk_itinerario_items_costo` | `CHECK ((costo_estimado >= (0)))` |
| Check `chk_itinerario_items_entidad_tipo` | `CHECK ((entidad_tipo IN ('atractivo', 'establecimiento', 'actividad')))` |
| Check `chk_itinerario_items_horas` | `CHECK (hora_fin > hora_inicio)` |
| Check `chk_itinerario_items_orden` | `CHECK (orden > 0)` |
| Índice `idx_itinerario_items_dia` | `(itinerario_dia_id)` |
| Índice `idx_itinerario_items_entidad` | `(entidad_tipo, entidad_id)` |

## 7. Firestore (ai-service)

Base Firestore en modo nativo (`us-central1`). ai-service accede con su propia identidad (cuenta de servicio en
GCP o federación de identidades desde AWS), sin archivos de clave.

| Colección / documento | Campo | Tipo | Descripción |
| --- | --- | --- | --- |
| `solicitudes_ia/{id}` | usuario_id | entero | Turista que pidió la generación; solo él puede leerla |
|  | organizacion_id | entero o nulo | Empresa del portal donde se generó |
|  | tipo | texto | `generacion_itinerario` |
|  | entrada | mapa | Datos del formulario e indicaciones en texto libre |
|  | estado | texto | `pendiente` → `procesando` → `completada` o `fallida` |
|  | motor | texto | `determinista`: el optimizador compone siempre la propuesta; el uso del LLM queda en `historial` |
|  | resultado | mapa o nulo | Propuesta: días, visitas, costos, advertencias y explicación |
|  | historial | mapa | Etapas de la generación (`interpretacion`, `catalogo`, `optimizacion`, `validacion`, `explicacion`) con su resultado y el proveedor de LLM usado |
|  | error | texto | Mensaje si la generación falló |
|  | created_at / updated_at | texto ISO 8601 | Fechas en UTC |
| `afirmaciones_usadas/{clave}` | expira_en | marca de tiempo | JWT ya usado (el ID es la clave); política TTL de Firestore lo borra al vencer |
| `configuracion_ia/proveedores_llm` | (documento único) | mapa | Proveedor principal, respaldo y modelo de LLM elegidos por el administrador de plataforma |

Trazabilidad: el itinerario aceptado guarda `propuesta_id` = ID de `solicitudes_ia`, de modo que cada itinerario
creado con IA puede rastrearse hasta su entrada, su propuesta original y las etapas de su generación.

## 8. Tablas técnicas

Tablas propias de Laravel o de la seguridad entre servicios; no forman parte del dominio y no se dibujan en los diagramas.

| Tabla | Bases | Uso |
| --- | --- | --- |
| `migrations` | `tourism_backend`, `tourism_catalogo`, `tourism_itinerary` | Control de migraciones de Laravel (tabla técnica). |
| `cache` | `tourism_backend`, `tourism_catalogo`, `tourism_itinerary` | Caché de Laravel en la base (tabla técnica). |
| `cache_locks` | `tourism_backend`, `tourism_catalogo`, `tourism_itinerary` | Bloqueos atómicos de Laravel (tabla técnica). |
| `sessions` | `tourism_backend` | Sesiones web del backend (tabla técnica). |
| `password_reset_tokens` | `tourism_backend` | Tokens de restablecimiento de contraseña (tabla técnica). |
| `identidad_afirmaciones_cache` | `tourism_catalogo`, `tourism_itinerary` | Afirmaciones de identidad (JWT entre servicios) ya usadas, para impedir su reutilización (tabla técnica). |

## 9. Reconstruir la base

La estructura se crea solo con migraciones de Laravel; los datos de demostración (sintéticos) con los seeders.

```bash
# Local con Docker (ver README raíz): las tareas *-migraciones aplican las migraciones al levantar
docker compose up -d --build
# Datos de demostración, en este orden
docker compose exec backend php artisan db:seed --force
docker compose exec catalogo php artisan db:seed --force
docker compose exec itinerary php artisan db:seed --force
```

En la nube, las mismas migraciones las ejecutan los Cloud Run Jobs `*-tareas` (ver el
[manual de despliegue](../migracion/manual-de-despliegue.md), F4.3 y F8.1).
