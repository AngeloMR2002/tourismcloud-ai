# Plan de migración a la nube (Google Cloud y AWS)

**Sistema:** TourismCloud AI · **Versión del plan:** 1.1 (12/12/2026; 1.0 del 7/12/2026) · **Estado:** borrador para revisión del equipo

Este documento planifica el paso de TourismCloud AI desde el entorno local (docker compose y Kubernetes de
Docker Desktop) a Google Cloud Platform (GCP), con ai-service en Amazon Web Services (AWS). Se redacta antes de crear recursos en la nube; durante la
ejecución se registrarán las diferencias entre lo planificado y lo ocurrido (sección 10).

**Decisiones tomadas**

| Decisión | Elección | Justificación resumida |
| --- | --- | --- |
| Plataforma principal | **Cloud Run** (servicios y tareas) | Contenedores HTTP sin estado, tráfico bajo e irregular, equipo pequeño; se paga por uso (sección 3) |
| Práctica de Kubernetes | **GKE**, temporal | Se despliegan los manifiestos de `k8s/` para evidenciar la práctica y luego se elimina |
| Región | **us-central1** | Precios del nivel más bajo y disponibilidad de todos los servicios necesarios |
| Segunda nube | **ai-service en AWS** (ECS Express Mode, `us-east-1`) | Componente más volátil y sin base SQL; misma imagen. Ver [AD-01](../arquitectura/multinube-y-multiempresa.md) |
| Multiempresa | Tablas compartidas con `organizacion_id`; RLS como segunda capa | Ver [AD-02](../arquitectura/multinube-y-multiempresa.md) (revisada el 14/12/2026); en la nube se separan desde ya los roles de base de datos |
| Alcance | Sistema actual | Las suscripciones se contemplan como componente previsto (sección 11) |

---

## 1. Inventario

### 1.1 Componentes de aplicación

| Componente | Tecnología | Imagen (tamaño local) | Función | Estado que guarda |
| --- | --- | --- | --- | --- |
| gateway | Nginx 1.27 (alpine) | `tourismcloud/gateway` (74 MB) | Único punto de entrada; límites por IP; `X-Request-ID` | Ninguno |
| backend | Laravel 13, PHP 8.4, Apache | `tourismcloud/backend` (807 MB) | BFF e identidad: páginas Blade, sesión, usuarios, organizaciones, favoritos | `tourism_backend` (5 migraciones) |
| catalogo-service | Laravel 13, PHP 8.4, Apache | `tourismcloud/catalogo-service` (780 MB) | Destinos, atractivos, establecimientos, actividades, rutas, valoraciones, imágenes | `tourism_catalogo` (20 migraciones) + archivos |
| itinerary-service | Laravel 13, PHP 8.4, Apache | `tourismcloud/itinerary-service` (780 MB) | Preferencias e itinerarios; valida visitas contra el catálogo | `tourism_itinerary` (8 migraciones) |
| ai-service | Laravel 13, PHP 8.4, Apache | `tourismcloud/ai-service` (781 MB) | Generación de itinerarios y recomendaciones | Firestore (solicitudes, historial, JWT usados) |

### 1.2 Datos y almacenamiento

| Almacén | Local | Contenido | Volumen actual |
| --- | --- | --- | --- |
| PostgreSQL 16 | Un servidor, una base y un usuario por servicio; `max_connections=100` y cupo de conexiones por usuario (backend 35, catalogo 30, itinerary 20) | Datos de negocio, sesiones, caché, bloqueos | Datos de demostración (seeders) |
| Firestore | Emulador | Solicitudes de IA y su historial | Desechable |
| Archivos del catálogo | Volumen `catalogo-archivos` (`storage/app`) | Imágenes públicas y cargas temporales | Imágenes de demostración |

### 1.3 Tareas

| Tarea | Local | Frecuencia |
| --- | --- | --- |
| Límites de conexiones (`postgres-limites`) | Contenedor o Job de una ejecución | Una vez por despliegue |
| Migraciones (backend, catalogo, itinerary) | Contenedor o Job de una ejecución | Una vez por despliegue, antes de los servicios |
| Mantenimiento (`mantenimiento:ejecutar`) | Programador o CronJob | Cada hora |

### 1.4 Configuración y secretos

- 11 secretos obligatorios: contraseña del superusuario y de cada base (4), `APP_KEY` por servicio (4) y
  secreto de firma por microservicio (3).
- Secretos opcionales: claves de Gemini y OpenAI, cliente OAuth de Google y clave de Google Maps.
- Configuración no secreta: proveedor LLM principal y de respaldo, modelos autorizados, URLs entre servicios.

### 1.5 Dependencias externas

| Dependencia | Usada por | Para qué |
| --- | --- | --- |
| Gemini (principal) y OpenAI (respaldo) | ai-service | Interpretar las indicaciones libres y redactar la explicación; si fallan, se usa el respaldo determinista |
| Google OAuth y Maps | backend | Inicio de sesión con Google y mapas |

### 1.6 Comunicación entre componentes

```
navegador → gateway → backend → { catalogo, itinerary, ai }     (REST + JWT firmado por servicio)
navegador → gateway → catalogo  (GET públicos e imágenes)
itinerary → catalogo  (REST + JWT)        ai → catalogo  (REST público)        ai → Firestore, LLM
```

Diagrama completo: [docs/diagramas/arquitectura.png](../diagramas/arquitectura.png).

---

## 2. Compatibilidad

Análisis hecho sobre el código. **Sin cambios**: funciona igual en Cloud Run. **Configuración**: se resuelve
con variables o ajustes de la plataforma. **Código**: requiere un cambio pequeño en la aplicación.

| # | Aspecto | Situación actual | En Cloud Run | Tipo |
| --- | --- | --- | --- | --- |
| C1 | Contenedores sin estado | Caché, sesión y bloqueos en la base de cada servicio (fase 4.0) | Requisito de Cloud Run cumplido | Sin cambios |
| C2 | Puerto | Apache escucha en 8080; el gateway usa `PORT` | Cloud Run inyecta `PORT=8080` | Sin cambios |
| C3 | Logs | JSON en stderr con `GoogleCloudLoggingFormatter` | Cloud Logging los interpreta (severidad, servicio, `request_id`) | Sin cambios |
| C4 | Migraciones y mantenimiento | Comandos de una ejecución | Cloud Run Jobs; el mantenimiento, disparado por Cloud Scheduler | Configuración |
| C5 | Gateway | Destinos por variables `GATEWAY_*`; modo `GATEWAY_HOST_ENVIADO=destino` | Apunta a las URL `*.run.app` con HTTPS | Configuración |
| C6 | Conexión a PostgreSQL | TCP a `postgres:5432` | Cloud SQL por socket: `DB_HOST=/cloudsql/<proyecto>:us-central1:<instancia>` (libpq acepta un directorio como host) | Configuración |
| C7 | **Presupuesto de conexiones** | 1 instancia por servicio con hasta 30 procesos Apache | En Cloud Run, conexiones posibles = instancias máximas × procesos por instancia; debe quedar bajo el cupo del usuario (ver 2.1) | Configuración |
| C8 | Archivos del catálogo | Disco local `storage/app` (`Storage::disk('public')` y `local`) | Montaje de Cloud Storage en la misma ruta (Cloud Storage FUSE). Sin bloqueo de archivos: válido porque cada carga escribe un archivo nuevo | Configuración |
| C9 | **Credenciales de Firestore** | `SolicitudIARepository` exige un archivo de clave de cuenta de servicio | En Cloud Run conviene usar las credenciales de la propia cuenta de servicio del servicio (sin archivos de clave). Requiere aceptar *Application Default Credentials* cuando no hay archivo | **Código** (pequeño) |
| C10 | **Límites de ai-service** | `CACHE_STORE=file`: límite de generaciones por usuario y cortacircuitos LLM en disco local | Cada instancia tendría su propio contador. Se fija `max-instances=1` en ai hasta mover esos contadores a un almacén compartido (también lo exigirán las suscripciones, sección 11) | Configuración ahora; código después |
| C11 | Límites por IP del gateway | Zonas en memoria de Nginx | Por instancia: con N instancias, el límite efectivo es N veces mayor. Se limita el gateway a 2 instancias y se documenta | Configuración |
| C12 | IP real del cliente | `GATEWAY_PROXIES_CONFIABLES` vacío (nadie delante) | Delante está el *front end* de Google; hay que confiar en su `X-Forwarded-For` para que los límites por IP usen la IP del cliente. Rango a verificar al desplegar | Configuración (verificar) |
| C13 | Comunicación interna | Red interna de Docker o Kubernetes | Microservicios con *ingress* interno; quien los llama sale por la VPC (Direct VPC egress, todo el tráfico) con *Private Google Access* (sección 4.4) | Configuración |
| C14 | Salida a internet | Directa | Con todo el tráfico por la VPC, OpenAI (externo a Google) necesita Cloud NAT. Gemini, Firestore y OAuth van por *Private Google Access* | Configuración |
| C15 | HTTPS y cookies | HTTP en local | Cloud Run entrega HTTPS con certificado gestionado; activar `SESSION_SECURE_COOKIE` y `APP_URL` con `https` | Configuración |
| C16 | Google OAuth | URI de redirección `localhost` | Registrar la nueva URL en la consola de Google; restringir la clave de Maps al nuevo dominio | Configuración |
| C17 | Arranque en frío | Contenedores siempre encendidos | Con mínimo 0 instancias, la primera petición tarda (medido en local: 2,2 s en ai). `min-instances=1` solo en demostraciones y en la medición | Configuración |
| C18 | Firestore real | Emulador; ya existe `docker-compose.firestore-real.yml` para probar contra Firestore real | Base de datos Firestore en modo nativo, región `us-central1` | Configuración |
| C19 | Roles de base de datos | Cada servicio usa el usuario dueño de su base | Rol dueño solo para migraciones y rol de aplicación para el servicio (privilegios sobre las tablas, sin poder alterarlas). Preparación para RLS (AD-02) | Configuración |

**Puntos adicionales por ai-service en AWS** (AD-01):

| # | Aspecto | Situación actual | En AWS (ECS Express Mode) | Tipo |
| --- | --- | --- | --- | --- |
| C20 | Imagen | La misma de Cloud Run | Se publica también en Amazon ECR; ECS la ejecuta sin cambios (puerto 8080, `/up` como salud) | Sin cambios |
| C21 | backend → ai | Red interna | Internet con HTTPS a la URL de ECS; JWT `ai-v1` como hasta ahora. La salida de GCP usa una IP fija de Cloud NAT y el grupo de seguridad del balanceador de AWS solo acepta esa IP | Configuración |
| C22 | ai → catálogo | Red interna, rutas públicas sin firma | A través del gateway público. Su límite de 5 peticiones/s por IP frenaría a ai (todas sus peticiones salen de AWS): ai envía una cabecera con un secreto compartido y el gateway no le aplica ese límite | **Código** (pequeño: ai y plantilla del gateway) |
| C23 | ai → Firestore | Archivo de clave (C9) | Federación de identidades AWS → GCP: el rol de la tarea obtiene credenciales temporales de Google, sin claves. `google/auth` 1.55 lo admite | Configuración (con C9) |
| C24 | Secretos de ai | Variables de entorno | AWS Systems Manager Parameter Store (`SecureString`, nivel estándar sin costo) inyectado por ECS | Configuración |
| C25 | Logs | Cloud Logging | CloudWatch Logs; el formato JSON y el `X-Request-ID` permiten correlacionar con GCP | Sin cambios |

### 2.1 Presupuesto de conexiones a Cloud SQL

Regla: `instancias máximas × APACHE_MAX_WORKERS + tareas ≤ cupo del usuario`, y la suma de cupos por debajo
de `max_connections` de la instancia. Cloud Run fija además la concurrencia de cada instancia igual a sus
procesos Apache, para no encolar peticiones dentro del contenedor.

| Servicio | Cupo (`limites-por-servicio.sql`) | Hoy (procesos) | Cloud Run: procesos = concurrencia × instancias máx. | Conexiones máx. |
| --- | --- | --- | --- | --- |
| backend | 35 | 30 | 15 × 2 | 30 + 2 de tareas |
| catalogo | 30 | 25 | 12 × 2 | 24 + 2 de tareas |
| itinerary | 20 | 15 | 8 × 2 | 16 + 2 de tareas |
| ai (en AWS) | — (sin SQL) | 20 | 20 × 1 tarea (C10) | — |
| gateway | — | — | concurrencia 80 × 2 (C11) | — |

Instancia de Cloud SQL: `max_connections=100` fijado explícitamente como *flag* (el valor por defecto depende
de la memoria y en las instancias pequeñas es menor). Se comprobará con `SHOW max_connections;`.

> **Hallazgo del análisis.** La misma regla no se cumplía en `k8s/`: 2 réplicas × 30 procesos en backend
> (60 > 35), 2 × 25 en catalogo (50 > 30) y 2 × 15 en itinerary (30 > 20). Bajo carga alta, PostgreSQL
> rechazaba conexiones por cupo. **Corregido y verificado** (8/12/2026): con `APACHE_MAX_WORKERS` por réplica
> de 15, 12 y 8, una avalancha sobre el catálogo pasó de 4,3 % de errores a 0 % (ver `k8s/README.md`).

---

## 3. Estrategia

### 3.1 Tipo de migración

Según la clasificación de las «6 R» (*rehost, replatform, refactor, repurchase, retire, retain*), la
migración es un **replatform**: las mismas imágenes de contenedor, sin reescribir la aplicación, cambiando
los componentes que hoy se operan a mano por servicios gestionados.

| Local | GCP | Por qué |
| --- | --- | --- |
| Imágenes locales | **Artifact Registry** | Registro privado en la misma región; Cloud Run y GKE descargan de él |
| Contenedores | **Cloud Run** (servicios) | Escalado automático hasta cero, HTTPS gestionado, revisiones con reversión inmediata |
| Migraciones y mantenimiento | **Cloud Run Jobs** + **Cloud Scheduler** | Ejecuciones únicas o programadas, sin proceso permanente |
| PostgreSQL | **Cloud SQL para PostgreSQL 16** | Respaldos automáticos, recuperación a un punto en el tiempo, parches gestionados |
| Emulador de Firestore | **Firestore** (modo nativo) | El código ya usa su API REST |
| Volumen de archivos | **Cloud Storage** | Almacenamiento duradero compartido por todas las instancias |
| `.env` | **Secret Manager** | Secretos cifrados, versionados y con acceso por cuenta de servicio |
| Logs y salud | **Cloud Logging** y **Cloud Monitoring** | Logs ya en formato compatible; comprobación de disponibilidad y alerta |
| Contenedor de ai-service | **ECS Express Mode** en AWS (Fargate, balanceador con HTTPS, ECR, Parameter Store, CloudWatch) | Segunda nube (AD-01) |

### 3.2 Por qué Cloud Run y no GKE como plataforma principal

| Criterio | TourismCloud AI | Favorece |
| --- | --- | --- |
| Tipo de carga | Contenedores HTTP sin estado (4 en GCP, ai en AWS) | Cloud Run |
| Estado | En Cloud SQL y Firestore en ambos casos; no se operará PostgreSQL dentro de Kubernetes | Neutral |
| Tráfico | Bajo e irregular (pruebas, demostraciones, sustentación) | Cloud Run (escala a cero) |
| Equipo y tiempo | Equipo pequeño, sin especialista en operación de clústeres | Cloud Run |
| Costo base | Cloud Run no cobra cómputo sin tráfico; un clúster genera costo por estar activo | Cloud Run |
| Portabilidad | Manifiestos de Kubernetes ya existen y se conservan | Permite pasar a GKE si el tráfico crece |

GKE se usará solo para la práctica de Kubernetes (fase F10), con los manifiestos de `k8s/` y un entorno
`k8s/gke` nuevo, y se eliminará tras tomar las evidencias.

### 3.3 Migración de datos

Los datos actuales son de demostración y se van a reemplazar por los definitivos. Por eso no se trasladan
copias de las bases locales: en la nube se crean las bases vacías, se ejecutan las migraciones y se cargan
los seeders definitivos con un Cloud Run Job, en el orden obligatorio **backend → catálogo → itinerarios**
(el catálogo referencia usuarios del backend e itinerarios referencia elementos del catálogo por nombre).
Las imágenes del catálogo se copian al bucket con `gcloud storage rsync`.

Procedimiento previsto si en el futuro hubiera datos reales que conservar: `pg_dump` por base, importación con
`gcloud sql import`, comprobación de conteos por tabla y copia de los archivos con `gcloud storage rsync`.

---

## 4. Arquitectura objetivo

Diagrama: [docs/diagramas/arquitectura-objetivo.png](../diagramas/arquitectura-objetivo.png).

### 4.1 Recursos en GCP

| Recurso | Configuración prevista |
| --- | --- |
| Proyecto | Uno, con presupuesto y alertas de facturación |
| Artifact Registry | Repositorio Docker `tourismcloud` en `us-central1`; imágenes etiquetadas con el commit |
| Cloud Run: `gateway` | *Ingress* público; 0–2 instancias; HTTPS en `*.run.app` |
| Cloud Run: `backend` | *Ingress* interno; 0–2 instancias, concurrencia 15; Cloud SQL conectado |
| Cloud Run: `catalogo` | *Ingress* interno; 0–2 instancias, concurrencia 12; Cloud SQL y bucket montado |
| Cloud Run: `itinerary` | *Ingress* interno; 0–2 instancias, concurrencia 8; Cloud SQL |
| Cloud Run Jobs | `postgres-preparar` (bases, usuarios y cupos), `<servicio>-migraciones`, `<servicio>-mantenimiento`, `sembrar` |
| Cloud Scheduler | 3 programaciones horarias, una por Job de mantenimiento |
| Cloud SQL | PostgreSQL 16, edición Enterprise, `db-g1-small` (demostración), 10 GB SSD, respaldo diario y recuperación a un punto en el tiempo, solo IP privada; por servicio, un rol dueño (migraciones) y un rol de aplicación (C19) |
| Firestore | Base `(default)`, modo nativo, `us-central1` |
| Cloud Storage | Bucket del catálogo, acceso uniforme, sin acceso público directo (las imágenes se sirven a través del catálogo) |
| Secret Manager | Un secreto por clave; cada servicio solo puede leer los suyos |
| Red | VPC con subred en `us-central1`, *Private Google Access*, Cloud NAT con IP estática reservada (OpenAI y llamadas a AWS) |
| Federación de identidades | *Workload identity pool* con proveedor AWS; el rol de la tarea de ai puede actuar como su cuenta de servicio, con acceso solo a Firestore |
| Observabilidad | Comprobación de disponibilidad a `/gateway/salud`, alerta por correo, panel de latencia y errores |

### 4.2 Recursos en AWS (`us-east-1`)

| Recurso | Configuración prevista |
| --- | --- |
| Cuenta | Con presupuesto y alertas (AWS Budgets) |
| Amazon ECR | Repositorio `tourismcloud/ai-service`, misma etiqueta de commit que en GCP |
| ECS Express Mode: `ai` | 1 tarea de 0,5 vCPU y 1 GB (mínimo y máximo 1 por C10); salud en `/up`; URL HTTPS propia |
| Grupo de seguridad del balanceador | Solo admite la IP estática de Cloud NAT (C21) |
| IAM | Rol de ejecución (descargar imagen, leer parámetros) y rol de la tarea (federación con GCP), con privilegio mínimo |
| Parameter Store | `APP_KEY`, secreto de firma `ai-v1`, claves de Gemini y OpenAI, secreto de la cabecera del gateway (C22) |
| CloudWatch | Logs del contenedor y alarma de salud del balanceador |

### 4.3 Flujo de una petición

Navegador → HTTPS → `gateway` (público) → por la VPC → `backend` (interno) → por la VPC → `catalogo` o
`itinerary` (internos). Para la IA: `backend` → Cloud NAT → internet (HTTPS) → `ai` en AWS, que consulta el
catálogo por el gateway público y guarda su estado en Firestore. Los microservicios de GCP no tienen URL
accesible desde internet; ai sí la tiene, protegida por el filtro de IP y el JWT.

### 4.4 Comunicación interna en GCP

Opción elegida: **red privada sin cambios de código**. Los servicios llamados tienen *ingress* interno; los
que llaman (gateway, backend, itinerary) salen por la VPC con Direct VPC egress en modo «todo el tráfico»
y la subred tiene *Private Google Access*. Así Cloud Run trata esas llamadas como internas. Los JWT firmados
por servicio se mantienen como segunda capa.

Refuerzo posible más adelante: autenticación IAM entre servicios (rol *Cloud Run Invoker* y token de
identidad en la cabecera `X-Serverless-Authorization`, porque `Authorization` ya lleva el JWT propio).
Requiere cambios de código en los clientes HTTP, por eso no entra en esta versión.

---

## 5. Secuencia

Cada fase tiene una condición de salida; no se pasa a la siguiente sin cumplirla.

| Fase | Pasos | Condición de salida |
| --- | --- | --- |
| **F0. Preparación** | Proyecto, facturación, **presupuesto con alertas al 50, 90 y 100 %**, APIs necesarias | Alerta de presupuesto creada |
| **F1. Identidad, red y secretos** | Cuentas de servicio por componente, VPC, subred, *Private Google Access*, Cloud NAT con IP estática, secretos en Secret Manager | Cada cuenta tiene solo sus roles |
| **F2. Datos** | Cloud SQL con *flags*, Firestore, bucket; Job `postgres-preparar` (bases, roles dueño y de aplicación, cupos) | Bases y roles creados; `SHOW max_connections` = 100 |
| **F3. Imágenes** | Aplicar los cambios C9 y C22; construir y subir las imágenes a Artifact Registry y la de ai también a ECR | Imágenes publicadas con la etiqueta del commit |
| **F4. Migraciones** | Jobs de migración por servicio, con el rol dueño | Los 3 Jobs terminan sin error |
| **F5. Servicios internos** | Desplegar `catalogo` → `itinerary` | Revisiones listas; `/up` responde desde un Job de prueba en la VPC |
| **F6. Entrada** | Desplegar `backend` y `gateway`; registrar la URL en Google OAuth | Página de inicio en HTTPS; inicio de sesión correcto |
| **F7. ai en AWS** | Presupuesto en AWS; federación de identidades; parámetros; servicio ECS Express; filtro de IP; apuntar `AI_SERVICE_URL` del backend a AWS | `/up` responde solo desde la IP de Cloud NAT; ai escribe en Firestore |
| **F8. Datos y aceptación** | Job `sembrar`; copiar imágenes; pruebas de aceptación (sección 7) | Todas las pruebas obligatorias superadas |
| **F9. Operación** | Cloud Scheduler, comprobación de disponibilidad, alerta, panel; alarma de CloudWatch; prueba de restauración | Alerta recibida en una caída simulada; restauración verificada |
| **F10. Práctica GKE** | Clúster Autopilot, `k8s/gke`, evidencias, **eliminación del clúster** | Evidencias guardadas; clúster eliminado |

**Puesta en servicio.** No hay usuarios reales que trasladar: la versión en la nube pasa a ser la oficial al
superar F8. El entorno local se mantiene intacto como respaldo hasta el cierre del proyecto.

---

## 6. Seguridad

| Ámbito | Medida |
| --- | --- |
| Identidad (IAM) | Una cuenta de servicio por componente, con privilegio mínimo: solo sus secretos, Cloud SQL Client donde hay base, acceso al bucket solo para catalogo, Firestore solo para ai. Sin claves de cuenta de servicio descargadas (C9); ai en AWS entra por federación de identidades (C23) |
| Identidad en AWS | Rol de ejecución y rol de la tarea separados, con privilegio mínimo; secretos en Parameter Store |
| Secretos | Secret Manager, montados como variables de entorno; nunca en imágenes ni en el repositorio. Mismo reparto por servicio que en `k8s/` |
| Red | Solo el gateway es público en GCP; microservicios con *ingress* interno; Cloud SQL sin IP pública. ai en AWS solo acepta la IP estática de Cloud NAT |
| Transporte | HTTPS con certificado gestionado por Google en la entrada; cookies con `Secure` |
| Entre servicios | JWT HS256 con clave por servicio (catalogo-v1, itinerary-v1, ai-v1), ligado a la petición y de un solo uso |
| Base de datos | Por servicio, un rol dueño (solo migraciones) y un rol de aplicación sin permiso para alterar tablas, con cupo de conexiones y tiempos máximos de sentencia (C19) |
| Abuso y costo | Límites por IP en el gateway, límite de generaciones de IA por usuario, presupuesto con alertas |
| Auditoría | Cloud Audit Logs (activos por defecto para acciones administrativas) |
| Imágenes | Análisis de vulnerabilidades de Artifact Registry (si el costo lo permite) |

---

## 7. Pruebas de aceptación

| # | Prueba | Criterio | Obligatoria |
| --- | --- | --- | --- |
| PA1 | Contratos de API con Newman (desde un Cloud Run Job en la VPC) | 139/139 aserciones | Sí |
| PA2 | Flujo de IA completo en el navegador: generar, revisar y aceptar | Itinerario guardado y visible | Sí |
| PA3 | HTTPS | Certificado válido; cookies `Secure` | Sí |
| PA4 | Aislamiento | Las URL de los microservicios responden 404/403 desde internet | Sí |
| PA5 | Secretos | Ningún secreto en variables de texto plano de las revisiones ni en las imágenes | Sí |
| PA6 | Carga (k6, mismo escenario que en local) | Éxito > 99 % y p95 < 2 s en el sondeo del backend | Sí |
| PA7 | Escalado | Cloud Run sube instancias bajo carga sin errores de conexión a la base | Sí |
| PA8 | Mantenimiento | Cloud Scheduler ejecuta los 3 Jobs; resultado visible en los logs | Sí |
| PA9 | Monitoreo | Alerta recibida al detener el gateway | Sí |
| PA10 | Respaldo y restauración | Restaurar un respaldo de Cloud SQL en otra instancia; conteos de tablas iguales | Sí |
| PA11 | Reversión | Volver a la revisión anterior de un servicio en menos de 1 minuto | Sí |
| PA12 | Costo | Gasto real de la primera semana dentro de lo estimado (sección 9) | Sí |
| PA13 | Logs | Una petición se sigue en los 3 servicios por su `X-Request-ID` en Cloud Logging | No |
| PA14 | IA entre nubes | Generar y aceptar una propuesta con ai en AWS; solicitud registrada en Firestore sin archivos de clave | Sí |
| PA15 | Aislamiento de fallos | Con ai detenido en AWS, el catálogo, los itinerarios y el inicio de sesión siguen funcionando y la generación devuelve un error controlado | Sí |
| PA16 | Filtro de red en AWS | La URL de ai rechaza peticiones que no vienen de la IP de Cloud NAT | Sí |
| PA17 | Roles de base | El rol de aplicación no puede alterar ni borrar tablas | Sí |

---

## 8. Riesgos y reversión

### 8.1 Riesgos

| # | Riesgo | Prob. | Impacto | Mitigación |
| --- | --- | --- | --- | --- |
| R1 | Gasto mayor al previsto | Media | Alto | Presupuesto con alertas; escalado a cero; detener Cloud SQL fuera de uso; eliminar GKE tras F10 |
| R2 | Conexiones a la base agotadas al escalar | Media | Alto | Presupuesto de conexiones (2.1) y límites de instancias por servicio |
| R3 | Arranque en frío degrada las mediciones | Alta | Medio | `min-instances=1` durante mediciones y demostraciones; reportarlo como variable del experimento |
| R4 | Cuota o costo de las APIs de LLM | Media | Medio | Respaldo determinista ya existente; límite de generaciones por usuario; proveedor de respaldo |
| R5 | La comunicación interna no se considera interna (configuración de VPC) | Media | Alto | Probarla en F5 con un servicio antes de desplegar el resto |
| R6 | Límites por IP sin efecto por IP de cliente mal leída | Media | Medio | Verificar en F6 qué IP registra el gateway (C12) |
| R7 | Seeders no coinciden entre servicios | Baja | Medio | Orden obligatorio y Job único `sembrar`; Newman lo detecta |
| R8 | Montaje de Cloud Storage lento o fallido impide arrancar el catálogo | Baja | Alto | Bucket en la misma región; prueba en F5 |
| R9 | Exposición de secretos | Baja | Alto | Secret Manager; ningún secreto en el repositorio ni en los informes (Newman los oculta) |
| R10 | Instancias de Cloud SQL pequeñas sin SLA | Alta | Bajo en demostración | Aceptado para la demostración; producción usaría núcleo dedicado y alta disponibilidad |
| R11 | Fallo de conectividad entre GCP y AWS | Baja | Medio | La generación con IA se degrada, el resto sigue (PA15); reversión de ai a Cloud Run |
| R12 | Consumo de créditos de AWS por costos fijos (balanceador e IP) | Media | Medio | AWS Budgets con alertas; eliminar el servicio cuando no se use |
| R13 | El límite del gateway frena a ai al consultar el catálogo | Media | Medio | Cabecera con secreto compartido (C22); comprobarlo en F7 |
| R14 | Operación dividida en dos nubes (permisos, logs) | Alta | Bajo | `X-Request-ID` común; procedimiento documentado en el manual técnico |

### 8.2 Reversión

| Situación | Cómo se revierte |
| --- | --- |
| Versión defectuosa de un servicio | Cloud Run conserva las revisiones: se envía el 100 % del tráfico a la anterior (inmediato) |
| Migración de base defectuosa | Restauración a un punto en el tiempo de Cloud SQL, o `php artisan migrate:rollback` en un Job |
| Configuración de red incorrecta | Las fases F1–F6 no tienen usuarios: se corrige y se repite la fase |
| Fallo general en la nube | El entorno local (docker compose y `k8s/`) sigue intacto y es el respaldo hasta el cierre |
| Gasto descontrolado | Escalar servicios a cero instancias máximas y detener Cloud SQL; eliminar recursos en orden inverso a la secuencia |
| Fallo de ai en AWS | Desplegar la misma imagen de ai en Cloud Run (configuración prevista en la versión 1.0 del plan) y cambiar `AI_SERVICE_URL` del backend |

---

## 9. Costos

Precios de lista en USD para `us-central1`, consultados el 7/12/2026 en las páginas oficiales de GCP
(fuentes al final). Son estimaciones: se recalcularán con la calculadora oficial antes de F0 y se contrastarán
con el gasto real (PA12). Las cuentas nuevas reciben créditos de prueba que pueden cubrir el proyecto.

### 9.1 Escenario de demostración (tráfico bajo, Cloud SQL encendido todo el mes)

| Servicio | Supuesto | Costo mensual estimado |
| --- | --- | --- |
| Cloud SQL | `db-g1-small` (0,035 USD/h × 730 h) + 10 GB SSD + respaldos | ≈ 28 USD |
| Cloud Run | Dentro del nivel gratuito (180 000 vCPU-s, 360 000 GiB-s y 2 millones de peticiones al mes) | ≈ 0–5 USD |
| Cloud NAT | Puerta de enlace y poco tráfico (solo OpenAI) | ≈ 1–5 USD |
| Artifact Registry | ≈ 1–2 GB de imágenes (0,5 GB gratis; ≈ 0,10 USD/GB-mes) | < 0,5 USD |
| Secret Manager | ≈ 20 versiones activas (6 gratis; 0,06 USD/versión) | ≈ 1 USD |
| Cloud Scheduler | 3 programaciones (3 gratis por cuenta de facturación) | 0 USD |
| Firestore | Dentro del nivel gratuito (50 000 lecturas y 20 000 escrituras diarias) | 0 USD |
| Cloud Storage | Pocas imágenes, dentro del nivel gratuito | 0 USD |
| Logging y Monitoring | Dentro de la cuota gratuita | 0 USD |
| **Total** | | **≈ 30–40 USD/mes** |

Ahorro: Cloud SQL es casi todo el costo. Detenerlo cuando no se usa deja solo el almacenamiento (≈ 2 USD/mes).

### 9.2 Práctica de GKE (temporal)

Clúster Autopilot durante unas horas. GKE ofrece un crédito gratuito mensual que cubre la tarifa de gestión de
un clúster (a confirmar en la página de precios de GKE antes de F10); se pagan los recursos de los pods
mientras exista. Estimado < 5 USD si se elimina el
mismo día.

### 9.3 Escenario de producción pequeña (referencia para el informe)

Cloud SQL con núcleo dedicado (1 vCPU y 3,75 GB, ≈ 0,068 USD/h ≈ 50 USD/mes) en alta disponibilidad
(≈ 100 USD/mes), `min-instances=1` en gateway y backend y más tráfico en Cloud Run: **≈ 130–180 USD/mes**,
sin contar las APIs de LLM.

### 9.4 ai-service en AWS

≈ **45–50 USD/mes** (Fargate ≈ 18, balanceador ≈ 17–20, IP públicas ≈ 7–11, ECR, CloudWatch y transferencia
≈ 1–2), cubiertos por los créditos de AWS para cuentas nuevas. Al salir ai de GCP, Cloud Run se mantiene
dentro del nivel gratuito. **Total del escenario de demostración: ≈ 75–90 USD/mes.** Detalle y comparación con
otras arquitecturas en la [sección 3 de las decisiones de arquitectura](../arquitectura/multinube-y-multiempresa.md).

### 9.5 Fuera de las nubes

Las llamadas a Gemini y OpenAI se facturan por uso de tokens en cada proveedor y no están en estas cifras.

---

## 10. Registro de ejecución

Se completa durante la migración: fecha de cada fase, desviaciones respecto al plan, incidencias y cómo se
resolvieron, y gasto real acumulado.

| Fase | Fecha | Resultado | Desviaciones |
| --- | --- | --- | --- |
| F0 | | | |

---

## 11. Componentes previstos

### 11.1 Suscripciones de turistas

Primera definición: las suscripciones son para **turistas** y determinan sobre todo el acceso a las
**generaciones personalizadas con IA**. El detalle depende del estudio de mercado, pendiente. Lo que ya se
sabe y la arquitectura debe admitir:

| Necesidad | Previsión |
| --- | --- |
| Dónde vive | En el **backend**, junto a usuarios (identidad): no se crea un cuarto servicio |
| Cuotas de IA por plan | Contadores **persistentes y compartidos** entre instancias, en la base del backend. Resuelve también C10 |
| Pasarela de pago | Dependencia externa nueva (a elegir tras el estudio); pago en su página, sin guardar datos de tarjeta |
| Notificaciones de pago (*webhooks*) | Ruta pública nueva en el gateway, con verificación de firma e idempotencia |
| Secretos | Claves de la pasarela en Secret Manager, solo para el backend |
| Vencimientos y renovaciones | Un Cloud Run Job más con Cloud Scheduler (la cuarta programación ya tiene costo: ≈ 0,10 USD/mes) |
| Costos | Comisiones de la pasarela; el control de cuotas también acota el gasto en LLM |
| Pruebas | Entorno de pruebas de la pasarela, sin dinero real |

### 11.2 Varias empresas (multiempresa)

Estrategia decidida en [AD-02](../arquitectura/multinube-y-multiempresa.md) (revisada el 14/12/2026): tablas
compartidas con la empresa (`organizacion_id`) en cada recurso del catálogo y en cada itinerario, ya
implementadas. En esta migración se prepara además la separación de roles (C19), requisito de RLS.

---

## Fuentes de precios y documentación (consultadas el 7/12/2026; AWS el 12/12/2026)

- [Cloud Run pricing](https://cloud.google.com/run/pricing)
- [Cloud SQL pricing](https://cloud.google.com/sql/pricing) · [Flags de Cloud SQL para PostgreSQL (`max_connections`)](https://docs.cloud.google.com/sql/docs/postgres/flags)
- [Firestore pricing](https://cloud.google.com/firestore/pricing)
- [Secret Manager pricing](https://cloud.google.com/secret-manager/pricing)
- [Cloud Scheduler pricing](https://cloud.google.com/scheduler/pricing)
- [Artifact Registry pricing](https://cloud.google.com/artifact-registry/pricing)
- [Cloud NAT pricing](https://cloud.google.com/nat/pricing)
- [Free Google Cloud features](https://docs.cloud.google.com/free/docs/free-cloud-features)
- [Private networking and Cloud Run](https://docs.cloud.google.com/run/docs/securing/private-networking)
- [Direct VPC egress](https://docs.cloud.google.com/run/docs/configuring/vpc-direct-vpc)
- [Cloud Storage volume mounts en Cloud Run](https://docs.cloud.google.com/run/docs/configuring/services/cloud-storage-volume-mounts)
- AWS: ver las fuentes de las [decisiones de arquitectura](../arquitectura/multinube-y-multiempresa.md)
