# Plan de Migración a la Nube — TourismCloud AI

**Proyecto:** TourismCloud AI, plataforma SaaS para empresas de turismo y planificación turística con IA
**Asignatura:** Aplicaciones en la Nube — Universidad Nacional del Santa
**Integrantes:** Mejía Ramírez Angelo Daniel · Paredes Pairazamán Edison Leví · Daza Terrones Aldair Gian Pieer · Hernandez Chala Mike Jhoan · Palomino Totimura Ayrton
**Versión del plan:** 2.0 · **Fecha:** 16 de diciembre de 2026 · **Estado:** listo para ejecutar; la sección 10 se completa durante el despliegue

Este documento es la versión final del plan para migrar TourismCloud AI desde el entorno local hacia Google Cloud,
con ai-service en Amazon Web Services. Conserva los nueve elementos del contenido mínimo de la guía del Trabajo
Producto en el mismo orden que la versión inicial, y al final de cada sección indica **qué cambió** respecto a
ella. Los comandos de cada fase están en el [manual de despliegue](manual-de-despliegue.md); la versión inicial
se conserva en [plan-de-migracion-v1.md](plan-de-migracion-v1.md).

## Historial de versiones

| Versión | Fecha | Cambio principal |
| --- | --- | --- |
| 1.0 | 25/10/2026 | Plan inicial: rehospedaje del monolito Laravel en una máquina virtual de Compute Engine |
| 1.1 | 07/12/2026 | El sistema pasa a microservicios en contenedores: migración a Cloud Run con servicios gestionados |
| 1.2 | 12/12/2026 | ai-service se ubica en AWS (arquitectura multinube); multiempresa con tablas compartidas |
| 2.0 | 16/12/2026 | Versión final: SaaS multiempresa, ejecución manual desde Cloud Shell con manual de despliegue, roles de base de datos separados, cambios de código para la nube resueltos y registro de ejecución |

## Cambios respecto al plan inicial (versión 1.0)

| Elemento | Plan inicial (1.0) | Plan final (2.0) | Tipo | Motivo |
| --- | --- | --- | --- | --- |
| Aplicación | Monolito Laravel con 12 módulos | Gateway, backend (BFF e identidad) y 3 microservicios: catálogo, itinerarios e IA | Cambiado | Separación en microservicios de la unidad 2 |
| Producto | Una sola organización | SaaS multiempresa: cada empresa con su catálogo aislado, portal, logo e idioma | Agregado | Requisito del docente para el producto final |
| Estrategia | Rehospedaje (*rehost*) | Cambio de plataforma (*replatform*) a contenedores y servicios gestionados | Cambiado | La aplicación ya corre en contenedores sin estado |
| Cómputo | VM e2-small con Ubuntu 24.04 | Cloud Run (servicios y Jobs), escalado a cero | Cambiado | Tráfico bajo e irregular; sin servidores que administrar |
| Región | `southamerica-west1` (Santiago) | `us-central1` (Iowa) | Cambiado | Precios del nivel más bajo y todos los servicios necesarios disponibles |
| Servidor web y runtime | Nginx y PHP-FPM 8.4 instalados a mano | Imágenes de contenedor: PHP 8.4 con Apache por servicio y Nginx como gateway | Cambiado | Misma imagen en local y en la nube |
| Base de datos | PostgreSQL 16 en la misma VM, una base | Cloud SQL para PostgreSQL 16 con IP privada; una base por servicio, con rol dueño y rol de aplicación | Cambiado | Respaldos y parches gestionados; aislamiento entre servicios |
| Archivos | Disco persistente y enlace `storage` | Cloud Storage montado en los contenedores (catálogo y logos de empresas) | Cambiado | Los contenedores no conservan archivos |
| Secretos | `.env` con permisos 640 en el servidor | Secret Manager; cada cuenta de servicio lee solo los suyos | Cambiado | Secretos cifrados, versionados y auditables |
| HTTPS y dominio | Let's Encrypt con Certbot y dominio | Dominio propio `tourismai.cloud` (OVH) asignado al gateway con certificado gestionado por Google; `*.run.app` sigue activa | Cambiado | Sin renovaciones manuales; el grupo adquirió el dominio durante la ejecución (F6.2) |
| Administración | SSH por Identity-Aware Proxy | Sin servidores: `gcloud` desde Cloud Shell con permisos IAM | Cambiado | No queda ningún puerto de administración abierto |
| Firewall | Puertos 80/443 públicos y 22 desde IAP | Red propia sin reglas de entrada; solo el gateway es público y los microservicios son internos | Cambiado | Menor superficie de ataque |
| Despliegue del código | `git clone` y `composer install` en la VM | Cloud Build construye las imágenes desde una etiqueta de Git; Artifact Registry las guarda | Cambiado | Construcción reproducible y trazable a un commit |
| Ejecución | Pasos descritos en el plan | Manual de despliegue con comandos para Cloud Shell, ejecutados a mano fase por fase | Agregado | Repetible y comprobable en la sustentación |
| Migraciones y datos | En la VM | Cloud Run Jobs; datos de demostración con `DATOS_DEMO` | Cambiado | Una ejecución por despliegue, sin servidor |
| Tareas programadas | No contempladas | Cloud Scheduler lanza Jobs de mantenimiento cada hora | Agregado | Limpieza de caché, cargas temporales y JWT vencidos |
| Inteligencia artificial | No existía | ai-service con Gemini y OpenAI, estado en Firestore | Agregado | Funcionalidad nueva del producto |
| Segunda nube | No | ai-service en AWS (ECS Express Mode) | Agregado | Arquitectura multinube ([AD-01](../arquitectura/multinube-y-multiempresa.md)) |
| Correo | SMTP para recuperar contraseñas | SMTP también para avisos del calendario de viajes; salida por Cloud NAT | Cambiado | Nuevas notificaciones |
| Observabilidad | Logs en archivos del servidor | Cloud Logging en JSON, comprobación de disponibilidad, alerta por correo y dashboard de Cloud Monitoring | Cambiado | Logs centralizados, alertas y una vista de la salud del sistema |
| Respaldo | `pg_dump` manual e instantáneas del disco | Respaldo diario de Cloud SQL con recuperación a un punto en el tiempo; revisiones de Cloud Run | Cambiado | Respaldo y reversión gestionados |
| Pruebas de aceptación | 11 verificaciones manuales | 17 pruebas, con 53 peticiones y 262 aserciones automatizadas (Newman) | Cambiado | Cobertura de microservicios, seguridad y operación |
| Costo mensual | S/ 42,54 a S/ 86,20 | Ver sección 9 | Cambiado | Más servicios, en dos nubes |
| Node.js en el servidor | Opcional, para compilar recursos | No se instala: los recursos se compilan al construir la imagen | Eliminado | La imagen ya los incluye |
| Base de QA y desarrollo | En local | En local, sin cambios | Se mantiene | No forma parte de la migración |

**Lo que se mantiene:** PHP 8.4, Laravel 13 y PostgreSQL 16; el control de acceso por roles y titularidad; las
dependencias externas (tipo de cambio del BCRP, Google OAuth, SMTP); el entorno local como respaldo durante toda
la migración; y la organización del equipo por funciones (Coordinación, Cloud, Datos y backend, Seguridad y QA).

## Decisiones tomadas

| Decisión | Elección | Justificación resumida |
| --- | --- | --- |
| Plataforma principal | **Cloud Run** (servicios y Jobs) | Contenedores HTTP sin estado, tráfico bajo e irregular, equipo pequeño; se paga por uso (sección 3) |
| Práctica de Kubernetes | **GKE**, temporal | Prueba puntual indicada por el docente: la imagen del gateway en un clúster Autopilot, con capturas como evidencia, y el clúster se elimina en la misma sesión |
| Región | **us-central1** | Precios del nivel más bajo y disponibilidad de todos los servicios necesarios |
| Segunda nube | **ai-service en AWS** (ECS Express Mode, `us-east-2`) | Componente más volátil y sin base SQL; misma imagen. Ver [AD-01](../arquitectura/multinube-y-multiempresa.md). Región `us-east-2`: la que AWS asignó al proyecto (registro nuevo) y la más cercana a `us-central1`; antes se había previsto `us-east-1` |
| Multiempresa | Tablas compartidas con `organizacion_id`; RLS como segunda capa futura | Ver [AD-02](../arquitectura/multinube-y-multiempresa.md); en la nube se separan desde ya los roles de base de datos |
| Forma de ejecución | **Manual, desde Cloud Shell**, con el [manual de despliegue](manual-de-despliegue.md) | El equipo ejecuta y comprende cada paso; sin instalar herramientas en los equipos |
| Dirección pública | **`https://tourismai.cloud`** con asignación de dominios de Cloud Run | Gratuita y con certificado gestionado; el balanceador global costaría unos 18 USD al mes |
| Versión desplegada | Etiqueta de Git `v3.0.0-alpha.10`; backend en `v3.0.0-alpha.31` (F6.16), catalogo-service en `v3.0.0-alpha.27` (F6.12), gateway en `v3.0.0-alpha.25` (F6.11), itinerary-service en `v3.0.0-alpha.24` (F6.10) y ai-service en `v3.0.0-alpha.32` en Cloud Run (F6.17) y en AWS (F7.11) | El despliegue se identifica con un commit fijo; cada servicio se actualiza solo cuando cambia su código |

## Contenido

1. [Inventario](#1-inventario)
2. [Evaluación de compatibilidad](#2-evaluación-de-compatibilidad)
3. [Estrategia](#3-estrategia)
4. [Arquitectura objetivo](#4-arquitectura-objetivo)
5. [Secuencia](#5-secuencia)
6. [Seguridad](#6-seguridad)
7. [Pruebas de aceptación](#7-pruebas-de-aceptación)
8. [Riesgos y reversión](#8-riesgos-y-reversión)
9. [Costos](#9-costos)
10. [Registro de ejecución](#10-registro-de-ejecución)
11. [Componentes implementados y mejoras futuras](#11-componentes-implementados-y-mejoras-futuras)

---

## 1. Inventario

### 1.1 Aplicación

| Componente | Tecnología | Función | Estado que guarda |
| --- | --- | --- | --- |
| gateway | Nginx 1.27 | Único punto de entrada; límites por IP; identificador de petición `X-Request-ID` | Ninguno |
| backend | Laravel 13, PHP 8.4, Apache | BFF e identidad: páginas Blade, sesión, usuarios, empresas (organizaciones), favoritos, calendario de viajes, avisos por correo | `tourism_backend` (8 migraciones) y logos de empresas |
| catalogo-service | Laravel 13, PHP 8.4, Apache | Destinos, atractivos, establecimientos, actividades, rutas, valoraciones, precios, horarios e imágenes, por empresa | `tourism_catalogo` (21 migraciones) e imágenes |
| itinerary-service | Laravel 13, PHP 8.4, Apache | Preferencias, itinerarios y envíos de itinerarios a las empresas | `tourism_itinerary` (10 migraciones) |
| ai-service | Laravel 13, PHP 8.4, Apache | Generación de itinerarios y recomendaciones con IA | Firestore (solicitudes, configuración de proveedores, JWT usados) |
| postgres-preparar | Cliente PostgreSQL 16 | Tarea que crea bases, roles y cupos en Cloud SQL | Ninguno |

Repositorio: <https://github.com/AngeloMR2002/tourismcloud-ai>. Contratos de las APIs: [docs/api](../api).

### 1.2 Runtime y versiones

PHP 8.4 y Laravel 13 dentro de imágenes de contenedor construidas desde los `Dockerfile` del repositorio; las
dependencias de Composer y npm quedan fijadas por `composer.lock` y `package-lock.json`. La versión de la
plataforma está en `version.env` (SemVer) y cada servicio la expone.

### 1.3 Dependencias externas

| Dependencia | Usada por | Para qué |
| --- | --- | --- |
| Gemini (principal) y OpenAI (respaldo) | ai-service | Interpretar indicaciones libres y redactar la explicación; si fallan, se usa el motor determinista |
| Google OAuth y Google Maps | backend | Inicio de sesión con Google y mapas |
| Servidor SMTP | backend | Recuperación de contraseñas, verificación de empresas y avisos del calendario de viajes |
| API del BCRP | backend | Tipo de cambio PEN/USD |

### 1.4 Bases de datos y almacenamiento

| Almacén | Contenido | Volumen actual |
| --- | --- | --- |
| PostgreSQL 16: una base y dos roles por servicio | Datos de negocio, sesiones, caché, bloqueos | Datos de demostración (seeders) |
| Firestore (modo nativo) | Solicitudes de IA y su historial, configuración de proveedores, JWT usados | Se crea vacío |
| Archivos del catálogo | Imágenes públicas y cargas temporales (JPG, PNG o WebP) | Se cargan desde el panel |
| Archivos del backend | Logos de las empresas | El logo de la empresa de demostración lo carga el seeder |

La base de QA y desarrollo se mantiene en local y no se migra.

### 1.5 Tareas

| Tarea | Frecuencia |
| --- | --- |
| Preparar Cloud SQL (bases, roles y cupos) | Una vez, repetible |
| Migraciones (backend, catálogo, itinerarios) | Una vez por despliegue, antes de los servicios |
| Datos de demostración | Una vez, después de desplegar los servicios |
| Mantenimiento (`mantenimiento:ejecutar`) | Cada hora |

### 1.6 Variables de configuración y secretos

La configuración no secreta se pasa como variables de entorno de cada servicio; los secretos, desde Secret
Manager. Detalle completo por servicio en la fase F4 del manual.

| Grupo | Variables | Tratamiento |
| --- | --- | --- |
| Entorno | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=info`, `APP_VERSION` | Sin errores internos visibles; logs en JSON |
| URL pública | `APP_URL`, `CATALOGO_URL_PUBLICA`, `GOOGLE_REDIRECT_URI` | La URL HTTPS del gateway |
| Base de datos | `DB_HOST` (IP privada), `DB_DATABASE`, `DB_USERNAME` (rol de aplicación), `DB_SSLMODE=require` | Conexión cifrada por la red privada |
| Entre servicios | `CATALOGO_URL`, `ITINERARY_URL`, `AI_SERVICE_URL` | URL internas de Cloud Run |
| Secretos (23) | Contraseñas de la base (7), `APP_KEY` (4), secretos de firma entre servicios (3), clave del gateway, contraseña de demostración, credenciales SMTP (2), claves de Gemini, OpenAI, OAuth (2) y Maps | Secret Manager; los opcionales pueden omitirse |

> **Qué cambió respecto a la versión 1.0.** El inventario pasa de una aplicación con una base y un disco a seis
> imágenes, tres bases, Firestore y dos buckets. Se agregan las dependencias de IA y el correo de avisos, y los
> secretos dejan de estar en un `.env` del servidor.

---

## 2. Evaluación de compatibilidad

Análisis hecho sobre el código. **Sin cambios**: funciona igual en Cloud Run. **Configuración**: se resuelve
con variables o ajustes de la plataforma. **Código**: requirió un cambio en la aplicación, ya hecho y probado en la
versión `3.0.0-alpha.10`.

| # | Aspecto | Situación local | En la nube | Tipo |
| --- | --- | --- | --- | --- |
| C1 | Contenedores sin estado | Caché, sesión y bloqueos en la base de cada servicio | Requisito de Cloud Run cumplido | Sin cambios |
| C2 | Puerto | Apache escucha en 8080; el gateway usa `PORT` | Cloud Run inyecta `PORT=8080` | Sin cambios |
| C3 | Logs | JSON en stderr con `GoogleCloudLoggingFormatter` | Cloud Logging interpreta severidad, servicio y `request_id` | Sin cambios |
| C4 | Migraciones y mantenimiento | Comandos de una ejecución | Cloud Run Jobs; el mantenimiento, disparado por Cloud Scheduler | Configuración |
| C5 | Gateway | Destinos por variables `GATEWAY_*` | Apunta a las URL `*.run.app` con HTTPS (`GATEWAY_HOST_ENVIADO=destino`) | Configuración |
| C6 | Conexión a PostgreSQL | TCP a `postgres:5432` | TCP a la IP privada de Cloud SQL por la VPC, con TLS obligatorio | Configuración |
| C7 | Presupuesto de conexiones | Una instancia por servicio | Instancias máximas × procesos por instancia bajo el cupo de cada rol (2.1) | Configuración |
| C8 | Archivos | Volúmenes de Docker en `storage/app` | Cloud Storage montado en la misma ruta, con el usuario del contenedor como dueño | Configuración |
| C9 | Credenciales de Firestore | Exigía un archivo de clave de cuenta de servicio | Usa la identidad del servicio en Cloud Run o una configuración de federación sin secretos (AWS), leída de la variable `GOOGLE_CREDENCIALES_FEDERACION`; el token se reutiliza hasta su vencimiento | **Código: resuelto** |
| C10 | Límites de ai-service | Caché en archivo: cortacircuitos y límite por usuario por instancia | `max-instances=1` en ai hasta mover esos contadores a un almacén compartido (mejora futura, 11.4) | Configuración |
| C11 | Límites por IP del gateway | Zonas en memoria de Nginx | Con N instancias, el límite efectivo es N veces mayor: gateway limitado a 2 instancias | Configuración |
| C12 | IP real del cliente | Nadie delante del gateway | Confiar solo en la red interna de Cloud Run (`169.254.0.0/16`); se verifica en F6 | Configuración |
| C13 | Comunicación interna | Red de Docker | Microservicios con *ingress* interno; quien los llama sale por la VPC con acceso privado a Google | Configuración |
| C14 | Salida a internet | Directa | Cloud NAT con IP fija: SMTP, BCRP, OpenAI y la llamada a AWS | Configuración |
| C15 | HTTPS y cookies | HTTP | Certificado gestionado; `SESSION_SECURE_COOKIE=true` | Configuración |
| C16 | Google OAuth | Redirección a `localhost` | Registrar la URL del gateway; restringir la clave de Maps a ese dominio | Configuración |
| C17 | Arranque en frío | Contenedores siempre encendidos | Mínimo 0 instancias con arranque acelerado; `min-instances=1` solo en demostraciones y mediciones | Configuración |
| C18 | Firestore real | Emulador | Base `(default)` en modo nativo, `us-central1`, con borrado automático (TTL) de JWT usados | Configuración |
| C19 | Roles de base de datos | Un usuario dueño por base | Rol dueño solo para migraciones y datos; rol de aplicación sin permiso para alterar tablas. Probado en local con el sistema completo | Configuración |
| C20 | Datos de demostración | Los seeders solo cargan datos en `local` | Opción explícita `DATOS_DEMO=true` en los Jobs de tareas; exige `DEMO_PASSWORD` fuera de local | **Código: resuelto** |
| C21 | Preparación de la base | Script de inicio del contenedor de PostgreSQL (superusuario) | Imagen `postgres-preparar`: funciona con el administrador de Cloud SQL, que no es superusuario; idempotente | **Código: resuelto** |
| C22 | Pruebas de API | Contraseña de demostración fija en la colección | Variable `demoPassword`; Newman se ejecuta como Job dentro de la VPC | **Código: resuelto** |

**Puntos adicionales por ai-service en AWS** (AD-01):

| # | Aspecto | Situación local | En AWS (ECS Express Mode) | Tipo |
| --- | --- | --- | --- | --- |
| C23 | Imagen | La misma de Cloud Run | Se publica también en Amazon ECR | Sin cambios |
| C24 | backend → ai | Red interna | Internet con HTTPS; JWT `ai-v1`. El balanceador de AWS solo acepta la IP de Cloud NAT | Configuración |
| C25 | ai → catálogo | Red interna | Por el gateway público; ai envía la cabecera `X-Clave-Servicio` con un secreto compartido y el gateway no le aplica el límite por IP. El gateway no la reenvía a los servicios | **Código: resuelto** |
| C26 | ai → Firestore | Archivo de clave | Federación de identidades AWS → GCP con el rol de la tarea (resuelto con C9) | Configuración |
| C27 | Secretos de ai | Variables de entorno | AWS Systems Manager Parameter Store (`SecureString`) | Configuración |
| C28 | Logs | Cloud Logging | CloudWatch Logs; `X-Request-ID` permite correlacionar | Sin cambios |

### 2.1 Presupuesto de conexiones a Cloud SQL

Regla: `instancias máximas × procesos Apache ≤ cupo del rol de aplicación`, y la suma de cupos por debajo de
`max_connections = 100` (fijado como *flag* de la instancia). La concurrencia de Cloud Run es igual a los
procesos Apache, para no encolar peticiones dentro del contenedor.

| Servicio | Cupo rol de aplicación | Cupo rol dueño | Cloud Run: concurrencia × instancias máx. | Conexiones máx. |
| --- | --- | --- | --- | --- |
| backend | 35 | 3 | 15 × 2 | 30 |
| catalogo | 30 | 3 | 12 × 2 | 24 |
| itinerary | 20 | 3 | 8 × 2 | 16 |
| ai | — (sin SQL) | — | 20 × 1 (C10) | — |
| gateway | — | — | 80 × 2 (C11) | — |

Total reservado: 85 + 9 = 94 de 100.

> **Qué cambió respecto a la versión 1.0.** La versión inicial evaluaba la compatibilidad con Ubuntu 24.04
> (repositorio `ondrej/php`, extensiones, límites de carga, permisos de `www-data`, mayúsculas en nombres de
> archivo). Todo eso queda resuelto dentro de las imágenes de contenedor. La evaluación ahora trata la
> compatibilidad con Cloud Run, Cloud SQL y AWS: 28 puntos, de los que 5 requirieron código, ya resuelto.

---

## 3. Estrategia

### 3.1 Tipo de migración

Según la clasificación de las «6 R», la migración es un **cambio de plataforma (*replatform*)**: las mismas
imágenes de contenedor que funcionan en local, sin reescribir la aplicación, cambiando lo que antes se operaba a
mano por servicios gestionados.

| Local | Google Cloud | Por qué |
| --- | --- | --- |
| Imágenes locales | **Artifact Registry**, construidas con **Cloud Build** | Registro privado en la región; construcción trazable a una etiqueta de Git |
| Contenedores | **Cloud Run** | Escalado automático hasta cero, HTTPS gestionado, revisiones con reversión inmediata |
| Migraciones, datos y mantenimiento | **Cloud Run Jobs** y **Cloud Scheduler** | Ejecuciones únicas o programadas, sin proceso permanente |
| PostgreSQL | **Cloud SQL para PostgreSQL 16** | Respaldos automáticos, recuperación a un punto en el tiempo, parches gestionados |
| Emulador de Firestore | **Firestore** (modo nativo) | El código ya usa su API |
| Volúmenes de archivos | **Cloud Storage** | Almacenamiento duradero compartido por todas las instancias |
| `.env` | **Secret Manager** | Secretos cifrados y con acceso por cuenta de servicio |
| Logs y salud | **Cloud Logging** y **Cloud Monitoring** | Logs ya compatibles; comprobación de disponibilidad y alerta |
| Contenedor de ai-service | **ECS Express Mode** en AWS | Segunda nube (AD-01) |

### 3.2 Por qué Cloud Run y no una máquina virtual o GKE

| Criterio | VM (plan 1.0) | GKE | Cloud Run |
| --- | --- | --- | --- |
| Tipo de carga: contenedores HTTP sin estado | Requiere instalar y operar Docker o PHP | Adecuado | Adecuado |
| Tráfico bajo e irregular | Se paga encendida | Se paga el clúster | Escala a cero |
| Equipo pequeño, sin especialista en operación | Parches del sistema y del servidor web | Operar el clúster | Sin servidores |
| Portabilidad | — | Manifiestos `k8s/` ya existentes | Las mismas imágenes; permite pasar a GKE si crece |

GKE se usa solo para la práctica de Kubernetes (F10) y se elimina después.

### 3.3 Componentes que se migran primero

1. **Datos e infraestructura base** (F1–F2): red, secretos, Cloud SQL, Firestore y buckets.
2. **Microservicios internos** (F5): catálogo, itinerarios e IA; no tienen usuarios hasta que exista la entrada.
3. **Entrada** (F6): backend y gateway, con la URL pública.
4. **Datos de demostración y pruebas** (F8).
5. **ai-service a AWS** (F7), una vez que todo funciona dentro de GCP, para aislar los problemas de la segunda
   nube de los del resto del sistema.

### 3.4 Migración de datos

Los datos actuales son de demostración: no se copian las bases locales. En la nube se crean las bases vacías, se
ejecutan las migraciones y se cargan los datos de demostración en el orden **backend → catálogo → itinerarios**
(el catálogo referencia usuarios del backend e itinerarios valida sus visitas contra el catálogo en vivo).

Si en el futuro hubiera datos reales: `pg_dump` por base, importación con `gcloud sql import`, comparación de
conteos por tabla y copia de archivos con `gcloud storage rsync`.

> **Qué cambió respecto a la versión 1.0.** De rehospedaje en una VM a cambio de plataforma. El orden «código,
> base y portadas primero; integraciones después» se sustituye por «infraestructura, servicios internos, entrada,
> datos y, al final, la segunda nube», porque ahora hay varios servicios que dependen unos de otros.

---

## 4. Arquitectura objetivo

Diagrama: [docs/diagramas/arquitectura-objetivo.png](../diagramas/arquitectura-objetivo.png).

```mermaid
flowchart TB
  U["Usuarios: plataforma · administrador y operador de empresa · proveedor · turista"]
  subgraph GCP["Google Cloud · us-central1"]
    GW["Cloud Run: gateway<br/>público, HTTPS gestionado"]
    subgraph VPC["VPC tourismcloud-red · solo tráfico interno"]
      BE["Cloud Run: backend<br/>BFF e identidad"]
      CA["Cloud Run: catalogo"]
      IT["Cloud Run: itinerary"]
      SQL[("Cloud SQL PostgreSQL 16<br/>IP privada · 3 bases")]
      NAT["Cloud NAT · IP fija"]
    end
    FS[("Firestore")]
    GCS[("Cloud Storage<br/>catálogo · logos")]
    SM["Secret Manager"]
    JOBS["Cloud Run Jobs + Cloud Scheduler"]
    OBS["Cloud Logging · Monitoring"]
  end
  subgraph AWS["AWS · us-east-2"]
    AI["ECS Express Mode: ai-service"]
  end
  EXT["Gemini · OpenAI · Google OAuth · SMTP · BCRP"]
  U -- "HTTPS" --> GW --> BE
  GW --> CA
  BE --> CA
  BE --> IT --> CA
  BE --> SQL
  CA --> SQL
  IT --> SQL
  CA --> GCS
  BE --> GCS
  BE -- "HTTPS + JWT" --> NAT --> AI
  NAT --> EXT
  AI -- "federación de identidades" --> FS
  AI -- "catálogo público con X-Clave-Servicio" --> GW
  JOBS --> SQL
```

### 4.1 Recursos en GCP

| Recurso | Configuración |
| --- | --- |
| Proyecto | Uno, con presupuesto y alertas al 50, 90 y 100 % |
| Artifact Registry | Repositorio Docker `tourismcloud`; imágenes con la etiqueta de la versión |
| Cloud Run: `gateway` | *Ingress* público; 0–2 instancias |
| Cloud Run: `backend`, `catalogo`, `itinerary` | *Ingress* interno; 0–2 instancias; concurrencia 15, 12 y 8 |
| Cloud Run: `ai` | *Ingress* interno; 0–1 instancia; en GCP hasta la fase F7 |
| Cloud Run Jobs | `postgres-preparar`, `<servicio>-tareas` (migraciones y datos), `<servicio>-mantenimiento`, `pruebas-api` |
| Cloud Scheduler | 3 programaciones horarias, una por Job de mantenimiento |
| Cloud SQL | PostgreSQL 16, edición Enterprise, `db-g1-small`, 10 GB SSD, respaldo diario y recuperación a un punto en el tiempo, solo IP privada, TLS obligatorio |
| Firestore | Base `(default)`, modo nativo, `us-central1` |
| Cloud Storage | Buckets de catálogo y backend, acceso uniforme, sin acceso público |
| Secret Manager | Un secreto por clave; cada cuenta de servicio lee solo los suyos |
| Red | VPC con subred `10.10.0.0/24`, acceso privado a Google, acceso privado a servicios (Cloud SQL), Cloud NAT con IP estática; sin reglas de entrada |
| Identidad | 8 cuentas de servicio, una por componente; federación de identidades para AWS |
| Observabilidad | Comprobación de disponibilidad a `/gateway/salud`, alerta por correo y dashboard «TourismCloud AI · Operación» (tráfico, errores, latencia, escalado, recursos, Cloud SQL y Jobs; definido en [`dashboard-cloud-monitoring.json`](dashboard-cloud-monitoring.json)) |

### 4.2 Recursos en AWS (`us-east-2`)

| Recurso | Configuración |
| --- | --- |
| Amazon ECR | Repositorio de ai-service, misma etiqueta que en GCP |
| ECS Express Mode: `ai-service-f7cf` | 1 tarea de 0,5 vCPU y 1 GB; salud en `/up`; URL HTTPS propia (`….ecs.us-east-2.on.aws`) |
| Grupo de seguridad del balanceador | Solo admite la IP fija de Cloud NAT |
| IAM | Rol de ejecución y rol de la tarea (federación con GCP), con privilegio mínimo |
| Parameter Store | `APP_KEY`, secreto de firma `ai-v1`, clave de Gemini, clave del gateway y la configuración de la federación (OpenAI es opcional y no se cargó, como en GCP) |
| CloudWatch | Logs del contenedor. Sin alarma propia: el balanceador solo admite la IP de Cloud NAT y la caída de ai se ve en GCP como 503 del backend (panel de errores del dashboard) |

### 4.3 Qué se mantiene en local y qué pasa a la nube

| Componente | Se mantiene en local | Pasa a la nube |
| --- | --- | --- |
| Código fuente | Repositorio GitHub y entornos de desarrollo | Imágenes de la etiqueta desplegada |
| Aplicación | `docker compose` y Kubernetes local | Cloud Run (y ai-service en AWS) |
| Base de datos | Bases de desarrollo y de QA | Cloud SQL con datos de demostración |
| Archivos | Volúmenes de Docker | Cloud Storage |
| Secretos | `.env` de cada equipo (excluido de Git) | Secret Manager y Parameter Store |
| Respaldo y retorno | Entorno local completo, operativo | Respaldos de Cloud SQL y revisiones de Cloud Run |

> **Qué cambió respecto a la versión 1.0.** De una VM con Nginx, PHP-FPM y PostgreSQL juntos, a servicios
> separados y gestionados en dos nubes. Solo el gateway recibe tráfico de internet; la base de datos no tiene IP
> pública.

### 4.4 Observabilidad: qué se mide y por qué

La observabilidad se apoya en tres piezas de Cloud Monitoring y Cloud Logging: la comprobación de disponibilidad
con su alerta por correo (PA9), los registros en JSON de todos los servicios (con `X-Request-ID` para seguir una
petición) y el dashboard «TourismCloud AI · Operación» (F9.4). El dashboard muestra solo las métricas que responden
a un riesgo, a un criterio de aceptación o a una decisión de este plan:

| Métrica del dashboard | Por qué se eligió | Relación con el plan |
| --- | --- | --- |
| Disponibilidad del gateway (comprobación de `/gateway/salud`) | El gateway es el único punto de entrada público: si cae, cae toda la aplicación. Es la misma comprobación que dispara la alerta, así el panel muestra lo que vigila la alerta | PA9, sección 6.2 |
| Respuestas 5xx en la última hora | Un 5xx es un fallo del sistema que el usuario sí ve. Los 4xx se excluyen del resumen porque la mayoría son esperados: validaciones de formularios, sesiones vencidas y el 404 de los servicios internos ante internet | PA1, PA4 |
| Respuestas 3xx, 4xx y 5xx por servicio | Indica qué servicio origina los errores. Se omiten los 2xx para que el volumen normal no oculte los errores, que son pocos | R11, PA15 |
| Latencia p95 por servicio y del gateway | El criterio de carga es p95 < 2 s (línea del objetivo en el gráfico). Se usa el percentil 95 y no el promedio porque el promedio oculta los arranques en frío, que en F8 tardaron de 5 a 12 s | PA6, decisión de 0 instancias mínimas |
| Peticiones por servicio | Muestra cómo se reparte el tráfico y que la comunicación entre servicios funciona: una página del portal genera peticiones en el gateway, el backend y el catálogo; una generación con IA, también en ai-service | Arquitectura de microservicios, PA2 |
| Instancias por servicio | Comprueba que Cloud Run escala hacia arriba con carga y vuelve a cero sin tráfico (que es lo que mantiene bajo el costo), y que ai-service no pasa de 1 instancia | PA7, C10, sección 9 |
| CPU y memoria p95 por servicio | Indica si el tamaño elegido (1 CPU; 1 GiB en los servicios PHP y 512 MiB en el gateway, el mínimo de la segunda generación) alcanza o si un servicio se acerca a su límite antes de fallar. También es la base para reducir recursos si sobran | Sección 3.2, R1 |
| Cloud SQL: CPU | `db-g1-small` es una instancia pequeña de núcleo compartido, compartida por las 3 bases: es el cuello de botella más probable bajo carga | Sección 4.1, PA6 |
| Cloud SQL: conexiones por base (línea en 100) | El riesgo principal al escalar Cloud Run es agotar `max_connections`. Se muestra por base para ver qué servicio consume su cupo frente al presupuesto de la sección 2.1 | Sección 2.1, PA7 |
| Cloud SQL: uso del disco | El disco es de 10 GB y crece con los datos y los registros de transacciones de la recuperación a un punto en el tiempo; conviene verlo antes de que se llene | Sección 4.1, PA10 |
| Ejecuciones de Jobs por resultado | El mantenimiento corre cada hora sin que nadie lo mire: una falla silenciosa acumularía cargas temporales de imágenes y afirmaciones de identidad caducadas. También muestra las migraciones de cada despliegue | PA8 |
| Registros de error de servicios y Jobs | Lleva de la métrica al detalle: un pico de 5xx se explica con el registro del error, y con su `X-Request-ID` se sigue la petición por los demás servicios | PA13 |

**Qué se dejó fuera.** No se crearon métricas basadas en registros ni métricas personalizadas, porque Cloud
Monitoring las cobra; todas las del dashboard son métricas del sistema, gratuitas. El consumo del LLM (tokens y
cuota de Gemini) se consulta en la consola de Google AI Studio, y Firestore solo guarda las solicitudes de IA, que
ya se reflejan en las peticiones y la latencia de ai-service. Cuando ai-service pase a AWS (F7), sus métricas se
ven en CloudWatch y el dashboard mostrará solo el tráfico del backend hacia él.

---

## 5. Secuencia

La migración se ejecuta a mano desde Cloud Shell siguiendo el [manual de despliegue](manual-de-despliegue.md),
fase por fase. Cada fase tiene una condición de salida y no se pasa a la siguiente sin cumplirla. Los pasos que
generan costo se confirman antes de ejecutarse.

| Fase | Actividades | Responsable | Condición de salida y evidencia |
| --- | --- | --- | --- |
| **F0. Preparación** | Proyecto, facturación, presupuesto con alertas, APIs | Coordinación y Cloud | Presupuesto con 3 umbrales |
| **F1. Identidad, red y secretos** | 8 cuentas de servicio, VPC, acceso privado, Cloud NAT con IP fija, secretos y permisos | Cloud y Seguridad | Lista de cuentas y secretos (sin valores); IP de salida |
| **F2. Datos** | Cloud SQL, Firestore y buckets | Datos y backend | Cloud SQL sin IP pública; Firestore nativo |
| **F3. Imágenes** | Clonar la etiqueta; Cloud Build; Artifact Registry | Cloud | 6 imágenes con la etiqueta; hash del commit |
| **F4. Bases y migraciones** | Job `postgres-preparar`; Jobs de migraciones con el rol dueño | Datos y backend | 3 migraciones sin error; `max_connections = 100` |
| **F5. Servicios internos** | `catalogo`, `itinerary`, `ai` (en Cloud Run) | Cloud | Servicios listos; 404 desde internet |
| **F6. Entrada** | `backend` y `gateway`; URL en Google OAuth | Cloud y Seguridad | Página de inicio en HTTPS; IP de cliente correcta en los logs |
| **F7. ai en AWS** | ECR, federación de identidades, ECS Express, filtro de IP, clave del gateway; cambiar `AI_SERVICE_URL` | Cloud y Seguridad | ai responde solo desde la IP de Cloud NAT; escribe en Firestore sin claves |
| **F8. Datos y aceptación** | Datos de demostración; pruebas de aceptación (sección 7) | QA | Todas las pruebas obligatorias superadas |
| **F9. Operación** | Mantenimiento programado, disponibilidad y alerta, restauración, reversión, dashboard de operación | Cloud y QA | Alerta recibida en una caída simulada; restauración verificada |
| **F10. Práctica GKE** | Clúster Autopilot con la imagen del gateway expuesta por un balanceador, capturas, eliminación | Cloud | Capturas guardadas; clúster y balanceador eliminados |

**Puesta en servicio.** No hay usuarios reales que trasladar: la versión en la nube pasa a ser la oficial al
superar F8. El entorno local se mantiene intacto como respaldo hasta el cierre del proyecto.

> **Qué cambió respecto a la versión 1.0.** De 7 pasos sobre una VM (preparar VM, instalar runtime, variables,
> código, base, red y pruebas) a 11 fases sobre servicios gestionados. Desaparecen la instalación de software y la
> configuración de Nginx; aparecen las imágenes, los Jobs, la segunda nube y la operación. Cada fase tiene ahora
> comandos exactos en el manual.

---

## 6. Seguridad

### 6.1 Acceso administrativo

No hay servidores a los que entrar por SSH. La administración se hace con `gcloud` desde Cloud Shell, autenticado
con la cuenta de Google de quien ejecuta, y queda registrada en Cloud Audit Logs. Solo la función Cloud tiene el
rol de propietario del proyecto; el resto del equipo, acceso de lectura.

### 6.2 Red

| Elemento | Medida |
| --- | --- |
| Entrada desde internet | Solo el servicio `gateway`, por HTTPS |
| Microservicios y backend | *Ingress* interno: responden 404 desde internet |
| Base de datos | Cloud SQL solo con IP privada; TLS obligatorio |
| Reglas de firewall | La VPC no tiene reglas de entrada (no hay máquinas virtuales) |
| Salida | Por Cloud NAT con una IP fija, que es la única aceptada por ai-service en AWS |

### 6.3 Permisos

| Ámbito | Medida |
| --- | --- |
| Cuentas de servicio | Una por componente: solo sus secretos; bucket solo para catálogo y backend; Firestore solo para ai. Sin claves descargadas |
| AWS | Rol de ejecución y rol de la tarea separados; ai entra a Firestore por federación de identidades |
| Base de datos | Por servicio, un rol dueño (migraciones y datos) y un rol de aplicación que no puede crear, alterar ni borrar tablas; ningún rol entra en la base de otro servicio; cupos de conexiones y tiempos máximos de sentencia |
| Aplicación | Control por roles, titularidad y aislamiento entre empresas ya implementados; respuestas 404 uniformes ante recursos ajenos |
| Entre servicios | JWT HS256 con clave por servicio, ligado a la petición y de un solo uso |

### 6.4 Gestión de secretos

Los 23 secretos están en Secret Manager (y los de ai, en Parameter Store de AWS). Los generados (contraseñas de
la base, `APP_KEY`, secretos de firma) se crean con valores aleatorios que nadie ve; los demás se escriben
directamente en Cloud Shell sin mostrarse. Nunca se guardan en imágenes, en el repositorio ni en informes:
Newman y los logs no los imprimen.

### 6.5 HTTPS

Cloud Run entrega HTTPS con certificado gestionado y renovado por Google en la URL `*.run.app`; HTTP se redirige
a HTTPS. Las cookies de sesión se marcan como seguras. Un dominio propio es opcional.

### 6.6 Protección de credenciales y abuso

Modo de depuración desactivado; contraseñas de usuarios con bcrypt; límites por IP en el gateway (general,
autenticación, generación con IA y catálogo público); límite de generaciones de IA por usuario; contraseña de
las cuentas de demostración obligatoria y distinta de la de desarrollo; presupuesto con alertas.

> **Qué cambió respecto a la versión 1.0.** Desaparecen SSH por IAP, OS Login, las reglas `allow-web` y
> `allow-ssh-iap`, el `.env` con permisos 640 y Certbot. Se agregan Secret Manager, *ingress* interno, Cloud SQL
> sin IP pública, roles de base de datos separados, JWT entre servicios y la federación de identidades con AWS.

---

## 7. Pruebas de aceptación

QA registra cada prueba en la sección 10 con fecha, versión desplegada y evidencia. La migración se acepta cuando
se superan todas las obligatorias.

| # | Prueba | Criterio | Obligatoria |
| --- | --- | --- | --- |
| PA1 | Contratos de API con Newman, desde un Job en la VPC | 53 peticiones y 262 aserciones sin fallos | Sí |
| PA2 | Flujo completo en el navegador: iniciar sesión por rol, generar un itinerario con IA, aceptarlo y enviarlo a la empresa | Itinerario guardado, visible en el calendario de la empresa y aviso por correo | Sí |
| PA3 | HTTPS | Certificado válido; cookies `Secure` | Sí |
| PA4 | Aislamiento de red | Backend y microservicios responden 404 desde internet | Sí |
| PA5 | Secretos | Ningún secreto en variables de texto plano de los servicios ni en las imágenes | Sí |
| PA6 | Carga (k6, mismo escenario que en local) | Éxito > 99 % y p95 < 2 s en el sondeo del backend | Sí |
| PA7 | Escalado | Cloud Run sube instancias bajo carga sin errores de conexión a la base | Sí |
| PA8 | Mantenimiento | Cloud Scheduler ejecuta los 3 Jobs; resultado visible en los logs | Sí |
| PA9 | Monitoreo | Alerta recibida en una caída simulada del gateway | Sí |
| PA10 | Respaldo y restauración | Restaurar un respaldo de Cloud SQL en otra instancia; conteos de tablas iguales | Sí |
| PA11 | Reversión | Volver a la revisión anterior de un servicio en menos de 1 minuto | Sí |
| PA12 | Costo | Gasto real de la primera semana dentro de lo estimado (sección 9) | Sí |
| PA13 | Logs | Una petición se sigue en los servicios por su `X-Request-ID` | No |
| PA14 | IA entre nubes | Generar y aceptar una propuesta con ai en AWS; solicitud registrada en Firestore sin archivos de clave | Sí |
| PA15 | Aislamiento de fallos | Con ai detenido, el catálogo, los itinerarios y el inicio de sesión siguen funcionando y la generación devuelve un error controlado | Sí |
| PA16 | Filtro de red en AWS | La URL de ai rechaza peticiones que no vienen de la IP de Cloud NAT | Sí |
| PA17 | Roles de base de datos | El rol de aplicación no puede alterar ni borrar tablas | Sí |
| PA18 | Aislamiento entre empresas | Una empresa no ve ni modifica datos de otra (incluido en PA1) | Sí |

> **Qué cambió respecto a la versión 1.0.** Las 11 verificaciones manuales iniciales (inicio de sesión por rol,
> operaciones críticas, persistencia, carga de archivos y conectividad) quedan cubiertas por PA1, PA2, PA3 y PA4.
> Se agregan pruebas de carga, escalado, operación, segunda nube, roles de base de datos y aislamiento entre
> empresas. La prueba de reinicio de la VM ya no aplica: Cloud Run crea y destruye instancias continuamente y los
> datos viven en servicios gestionados.

---

## 8. Riesgos y reversión

### 8.1 Riesgos

| # | Riesgo | Prob. | Impacto | Mitigación |
| --- | --- | --- | --- | --- |
| R1 | Gasto mayor al previsto | Media | Alto | Presupuesto con alertas; escalado a cero; pausar Cloud SQL fuera de uso; eliminar GKE tras F10 |
| R2 | Conexiones a la base agotadas al escalar | Media | Alto | Presupuesto de conexiones (2.1) y límites de instancias por servicio |
| R3 | Arranque en frío degrada las mediciones | Alta | Medio | Arranque acelerado; `min-instances=1` durante mediciones y demostraciones |
| R4 | Cuota o costo de las APIs de LLM | Media | Medio | Motor determinista de respaldo; límite de generaciones por usuario; proveedor de respaldo |
| R5 | La comunicación interna no se considera interna | Media | Alto | Se comprueba en F5 (404 desde internet, servicio accesible desde el backend) |
| R6 | Límites por IP sin efecto por IP de cliente mal leída | Media | Medio | Verificación en F6 con los logs del gateway (C12) |
| R7 | Datos de demostración inconsistentes entre servicios | Baja | Medio | Orden obligatorio; Newman lo detecta |
| R8 | Montaje de Cloud Storage lento o sin permisos para el usuario del contenedor | Media | Alto | Bucket en la misma región; dueño del montaje igual al usuario de Apache; prueba en F5 y F8 |
| R9 | Exposición de secretos | Baja | Alto | Secret Manager; valores generados sin mostrarse; verificación PA5 |
| R10 | Instancia pequeña de Cloud SQL sin SLA | Alta | Bajo en demostración | Aceptado; producción usaría núcleo dedicado y alta disponibilidad |
| R11 | Fallo de conectividad entre GCP y AWS | Baja | Medio | La generación con IA se degrada y el resto sigue (PA15); reversión de ai a Cloud Run |
| R12 | Consumo de créditos de AWS por costos fijos | Media | Medio | AWS Budgets; eliminar el servicio cuando no se use |
| R13 | El límite del gateway frena a ai | Baja | Medio | Cabecera con secreto compartido (C25), ya probada en local |
| R14 | Operación dividida en dos nubes | Alta | Bajo | `X-Request-ID` común; procedimientos en el manual |
| R15 | Permisos insuficientes del rol de aplicación en alguna operación | Baja | Alto | Probado en local con el sistema completo y Newman (53/262 sin fallos); los logs de PostgreSQL lo mostrarían |
| R16 | Error al ejecutar a mano un comando del manual | Media | Medio | Fases cortas con verificación; los comandos crean recursos con nombres fijos (repetirlos falla en lugar de duplicar) |

### 8.2 Respaldo previo

No hay datos reales que respaldar antes de migrar: la nube se carga con datos de demostración y el entorno local
completo se conserva sin cambios. Desde F2, Cloud SQL hace un respaldo diario con recuperación a un punto en el
tiempo, y cada despliegue de Cloud Run conserva la revisión anterior.

### 8.3 Reversión

| Situación | Cómo se revierte |
| --- | --- |
| Versión defectuosa de un servicio | Enviar el 100 % del tráfico a la revisión anterior (inmediato) |
| Migración de base defectuosa | Recuperación a un punto en el tiempo de Cloud SQL, o `migrate:rollback` en el Job de tareas |
| Configuración de red incorrecta | F1–F6 no tienen usuarios: se corrige y se repite la fase |
| Fallo general en la nube | El entorno local (`docker compose` y `k8s/`) sigue intacto y es el respaldo hasta el cierre |
| Gasto descontrolado | Cerrar el gateway a internet, pausar Cloud SQL y eliminar recursos en orden inverso |
| Fallo de ai en AWS | Volver a usar ai en Cloud Run (desplegado en F5) cambiando `AI_SERVICE_URL` del backend |
| Exposición de un secreto | Crear una versión nueva del secreto, desplegar los servicios afectados y deshabilitar la anterior |

**Procedimiento:** Coordinación decide revertir si falla una prueba obligatoria que no se puede corregir a tiempo,
se detecta pérdida de datos o se expone una credencial. Se retira el tráfico (gateway interno), se aplica la
reversión de la tabla, se verifican inicio de sesión, conteos y el flujo del turista antes de reabrir el acceso, y
se registra la causa en la sección 10.

> **Qué cambió respecto a la versión 1.0.** Desaparecen los riesgos propios de la VM (PHP 8.4 fuera del
> repositorio oficial, extensiones, memoria de la e2-small, configuración de Nginx). Aparecen los de servicios
> gestionados, conexiones, segunda nube y ejecución manual. La reversión deja de depender de instantáneas del
> disco y pasa a revisiones de Cloud Run y recuperación de Cloud SQL.

---

## 9. Costos

Precios de lista en USD para `us-central1` y `us-east-1`, consultados del 7 al 12/12/2026 en las páginas
oficiales (fuentes al final). ai-service se despliega finalmente en `us-east-2` (Ohio), con los mismos precios de
Fargate y del balanceador que `us-east-1`. Para comparar con la versión inicial se usa el mismo tipo de cambio:
**S/ 3,43 por dólar**. Son estimaciones sin impuestos; se contrastan con el gasto real en PA12. Las cuentas
nuevas de GCP y AWS reciben créditos que pueden cubrir el proyecto.

### 9.1 Recursos que generan costo

| Recurso | Qué genera el costo | Continuo (730 h) | Académico (≈ 60 h) |
| --- | --- | ---: | ---: |
| Cloud SQL `db-g1-small` + 10 GB SSD + respaldos | Horas encendida y disco | ≈ 28 USD | ≈ 4 USD (pausada fuera de uso) |
| Cloud Run (servicios y Jobs) | Uso de CPU y memoria por petición | ≈ 0–5 USD (nivel gratuito) | ≈ 0 USD |
| Cloud NAT + IP estática | Puerta de enlace, IP y tráfico | ≈ 4–6 USD | ≈ 4 USD (la IP se cobra aunque no se use) |
| Artifact Registry | ≈ 3 GB de imágenes | < 0,5 USD | < 0,5 USD |
| Secret Manager | ≈ 23 versiones activas (6 gratis) | ≈ 1 USD | ≈ 1 USD |
| Cloud Build, Scheduler, Firestore, Cloud Storage, Logging, Monitoring | Dentro de sus niveles gratuitos | 0 USD | 0 USD |
| **Subtotal GCP** | | **≈ 33–41 USD** | **≈ 9–10 USD** |
| ai-service en AWS (Fargate, balanceador, IP, ECR, CloudWatch) | Horas encendido | ≈ 45–50 USD | ≈ 5 USD (creado solo para pruebas y demostración) |
| **Total mensual** | | **≈ 78–91 USD (S/ 268–312)** | **≈ 14–15 USD (S/ 48–52)** |

Las llamadas a Gemini y OpenAI se facturan aparte por uso de tokens y el límite por usuario las acota.

### 9.2 Práctica de GKE (temporal)

Prueba puntual en un clúster Autopilot (2 pods del gateway y un balanceador): menos de 1 USD si se elimina dentro
de la hora. La tarifa de gestión del clúster la cubre el crédito gratuito mensual de GKE.

### 9.3 Producción pequeña (referencia)

Cloud SQL con núcleo dedicado en alta disponibilidad (≈ 100 USD), `min-instances=1` en gateway y backend y más
tráfico: **≈ 130–180 USD/mes** en GCP, sin contar las APIs de LLM.

### 9.4 Gasto real (PA12, 22/12/2026)

Consultado en la consola de facturación de GCP (informe por servicio del proyecto `tourismcloud-ia`, periodo de
cargo del 16 al 22/12/2026) y en AWS (saldo de créditos con `aws freetier get-account-plan-state`).

| Servicio | GCP (S/) | USD |
| --- | ---: | ---: |
| Cloud SQL | 4,73 | 1,38 |
| Cloud Run (servicios, Jobs y las pruebas de carga PA6 y PA7) | 2,40 | 0,70 |
| Networking (Cloud NAT e IP estática) | 2,28 | 0,66 |
| Kubernetes Engine (práctica de GKE) | 0,22 | 0,06 |
| Artifact Registry | 0,13 | 0,04 |
| Cloud Storage y Cloud Monitoring | 0,04 | 0,01 |
| Secret Manager y Compute Engine | 0,00 | 0,00 |
| **Total GCP** | **9,81** | **2,86** |
| **AWS** (ai-service en ECS Express, del 20 al 22/12) | 3,59 | **1,05** |
| **Total de la semana** | **13,40** | **3,91** |

- **Lo que se pagó: 0.** Los créditos cubren todo. En GCP quedan S/ 1.034,51 de S/ 1.041,83 (el saldo baja algo
  menos que el informe porque se actualiza con retraso); en AWS quedan 118,95 de 120 USD, con vencimiento el
  21/06/2027.
- **Dentro de lo estimado.** El escenario académico preveía unos 14–15 USD al mes; una semana de uso intensivo
  (despliegue, pruebas de carga, GKE, evaluación de la IA y la prueba multinube) costó 3,91 USD. El reparto
  coincide con la sección 9.1: Cloud SQL es lo que más pesa, seguido de la red.
- **AWS sin desglose.** Cost Explorer muestra el neto después de los créditos (−0,00 USD con 16 servicios), así que
  el gasto de AWS se toma del consumo de créditos. Con el servicio detenido en 0/0, el balanceador y su IP siguen
  cobrando unos 0,5 USD al día: por eso se elimina al cerrar la etapa multinube.

> **Qué cambió respecto a la versión 1.0.** El plan inicial estimaba S/ 86,20 al mes en uso continuo y S/ 42,54
> en el escenario académico, con una sola VM en Santiago. El plan final cuesta más en uso continuo (≈ S/ 268–312)
> porque suma Cloud SQL gestionado, Cloud NAT y una segunda nube, pero menos en el escenario académico
> (≈ S/ 48–52), porque Cloud Run escala a cero, Cloud SQL se pausa y ai-service en AWS solo existe mientras se usa.
> En ambos planes, el recurso fijo que más pesa cuando no hay uso es una IP estática.

---

## 10. Registro de ejecución

Se completa durante la migración: fecha de cada fase, resultado, desviaciones respecto al plan y gasto acumulado.

| Fase | Fecha | Resultado | Desviaciones |
| --- | --- | --- | --- |
| Preparación local | 16/12/2026 | Cambios de código C9, C20, C21, C22 y C25 en la versión `3.0.0-alpha.10`. Probado en local: preparación de la base con un administrador sin superusuario (como en Cloud SQL), migraciones y datos con el rol dueño, servicios en modo `production` con el rol de aplicación y Newman con 53 peticiones y 262 aserciones sin fallos; exención del gateway con la clave correcta y límite con una clave incorrecta | Los datos de itinerarios se cargan después de desplegar el catálogo (F8), porque el seeder consulta el catálogo en vivo |
| F0 | 18/12/2026 | Proyecto `tourismcloud-ia` (sin organización) con facturación activa; presupuesto mensual con alertas al 50, 90 y 100 % del gasto real, sin descontar créditos promocionales; 12 APIs habilitadas | Ninguna |
| F1 | 18/12/2026 | 8 cuentas de servicio; `tc-ai-service` con `roles/datastore.user`. Red `tourismcloud-red` con subred `10.10.0.0/24` y acceso privado a Google, conexión privada para Cloud SQL, Cloud NAT con IP de salida `136.64.158.117`. 22 secretos en Secret Manager con acceso por cuenta de servicio; la clave de OpenAI queda pendiente (opcional) | La cuenta de ai se llama `tc-ai-service` porque el ID exige al menos 6 caracteres. La creación de cuentas tiene un límite por minuto: se espera entre una y otra. La conexión privada falló al primer intento en el proyecto recién creado y funcionó al repetirla minutos después. Manual corregido en los tres puntos |
| F2 | 18/12/2026 | Cloud SQL `tourismcloud-sql` (PostgreSQL 16, `db-g1-small`, zona `us-central1-f`) en estado RUNNABLE, sin IP pública, IP privada `10.189.48.3`, TLS obligatorio, respaldo diario y recuperación a un punto en el tiempo. Firestore nativo en `us-central1` con TTL sobre `afirmaciones_usadas.expira_en`. Buckets `tourismcloud-ia-catalogo` y `tourismcloud-ia-backend` con acceso solo para su cuenta de servicio | Ninguna |
| F3 | 18/12/2026 | Commit `44ae98600bd7a2aed0273d5b4a555a9716b86203` (etiqueta `v3.0.0-alpha.10`) clonado en Cloud Shell; repositorio `tourismcloud` en Artifact Registry; Cloud Build construyó las 6 imágenes (backend, catalogo-service, itinerary-service, ai-service, gateway y postgres-preparar) con esa etiqueta | Ninguna |
| F4 | 18/12/2026 | 9 archivos de variables de entorno generados en Cloud Shell. El Job `postgres-preparar` creó las 3 bases, los 6 roles (dueño y aplicación por servicio) y confirmó `max_connections = 100`. Jobs `backend-tareas`, `catalogo-tareas` e `itinerary-tareas` (rol dueño; el del backend con su bucket montado) ejecutaron todas las migraciones con éxito | En el manual: clave `SESSION_DRIVER` duplicada en `backend.yaml` (se filtra la común), `tail -n` con varios archivos y límite de 300 líneas al leer registros de los Jobs, porque psql y las migraciones imprimen muchas líneas; columna de la lista de ejecuciones corregida a `metadata.name` |
| F5 | 18/12/2026 | Servicios `catalogo` (con su bucket montado), `itinerary` y `ai` desplegados en Cloud Run con *ingress* interno, rol de aplicación de base de datos y 0 instancias mínimas; los 3 en estado True y con respuesta 404 desde internet. `ai` queda sin clave de OpenAI hasta registrarla | Ninguna |
| F6 | 18/12/2026 | `backend` (interno, rol de aplicación, bucket montado y 11 secretos, entre ellos los opcionales de Google y correo) y `gateway` (público, HTTPS gestionado) desplegados. URL pública `https://gateway-848160856454.us-central1.run.app`: salud `ok`, inicio 200, backend 404 desde internet. El gateway registra la IP pública real del cliente, no una 169.254.x.x (riesgo R6 descartado) | El gateway se desplegó con 512 MiB y no con 256 MiB: la segunda generación de Cloud Run no admite menos memoria. Las credenciales de Google venían del proyecto de un compañero: se reemplazaron por un cliente OAuth y una clave de Maps propios de `tourismcloud-ia` (clave restringida a la URL pública y a Maps JavaScript, Places y Routes; nueva versión de los 3 secretos y revisión `backend-credenciales-propias`). Inicio de sesión con Google y mapas probados; versiones anteriores desactivadas. La app OAuth queda en modo Prueba: publicarla exige política de privacidad en un dominio propio, y `*.run.app` no se puede autorizar |
| F6.2 | 19/12/2026 | Dominio propio `tourismai.cloud` (registrado en OVH): verificado en Google Search Console con un registro TXT y asignado al gateway junto con `www.tourismai.cloud` (asignación de dominios de Cloud Run, sin costo). Certificados gestionados emitidos en alrededor de 1 h. URL pública de la aplicación cambiada a `https://tourismai.cloud` en backend, catálogo, Jobs, clave de Maps y cliente OAuth. Verificado: salud `ok`; `/login` HTTP/2 200 con cookies `secure`; `www` 200; enlaces con el dominio nuevo; el gateway registra la IP real del cliente; inicio de sesión con cuentas demo y con Google y mapas funcionando en el navegador; Newman 53 peticiones y 262 aserciones sin fallos (promedio 131 ms) | Fase no prevista en el plan: se añadió al tener el grupo un dominio propio. En OVH hubo que borrar todas las filas por defecto de `www`, incluido el `TXT "3|welcome"`, antes de crear el CNAME. La dirección `run.app` sigue activa y la comprobación de disponibilidad continúa sobre ella |
| F6.3 | 19/12/2026 | Backend `v3.0.0-alpha.13` (commit `749c77b`) con la política de privacidad pública en `/privacidad`, enlazada desde el pie de página y las pantallas de acceso. Solo se construyó y desplegó la imagen del backend (Cloud Build, 2 min; revisión `backend-00004-p7r`, más los Jobs `backend-tareas` y `backend-mantenimiento`); los demás servicios siguen en `v3.0.0-alpha.10`. `/privacidad` responde 200 y `/api/version` devuelve `3.0.0-alpha.13`. App OAuth publicada «En producción», con página principal, política y dominio autorizado `tourismai.cloud`; inicio de sesión con Google probado con una cuenta fuera de la lista de usuarios de prueba | Fase no prevista en el plan: la habilitó el dominio propio (F6.2). El pie de página dejó de mostrar «Proyecto académico» |
| F6.4 | 19/12/2026 | Backend `v3.0.0-alpha.17` (revisión `backend-00005-gzv`): migraciones `add_ruc_y_plan_to_organizaciones` y `add_suscripcion_mercadopago_to_organizaciones` aplicadas; `EmpresaSeeder` completó el RUC, el WhatsApp y el correo de Antonella Tours. Secretos `mercadopago-access-token` y `mercadopago-webhook-secret` (solo el backend los lee). La empresa en Gratis: portal sin logo ni color propios y formulario de «Mi empresa» bloqueado. La suscripción se crea en Mercado Pago (S/99, PEN) y redirige a su página de pago. Todos los pagos con tarjeta de prueba fueron rechazados por el antifraude de Mercado Pago (`cc_rejected_high_risk`): vendedor de prueba con credenciales de producción, credenciales de prueba de la cuenta real (vendedor `TESTUSER…`, `site_id` MPE), dos compradores de prueba, otro navegador y celular con datos móviles | El vendedor de prueba no tiene credenciales de prueba propias: se usaron las de una aplicación de la cuenta real, que crean su propio vendedor de prueba. El correo genérico `test@testuser.com` no se acepta en suscripciones |
| F6.5 | 19/12/2026 | Backend y gateway `v3.0.0-alpha.18` (commit `01e8b78`; revisiones `backend-00007-jhq` y `gateway-00002-qrf`). La simulación de avisos del panel de Mercado Pago pasó de 401 a 503: la firma se verifica y el backend pide reintentar porque la suscripción simulada no existe. Salud 200 y el portal sin cambios | Fase no prevista: el gateway reemplazaba `X-Request-ID`, que Mercado Pago usa en su firma; ahora reenvía el original en `X-Request-ID-Cliente`. Se agregó el comando de respaldo `planes:activar-pro` (`v3.0.0-alpha.19`) para la demostración |
| F6.7 | 19/12/2026 | Backend `v3.0.0-alpha.20` (commit `709fffe`; revisión `backend-00008-ctd`; Jobs `backend-tareas` y `backend-mantenimiento` en la misma imagen). Migración `add_plan_ia_to_usuarios` aplicada (`DONE`, confirmada con `migrate:status`). `/api/version` responde `3.0.0-alpha.20` y `/mi-plan` sin sesión redirige al inicio de sesión (302). Incluye el comando de respaldo de `v3.0.0-alpha.19` | La función `registros` del manual devolvía las entradas más antiguas de la última hora (`--order=asc` con `--limit`), por eso la búsqueda de la migración salió vacía: ahora pide las más recientes y las ordena con `tac` |
| F6.8 | 19/12/2026 | Backend `v3.0.0-alpha.21` (commit `4d69198`; revisión `backend-00009-5zm`; Jobs en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.21`. En «Mi plan» del turista aparece el precio de referencia en dólares junto al de soles | La tasa del BCRP respondió `stale: true` (última disponible: 3.474 del 17/12/2026, dentro de los 7 días aceptados): el BCRP no entregó una tasa nueva ese sábado por la noche. La página muestra la fecha de la tasa usada |
| F6.6 | 20/12/2026 | Tercer intento de pago con un comprador de prueba nuevo: plan de la empresa (operación 196466888522, S/99) y plan del turista (S/9.90), con la Mastercard guardada y con una Visa nueva con titular APRO. Todos rechazados (`cc_rejected_high_risk`). Respaldo ejecutado con `planes:activar-pro` (ejecuciones `backend-tareas-lhl9k` y `backend-tareas-pgghr`): Turista Demo y Antonella Tours en Pro hasta el 19/01/2027, comprobado en «Mi plan» y «Mi empresa». Con USD elegido en el selector de moneda, los precios de los planes siguen en soles (pendiente de F6.8, superado) | La consola del checkout muestra la causa: el antifraude pide un desafío de verificación de identidad (`currentStep: "challenge"`) que el entorno de prueba no ofrece (`hasChallengeUrl: false`), y el pago se rechaza antes de llegar a la plataforma. La demostración usa el respaldo; el flujo de suscripción, la página de pago y la firma de los avisos sí quedaron verificados (F6.4 y F6.5) |
| F6.9 | 20/12/2026 | Backend y ai-service `v3.0.0-alpha.23` (commit `15d00ac`; build de 1 min 48 s; revisiones `backend-00010-k92` y `ai-00003-wkj`; Jobs del backend en la misma imagen), sin migraciones. El servicio `ai` recibió `GEMINI_MODEL=gemini-3.6-flash` y `GEMINI_MODELOS_AUTORIZADOS`. `/api/version` responde `3.0.0-alpha.23`. Al generar aparece el aviso «Generando tu itinerario…» y, con fechas sin año, el mensaje pide incluir el año | La imagen de ai-service incluye la federación por variable de `v3.0.0-alpha.22`; la misma imagen se copiará a ECR en F7.4 |
| F6.10 | 20/12/2026 | Backend e itinerary-service `v3.0.0-alpha.24` (commit `9da2f42`; build de 1 min 34 s; revisiones `backend-00011-tg6` e `itinerary-00002-p2c`; Jobs del backend en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.24`. Como turista, el viaje atendido en PA2 muestra «Atendido por la agencia» sin el botón «Retirar envío» | Lo detectó PA2: el turista podía retirar un viaje ya atendido, lo que borraba la atención y lo quitaba del calendario de la agencia sin aviso. Ahora itinerary-service rechaza ese retiro (422) |
| F6.11 | 20/12/2026 | catalogo-service, backend y gateway `v3.0.0-alpha.25` (commit `63ae7b4`; build de 1 min 43 s; revisiones `catalogo-00003-f5j`, `backend-00012-2n4` y `gateway-00003-c9r`; Jobs del catálogo y del backend en la misma imagen). Migración `add_imagen_portada_to_destinos` en `DONE` (ejecución `catalogo-tareas-n4zm6`). `/api/version` responde `3.0.0-alpha.25`, `/gateway/salud` 200 y `/storage/destinos/portadas/no-existe.png` 404 desde el catálogo. Como administrador de Antonella Tours se subió la portada de un destino y se ve en su tarjeta del portal; el botón de la portada dice «Explorar atractivos» | Se detectó al cargar las imágenes de Antonella Tours: los destinos no tenían portada propia y la foto de la tarjeta estaba fija en el código (solo Arequipa y Puno). Las portadas quedan en el bucket del catálogo |
| F6.12 | 21/12/2026 | catalogo-service y backend `v3.0.0-alpha.27` (commit `d44ccda`; build de 1 min 45 s; revisiones `catalogo-00004-6ph` y `backend-00015-nm8`; Jobs del catálogo y del backend en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.27`. Como administrador de la empresa se volvió a subir la portada de 2,2 MB que antes fallaba: se guardó y se ve en la tarjeta del destino | Se detectó al subir la portada de un destino con una imagen de 2,2 MB: PHP la descartaba por el límite de serie de 2 MB y la pantalla mostraba `validation.uploaded`. Ahora el límite es 5 MB por archivo y 10 MB por petición, igual que el gateway |
| F6.13 | 21/12/2026 | ai-service `v3.0.0-alpha.28` (commit `a4af8ed`; build de 1 min 14 s; revisión `ai-00004-xfk`), sin migraciones. La revisión usa la imagen `ai-service:v3.0.0-alpha.28` con `APP_VERSION=3.0.0-alpha.28`, y `/gateway/salud` responde 200 | Lo detectó E7 del protocolo de evaluación de la IA: con OpenAI de respaldo sin modelo, un fallo pasajero de Gemini terminaba en 503 en lugar de la propuesta determinista, y las indicaciones llegaban a Gemini con correos y teléfonos. La imagen de AWS sigue en `v3.0.0-alpha.26` |
| F6.14 | 22/12/2026 | Backend `v3.0.0-alpha.29` (commit `ca2da03`; revisión `backend-00016-l79`; Jobs `backend-tareas` y `backend-mantenimiento` en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.29` y `/privacidad` muestra «Mercado Pago: procesa el pago de las suscripciones». Como administrador de una empresa, el selector de operadores de un destino solo muestra cuentas activas | Cierra los últimos ajustes de los requerimientos: RF-D04 (el operador asignado debe estar activo) y la brecha B5 de la política de retención. RF-U08 ya estaba implementado; solo se corrigió su documentación |
| F6.15 | 22/12/2026 | Backend `v3.0.0-alpha.30` (commit `bccecfd`; build de 1 min 23 s; revisión `backend-00017-654`; Jobs `backend-tareas` y `backend-mantenimiento` en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.30`. Como `plataforma@tourismcloud.test`, la cabecera muestra «Admin. de plataforma». Con la cuenta de Valeria desactivada y la sesión abierta: el favorito se rechaza con el mensaje genérico «No pudimos guardar el cambio», y la reseña vuelve a la página del lugar, pero esa página responde 403 porque el botón «Agregar a mi itinerario» consulta itinerary-service con la cuenta desactivada (se corrige en `v3.0.0-alpha.31`) | Lo detectó la verificación manual de RF-U08 en la nube: una cuenta desactivada que intentaba valorar veía un 403 con el texto «Se requiere un operador turístico activo.», y la cabecera del administrador de la plataforma mostraba la clave `ui.role_administrador_plataforma` |
| F6.16 | 22/12/2026 | Backend `v3.0.0-alpha.31` (commit `1b3cb43`; build de 1 min 48 s; revisión `backend-00018-ntd`; Jobs `backend-tareas` y `backend-mantenimiento` en la misma imagen), sin migraciones. `/api/version` responde `3.0.0-alpha.31`. Con la cuenta de Valeria desactivada y la sesión abierta, la página del atractivo se muestra; el favorito responde «Tu cuenta está desactivada, así que no puedes guardar favoritos.» y la reseña vuelve a la página con el aviso «Tu cuenta está desactivada, así que no puedes publicar ni eliminar reseñas…». | Completa F6.15: el 403 de la página del lugar venía del botón «Agregar a mi itinerario», que consultaba itinerary-service con la cuenta desactivada |
| F6.17 | 22/12/2026 | ai-service `v3.0.0-alpha.32` (commit `6e3004a`; build de 1 min 9 s; revisión `ai-00005-wxn`), sin migraciones. La revisión usa la imagen `ai-service:v3.0.0-alpha.32` con `APP_VERSION=3.0.0-alpha.32`, y `/gateway/salud` responde 200. Con las indicaciones «No queremos visitar más de tres atractivos por día» y 5 días (20 al 24/01/2027), el historial registró `max_visitas_por_dia = 3` y la propuesta repartió 8 visitas en 1, 1, 2, 2 y 2 por día (dos actividades y seis atractivos), sin el aviso de tope porque no dejó visitas fuera. Tokens de esa generación (Gemini 3.6 Flash, 20,0 s): interpretación 457 de entrada, 333 de salida y 1 105 de razonamiento; explicación 825, 512 y 1 545; en total 1 282, 845 y 2 650. Con el razonamiento facturado como salida, cuesta ≈ 0,014 USD con la tarifa de lanzamiento (hasta el 31/12/2026) y ≈ 0,028 USD con la estándar (desde el 01/01/2027) | Lo detectó una prueba de costo de la IA: con la misma indicación, ai-service `v3.0.0-alpha.28` puso 4 atractivos en el día 3 y 1 en los demás, porque el tope quedaba como texto en las preferencias y el optimizador repartía solo por minutos. El razonamiento es el 76 % de los tokens de salida facturados; bajar el nivel de razonamiento de Gemini reduciría el costo y la espera (mejora futura). La medición es de una sola generación, la del caso con más indicaciones |
| F7.1 a F7.4 | 20/12/2026 | Cuenta de AWS con el registro nuevo por proyectos: proyecto «TourismCloud» (cuenta `775466871721`, región asignada `us-east-2`), plan Free con 120 USD de créditos (vence el 21/06/2027) y presupuesto de aviso de 10 USD. Roles `tc-ai-tarea` (sin permisos de AWS, solo identidad para la federación) y `tc-ai-ejecucion` (lectura de ECR, registros y los parámetros `/tourismcloud/ai/*`). Pool `aws-tourismcloud` y proveedor `aws-ai` en GCP, con la condición sobre el rol `tc-ai-tarea` y el permiso `workloadIdentityUser` sobre `tc-ai-service`. Imagen `v3.0.0-alpha.23` copiada a ECR con el mismo digest que en Artifact Registry (`sha256:51c6a0f0…542aa`) | Región `us-east-2` en lugar de `us-east-1`: la asigna AWS al proyecto. CloudShell de AWS arranca en `us-east-1`; el manual exporta la región en cada sesión. El permiso de la federación falló con `PERMISSION_DENIED` hasta que IAM reconoció el pool (repetido al minuto; el manual espera 60 s). La copia a ECR desde Cloud Shell de GCP falló: la contraseña de ECR supera los 4.095 caracteres que admite una línea del terminal y la conexión a ECR fue rechazada; se hizo desde CloudShell de AWS con un token temporal de GCP |
| F7.5 a F7.7 | 20/12/2026 | 5 parámetros en Parameter Store (4 `SecureString` con la misma longitud que en Secret Manager y la federación como `String`). Servicio `ai-service-f7cf` en ECS Express Mode (0,5 vCPU, 1 GB, escalado 1/1): tarea estable a los 40 s de arrancar, `/up` 200 en el balanceador. A los pocos segundos de publicarse la URL llegaron bots que buscaban `/.env`, `/.git/config`, `/server-status` y similares (404 o 403). F7.6: grupo `sg-0f95bc853a2194f94` con una sola regla, HTTPS desde `136.64.158.117/32` (quitadas 443 y 80 de IPv4 e IPv6); PA16 `000` desde Cloud Shell de GCP y desde CloudShell de AWS. F7.7: gateway `gateway-00004-r8l` con la clave de servicio y backend `backend-00013-8cz` con `AI_SERVICE_URL` en AWS | La consola de ECS no cargó en Opera (bloqueador de anuncios); sí en Chrome. En Express la definición de tarea y la red no están en el servicio: se leen de la tarea en ejecución. El filtro se aplicó por CLI y se mantuvo tras actualizar la imagen |
| F7.8 | 20/12/2026 | La primera generación respondió 503 en 0,47 s: ai-service recibía la petición pero no obtenía el token de Firestore, que necesita antes de atenderla (registro de afirmaciones). Una tarea de diagnóstico con la misma imagen, roles y red mostró `iamcredentials … 403 «Request had insufficient authentication scopes»`: `google/auth` pide el token federado con el alcance recibido (`datastore`) y la suplantación de la cuenta exige `cloud-platform`. Corregido en `v3.0.0-alpha.26` (commit `489863f`, imagen `sha256:5ac3bdb0…dd4f`); con ella el diagnóstico respondió `DIAG token OK` | La federación nunca se había ejecutado de verdad: en local se usa el emulador de Firestore y en Cloud Run la cuenta del servicio. La prueba nueva simula el intercambio STS → `iamcredentials`. ai-service no registra el motivo del 503 de identidad; el manual documenta el diagnóstico |
| F7.8 | 20/12/2026 | PA14: un turista generó un itinerario con Gemini (`POST …/generar` 201 en 22 s en AWS), lo aceptó y la solicitud quedó en Firestore (`solicitudes_ia/7e6932d2…`) sin archivos de clave. ai consultó el catálogo por el gateway 10 veces desde la IP de la tarea (`18.216.182.112`), todas 200 y sin 429; el catálogo respondió en 61 a 155 ms. PA15: con el escalado en 0/0, la generación devolvió un 503 controlado y el resto de la app siguió funcionando; restaurado a 1/1. PA13: el identificador `fcab8ce0…` aparece en gateway, backend, catálogo e itinerary (GCP) y en ai-service (AWS). Latencia (mediana de 10, sin la primera): `/up` desde la VPC a ai en AWS 71 ms (TCP 20 ms) frente a 42 ms (TCP 2 ms) en Cloud Run, +29 ms por llamada; de AWS al gateway 68 ms (TCP 10 ms). El tramo entre nubes suma ≈0,35 a 0,5 s a una generación de 22 s (1,5 a 2,3 %) | PA13: las consultas de ai al catálogo no conservan el identificador, porque el gateway público asigna uno nuevo a cada petición externa; se correlacionan por IP y hora. Se aceptó así: al volver ai a Cloud Run llama al catálogo por la red interna. PA15: el backend responde con una página de error completa en lugar de un aviso en el formulario (mejora posible). La primera conexión del Job de medición a AWS tardó 51,8 s (red de salida del Job aún sin preparar); no afecta al backend, que ya está en marcha y corta a los 3 s |
| F7.9 | 21/12/2026 | Backend de vuelta al ai de Cloud Run (`backend-00014-v4g`). ai-service en AWS detenido con el escalado en 0/0: el balanceador, la URL y el filtro se conservan para reanudar en unos 2 minutos. GCP pausado: Cloud SQL `STOPPED` y las 3 tareas de mantenimiento en `PAUSED`. Costo real de AWS: 1,05 USD de créditos hasta el 22/12 (PA12, sección 9.4) | Se detuvo en lugar de borrar para poder retomar la configuración multinube; el balanceador sigue cobrando (≈0,8 a 0,9 USD por día de créditos) hasta borrar el servicio al terminar |
| F7.10 | 22/12/2026 | Imagen de ai-service en AWS actualizada a `v3.0.0-alpha.28`: copiada a ECR desde CloudShell de AWS con un token temporal de GCP, con el mismo digest que en Artifact Registry (`sha256:31a4e527…175ee`); `alpha.23` y `alpha.26` se conservan en ECR. En Express mode → Update se cambiaron solo la imagen y `APP_VERSION`. Prueba con el escalado en 1/1: servicio estable (`1 1`) con la definición `default-ai-service-f7cf:3` y la imagen `…/ai-service:v3.0.0-alpha.28`, con `APP_VERSION=3.0.0-alpha.28` en esa definición; la tarea se detuvo por el escalado a 0 (`Scaling activity initiated by …`). El filtro del balanceador sigue con una sola regla, `tcp 443 136.64.158.117/32`. Servicio de vuelta en 0/0 | Deja AWS con las correcciones de E7 (respaldo determinista y protección de datos personales) para la exposición del 24/12/2026. En Express el servicio no informa su definición de tarea (`None`); la imagen se leyó de la tarea detenida (manual, F7.5) |
| F7.11 | 22/12/2026 | Imagen de ai-service en AWS actualizada a `v3.0.0-alpha.32`: copiada a ECR desde CloudShell de AWS con un token temporal de GCP, con el mismo digest que en Artifact Registry (`sha256:59867216…deb7b9`); `alpha.23`, `alpha.26` y `alpha.28` se conservan en ECR. En Express mode → Update se cambiaron solo la imagen y `APP_VERSION`: definición `default-ai-service-f7cf:4` con `…/ai-service:v3.0.0-alpha.32` y `APP_VERSION=3.0.0-alpha.32`, despliegue `ecs-svc/7544…` en `COMPLETED`. Prueba con el escalado en 1/1: servicio estable (`1 1`) y la tarea detenida por el escalado a 0 con la definición `:4` y la imagen `alpha.32`. El filtro del balanceador sigue con una sola regla, `tcp 443 136.64.158.117/32`. Servicio de vuelta en 0/0 | Lleva a AWS el máximo de visitas por día y el registro de tokens (F6.17) para la exposición del 24/12/2026: las dos nubes quedan en la misma versión de ai-service. La primera prueba de arranque se hizo antes de que el Update quedara guardado y usó todavía la definición `:3` (`alpha.28`, mismo despliegue que F7.10); se repitió al confirmar la definición `:4`. El manual (F7.5) comprueba ahora la definición y el despliegue antes de escalar |
| F8 | 19/12/2026 | Datos de demostración cargados con los Jobs `*-tareas` en orden backend → catálogo → itinerarios. PA1: Job `pruebas-api` (Newman 6.1.3 dentro de la VPC, colección de `v3.0.0-alpha.10`); la segunda ejecución pasó 53 peticiones y 262 aserciones sin fallos, respuesta promedio 146 ms (máx. 1162 ms) y 9,6 s en total, el mismo resultado que en local. La primera ejecución falló 5 aserciones por arranque en frío (respuestas de 4,3 a 11,7 s). PA3: `/login` responde HTTP/2 200 con cookies `secure` y `samesite=lax` (la de sesión además `httponly`), y `http://` redirige con 302 a `https://`. PA4: backend, catalogo, itinerary y ai responden 404 desde internet. PA5: ninguna variable en texto plano contiene claves ni contraseñas; todas llegan desde Secret Manager. PA17: el Job `postgres-verificar`, conectado como `catalogo_app`, recibió `ERROR: must be owner of table destinos` al intentar borrar una tabla. Se acepta el arranque en frío (0 instancias mínimas, sin costo en reposo): la primera visita tras unos 15 min sin tráfico tarda de 5 a 12 s; antes de una demostración se despierta el sistema navegando un minuto | El seeder de itinerarios falló en el primer intento: el arranque en frío del catálogo superó los 5 s del cliente; el reintento pasó y el manual ahora reintenta. Newman 6 no acepta `--no-color` (se usa `--color off`), y su resumen se lee desde el final de los registros de cada ejecución |
| F8 | 20/12/2026 | PA1 repetida con la colección de `v3.0.0-alpha.22` contra el sistema desplegado (backend y gateway `v3.0.0-alpha.21`, resto `v3.0.0-alpha.10`): la segunda ejecución (`pruebas-api-h58ql`) pasó 53 peticiones y 262 aserciones sin fallos, respuesta promedio 134 ms (máx. 1129 ms) y 9,2 s en total. La primera (`pruebas-api-jdrgl`) falló solo 2 aserciones de tiempo por arranque en frío (3,9 s al crear un itinerario y 3,3 s en ai-service) | La colección no cambió desde `v3.0.0-alpha.10`; sirve como prueba de regresión de los cambios del backend (RUC, planes, Mercado Pago, cuota de IA y referencia en dólares), que no rompieron el flujo de demostración |
| F8 | 20/12/2026 | PA2 (en curso): con indicaciones en texto libre, la generación respondía 503 en 0,6 s. Causa: el archivo de variables de ai (`ai.yaml`) no definía `GEMINI_MODEL`, y sin modelo ai-service no llama a Gemini. Se agregó `GEMINI_MODEL=gemini-3.6-flash` al servicio `ai` y la propuesta se generó con Gemini. Con fechas sin año («del 24 al 29 de diciembre»), la validación pedía las fechas sin explicar por qué | PA1 no lo detectó porque genera sin indicaciones (motor determinista). Manual corregido (F4.1 y F7.5). Mejoras en `v3.0.0-alpha.23`: mensaje que pide el año y aviso de carga durante la generación |
| F8 | 20/12/2026 | PA2 completada con `v3.0.0-alpha.23`: el turista generó la propuesta con indicaciones en texto libre (con año), la aceptó y la envió a la agencia; el administrador de la empresa la vio en su calendario y la marcó como atendida, y el turista vio «La agencia ya lo atendió.» | Mejoras derivadas en `v3.0.0-alpha.24` (F6.10): la etiqueta mostraba «Enviado a la agencia» aunque el viaje estuviera atendido, y el botón «Retirar envío» seguía activo |
| F8 | 21/12/2026 | PA6 y PA7 (F8.4): Job de k6 0.54.0 en la VPC con el escenario de local, la avalancha (150 usuarios, 60 s) directa a la URL interna del catálogo y el sondeo por `tourismai.cloud`. Línea base: sondeo 100 % (21/21), login p95 422 ms y panel p95 118 ms. Con avalancha: **sondeo 100 % (21/21), login p95 628 ms y panel p95 395 ms** (criterio < 2 s); avalancha atendida al 100 % (3.498 de 3.498, ≈ 58 peticiones/s, media ≈ 2,6 s y p95 ≈ 7,8 s por la espera en cola). PA7: el catálogo subió a 4 instancias en el panel; 0 errores `SQLSTATE` o de severidad ERROR y 0 respuestas 429/5xx (control: 3.598 respuestas 200 en la hora); máximo de 2 conexiones de `tourism_catalogo` en el muestreo por minuto de Cloud SQL | Rendimiento menor que en local (97 peticiones/s): el catálogo atiende 24 peticiones a la vez (2 instancias × 12) y Cloud Run encola el resto en lugar de rechazarlo. Cloud Run superó por un momento el máximo de 2 instancias ante el pico: el techo teórico (4 × 12 = 48) pasa el cupo de 30 del rol `catalogo_app`; no hubo errores porque cada conexión dura milisegundos, y el límite del rol habría frenado solo al catálogo. El panel de conexiones muestrea una vez por minuto y no ve picos cortos: la evidencia de PA7 son los registros sin errores |
| F8 | 22/12/2026 | PA12: gasto real del 16 al 22/12/2026 (sección 9.4). GCP: S/ 9,81 (2,86 USD), sobre todo Cloud SQL (S/ 4,73), Cloud Run (S/ 2,40) y la red (S/ 2,28). AWS: 1,05 USD de créditos. Total: 3,91 USD (S/ 13,40), cubierto por los créditos; se pagó 0 | Dentro de lo estimado para el escenario académico (14–15 USD al mes). Con ai detenido, el balanceador de AWS sigue cobrando unos 0,5 USD al día hasta que se elimine el servicio |
| F9 | 19/12/2026 | PA8: Jobs `backend-mantenimiento`, `catalogo-mantenimiento` e `itinerary-mantenimiento` (rol de aplicación) con su tarea horaria de Cloud Scheduler (`0 * * * *`, America/Lima, cuenta `tc-programador`). Ejecución forzada desde Scheduler: los 3 terminaron con `exit(0)`; catálogo e itinerarios borraron 69 y 45 afirmaciones de identidad caducadas. PA9: comprobación de disponibilidad `tourismcloud-gateway` (`/gateway/salud` cada 5 min, 10 s de espera) y política «Gateway caído» (falla en más de 1 región) con aviso por correo. Caída simulada cerrando el *ingress* del gateway a las 16:40 UTC; el correo de alerta llegó a las 16:43 UTC (3 min) y el servicio se restauró a las 16:44 UTC con `ok` en `/gateway/salud`. El incidente se cerró solo a las 16:49:48 UTC, con todas las regiones de nuevo en verde. PA11: el 100 % del tráfico del backend pasó a la revisión anterior `backend-00001-588` en 8,3 s y volvió a `backend-credenciales-propias` en 16,5 s, sin reconstruir imágenes; el inicio respondió 200 con ambas. PA10: respaldo manual (17:04:49 UTC) y restauración a un punto en el tiempo (17:19:07 UTC) en la instancia temporal `tourismcloud-sql-restaurada` (IP `10.189.48.6`, lista en unos 6 min). El Job `postgres-comparar` contó las filas de las 3 bases en la original y en la copia, sin las tablas de sesión y caché: huellas idénticas (backend 5 tablas y 23 filas, catálogo 17 y 180, itinerarios 6 y 20). Se confirmó que cada ejecución apuntó a su host, y la copia se borró | La verificación del manual filtra las ejecuciones por Job, porque la lista general no se ordena por fecha. El manual pausa también estas tareas al pausar Cloud SQL. PA10 se hizo con respaldo manual más recuperación a un punto en el tiempo, en lugar de una copia simple del estado actual, y la comparación quedó automatizada en un Job con huella por base |
| F9 | 20/12/2026 | F9.4: dashboard «TourismCloud AI · Operación» creado con `gcloud monitoring dashboards create` a partir de [`dashboard-cloud-monitoring.json`](dashboard-cloud-monitoring.json) (ID `94c543c1-a694-4875-9efc-b6f32d4a4f40`). Los 15 paneles muestran datos: disponibilidad y latencia del gateway, tráfico, errores, latencia p95, instancias, CPU y memoria por servicio, CPU, conexiones y disco de Cloud SQL, ejecuciones de los Jobs y registros de error. Por qué se eligió cada métrica: sección 4.4 | Fase no prevista en el plan: se agregó porque la entrega final exige un dashboard además de la alerta. Sin costo: solo métricas del sistema |
| F10 | 19/12/2026 | Prueba puntual de GKE, según lo indicado por el docente. Clúster Autopilot `tourismcloud-practica` (us-central1, red `default`, Kubernetes 1.36.6) con el Deployment `gateway` (2/2 pods en `Running`, imagen `gateway:v3.0.0-alpha.10` de Artifact Registry) y un Service `LoadBalancer` con IP `34.173.195.17`; Autopilot creó 1 nodo. Por el balanceador, `/gateway/salud` respondió `ok` y el inicio 200, reenviando a `https://tourismai.cloud`. Capturas F10-01 a F10-04 guardadas. Namespace y clúster eliminados en la misma sesión; sin clústeres ni reglas de reenvío restantes | El alcance se redujo de todos los manifiestos de `k8s/` a la imagen del gateway, por indicación del docente. La aplicación en Cloud Run no se vio afectada |

---

## 11. Componentes implementados y mejoras futuras

Lo que se agregó al sistema durante la migración, además de llevarlo a la nube (11.1 a 11.3), y las mejoras
estudiadas que quedan fuera del alcance de la versión 3.0 (11.4).

### 11.1 Planes por empresa (implementado)

Implementado en `v3.0.0-alpha.15` (RUC y planes), `v3.0.0-alpha.16` (pago con Mercado Pago) y `v3.0.0-alpha.17`
(beneficios del portal). Según el estudio de mercado, la **empresa** (agencias y operadores con RUC) paga por su
personal y su portal; el turista usa gratis el resto de la plataforma y paga solo por más itinerarios con IA
(11.2).

| Necesidad | Decisión |
| --- | --- |
| Dónde vive | En el **backend**, junto a usuarios y empresas (identidad): no se crea un cuarto servicio |
| Planes | **Gratis**: hasta 3 personas activas (una por rol), portal con la apariencia de la plataforma y datos de la empresa solo de lectura. **Pro** (S/99 al mes): hasta 10 personas, logo y color propios en el portal y edición de los datos de la empresa |
| Qué limita | El personal activo (al crear, reactivar o mover personal), la apariencia del portal y la edición de «Mi empresa». Al vencer Pro no se borra nada: el logo y el color vuelven al renovar |
| Pasarela | **Mercado Pago** en modo de prueba: suscripción mensual en soles, pago en su página, sin guardar datos de tarjeta. Stripe se descartó porque no abre cuentas en Perú |
| Integración | Llamadas HTTP directas a la API, sin SDK ni dependencias nuevas |
| Notificaciones de pago | Ruta pública `POST /webhooks/mercadopago` (el gateway ya la reenvía), con firma HMAC verificada; el estado se lee siempre de la API, así que es idempotente |
| Secretos | `mercadopago-access-token` y `mercadopago-webhook-secret` en Secret Manager, solo para el backend |
| Vencimientos | El plan rige hasta el próximo cobro más 3 días de gracia y cada cobro lo extiende: sin Job ni programación adicional. Al vencer nadie se desactiva |
| RUC | Obligatorio para empresas nuevas, con dígito verificador de SUNAT; único en la base |

Para cobrar de verdad bastaría con usar las credenciales de producción de una cuenta real de Mercado Pago Perú;
el código no cambia. En el entorno de prueba, el antifraude rechazó todos los pagos con tarjeta (F6.6): la
demostración usa el comando de respaldo `planes:activar-pro`.

### 11.2 Planes para turistas (implementado)

Implementado en `v3.0.0-alpha.20`. La generación con IA sigue siendo solo para turistas; su costo (proveedor LLM
de pago) se limita por semana según el plan.

| Necesidad | Decisión |
| --- | --- |
| Planes | **Gratis**: 3 itinerarios con IA por semana. **Pro** (S/9.90 al mes): 5 por semana |
| Qué cuenta | Cada propuesta generada; una generación fallida no cuenta. Aceptar o descartar la propuesta no devuelve el cupo |
| Semana | Del lunes a las 00:00 al domingo, hora de Lima (la aplicación guarda en UTC) |
| Contador | Tabla `generaciones_ia` en la base del backend: persistente y común a todas las instancias. Se comprueba dentro del bloqueo de generación, así dos pestañas no superan el límite |
| Pago | La misma integración con Mercado Pago que las empresas; la referencia `usuario-N` identifica al turista y solo se activa con S/9.90 |
| Respaldo | `planes:activar-pro --turista <correo o ID>` para demostraciones |
| Moneda | Mercado Pago Perú cobra las suscripciones en soles. Desde `v3.0.0-alpha.21` se muestra el precio aproximado en dólares (tasa referencial BCRP/SBS) junto al de soles, en empresas y turistas; si la tarjeta es en dólares, la conversión la hace el banco |

### 11.3 Varias empresas (implementado)

Estrategia de [AD-02](../arquitectura/multinube-y-multiempresa.md): tablas compartidas con la empresa
(`organizacion_id`) en cada recurso, desde `v3.0.0-alpha.1`.

| Necesidad | Decisión |
| --- | --- |
| Aislamiento de datos | Cada recurso del catálogo y cada itinerario llevan su empresa. Los servicios filtran por la empresa de la identidad firmada, y las claves foráneas compuestas impiden mezclar datos de dos empresas. Lo comprueban pruebas de aislamiento en catalogo-service e itinerary-service |
| Alta de empresas | Por autoservicio en `/registro-empresa`, con RUC y confirmación del correo; el administrador de la plataforma aprueba o rechaza la solicitud |
| Portal propio | `/e/{empresa}` con su catálogo, nombre, idioma y WhatsApp. El logo y el color se muestran con el plan Pro; la portada de cada destino, con cualquier plan (`v3.0.0-alpha.25`) |
| Viajes enviados | Cada empresa ve solo los viajes de sus destinos en su calendario; el operador, solo los de sus destinos asignados |
| Segunda capa | La separación de roles de base de datos (C19) prepara la seguridad a nivel de fila (RLS), que queda como mejora futura (11.4) |

### 11.4 Mejoras futuras (fuera del alcance de 3.0)

#### Límite de destinos por plan

Propuesta por el grupo el 19/12/2026 y estudiada; el 20/12/2026 se decidió dejarla para una versión futura y
presentarla en el estudio de mercado. El diseño de abajo queda como referencia para implementarla. Agrega un
tercer beneficio al plan Pro: con Gratis, la empresa registra un número limitado de destinos; con Pro, un límite
mayor o ninguno. Las cifras se fijarán con el estudio de mercado (por ejemplo, 5 destinos en Gratis).

| Necesidad | Previsión |
| --- | --- |
| Dónde se controla | En **catalogo-service**, que es dueño de los destinos: el backend no conoce cuántos hay y contarlos desde fuera permitiría superar el límite con dos altas simultáneas |
| Cómo conoce el plan | El backend añade el límite de la empresa a la identidad firmada (JWT HS256) que ya envía al catálogo; el catálogo no consulta la base del backend |
| Cuándo se comprueba | Al crear un destino (y al reactivarlo, si se archiva), contando los de la empresa con bloqueo, igual que el límite de personal |
| Al bajar de plan | No se borra ni se oculta nada: solo se impide crear destinos por encima del límite |
| Cambios | catalogo-service (validación y prueba), backend (dato en la identidad firmada y mensaje en el panel), contrato OpenAPI del catálogo |

#### Contadores compartidos de ai-service

El cortacircuitos y el límite por usuario de ai-service se guardan en la caché de cada instancia (C10), por eso
el servicio `ai` funciona con una sola instancia. Para escalarlo habría que moverlos a un almacén compartido
(Firestore, que ai-service ya usa). Mientras tanto, el backend aplica antes su propio límite compartido y la cuota
semanal de cada turista.

#### Seguridad a nivel de fila (RLS)

Políticas de PostgreSQL que filtren por empresa en la propia base, como segunda capa además del filtro de la
aplicación. Los roles de aplicación separados (C19) ya lo permiten; falta definir las políticas y pasar la
empresa a cada conexión.

---

## Fuentes de precios y documentación

Consultadas del 7 al 16/12/2026.

- [Cloud Run pricing](https://cloud.google.com/run/pricing) · [Cloud SQL pricing](https://cloud.google.com/sql/pricing) · [Firestore pricing](https://cloud.google.com/firestore/pricing)
- [Secret Manager pricing](https://cloud.google.com/secret-manager/pricing) · [Cloud Scheduler pricing](https://cloud.google.com/scheduler/pricing) · [Artifact Registry pricing](https://cloud.google.com/artifact-registry/pricing) · [Cloud NAT pricing](https://cloud.google.com/nat/pricing)
- [Free Google Cloud features](https://docs.cloud.google.com/free/docs/free-cloud-features)
- [Flags de Cloud SQL para PostgreSQL](https://docs.cloud.google.com/sql/docs/postgres/flags) · [Acceso privado a servicios para Cloud SQL](https://docs.cloud.google.com/sql/docs/postgres/configure-private-services-access)
- [Private networking and Cloud Run](https://docs.cloud.google.com/run/docs/securing/private-networking) · [Direct VPC egress](https://docs.cloud.google.com/run/docs/configuring/vpc-direct-vpc)
- [Cloud Storage volume mounts en servicios](https://docs.cloud.google.com/run/docs/configuring/services/cloud-storage-volume-mounts) y [en Jobs](https://docs.cloud.google.com/run/docs/configuring/jobs/cloud-storage-volume-mounts)
- AWS: fuentes en las [decisiones de arquitectura](../arquitectura/multinube-y-multiempresa.md)
