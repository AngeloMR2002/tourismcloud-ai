# Decisiones de arquitectura: multinube y multiempresa

**Sistema:** TourismCloud AI · **Fecha:** 12/12/2026 · **Estado:** aceptadas · **AD-01 verificada:** 20/12/2026 (resultados medidos)

Este documento registra dos decisiones que afectan a la arquitectura en la nube, a su seguridad y a sus costos:
qué parte del sistema se despliega en un segundo proveedor (AD-01) y cómo podría el sistema dar servicio a
varias empresas con sus datos aislados (AD-02). La sección 3 compara los costos de las combinaciones.
La ejecución de AD-01 se detalla en el [plan de migración](../migracion/plan-de-migracion.md).

---

## AD-01. ai-service se despliega en AWS

### Contexto

El proyecto exige que al menos un servicio funcione en un proveedor distinto de GCP, y se eligió **AWS**.
Falta decidir qué servicio y justificar por qué en AWS y no en GCP. El resto del sistema se despliega en GCP
con Cloud Run en `us-central1`.

### Opciones evaluadas

| Servicio | Efecto de llevarlo a AWS | Viabilidad |
| --- | --- | --- |
| **ai-service** | No tiene base de datos SQL (usa Firestore). Solo se le llama al generar o recomendar, operaciones que ya tardan segundos por el LLM: la latencia entre nubes (decenas de milisegundos) es marginal. Medido: +29 ms por llamada, 1,5 a 2,3 % de una generación (ver «Resultados») | **Alta** |
| catalogo-service | Todos dependen de él: cada página, validación de itinerario y consulta de la IA cruzaría de nube; habría que mover su base y sus imágenes | Baja |
| itinerary-service | Habría que mover su base, y valida cada visita contra el catálogo, que seguiría en GCP | Baja |
| backend | Es la entrada, con sesión e identidad: todo el sistema cruzaría de nube en cada petición | Muy baja |
| gateway | Toda petición iría de AWS a GCP y volvería | Baja |

### Decisión

**ai-service se despliega en AWS con Amazon ECS Express Mode (Fargate y balanceador con HTTPS) en
`us-east-2` (Ohio).** El resto del sistema permanece en GCP.

Se había previsto `us-east-1` (Norte de Virginia). Se usa `us-east-2` porque es la región que AWS asigna al
proyecto con el registro nuevo de cuentas y la más cercana a `us-central1` (Iowa), con los mismos precios de
Fargate y del balanceador.

### Justificación: por qué en AWS y no en GCP

1. **Aislamiento de fallos y de costos del componente más volátil.** La generación con IA concentra los picos
   de carga, el consumo de cómputo y las dependencias externas (proveedores de LLM). Si se degrada o se satura,
   el núcleo del negocio sigue operativo en GCP: catálogo, itinerarios, cuentas y sesión. Su gasto también
   queda separado y medible.
2. **Menor riesgo de migración.** Es el único servicio sin base de datos relacional: moverlo no exige
   trasladar ni replicar datos.
3. **Portabilidad y menor dependencia de un proveedor.** Se despliega la **misma imagen** de contenedor que
   en Cloud Run, sin cambios. La decisión es reversible: el servicio puede volver a Cloud Run cambiando solo
   configuración.
4. **Opciones futuras en IA.** Amazon Bedrock ofrece modelos de varios fabricantes en la misma nube y podría
   añadirse como proveedor adicional junto a Gemini y OpenAI (posibilidad, no requisito).

### Por qué ECS Express Mode

| Opción en AWS | Cambios en la imagen | Costo aproximado | Valoración |
| --- | --- | --- | --- |
| **ECS Express Mode** | Ninguno | ≈ 45–50 USD/mes | Elegida: equivale a Cloud Run (HTTPS, escalado, URL propia) y conserva la imagen intacta, que es la prueba de portabilidad |
| Lambda con *Web Adapter* | Sí: sistema de archivos de solo lectura (caché y vistas compiladas de Laravel) | ≈ 0–2 USD/mes | Alternativa optimizada en costo para producción; exige adaptar la imagen y tiene arranques en frío |
| App Runner | — | — | Descartada: AWS dejó de aceptar clientes nuevos el 30/4/2026. Ilustra el riesgo de depender de un servicio concreto de un proveedor |

### Consecuencias

- **Comunicación entre nubes por internet con HTTPS.** backend → ai lleva el JWT firmado (clave `ai-v1`, de
  un solo uso y ligado a la petición). Refuerzo de red sin costo relevante: la salida de GCP usa una IP fija
  de Cloud NAT y el grupo de seguridad del balanceador de AWS solo acepta esa IP. Una VPN entre nubes
  (≈ 70 USD/mes o más) se reserva para producción.
- **ai → catálogo** usa rutas públicas (`/api/catalogo/...`) a través del gateway. El límite por IP del gateway
  (5 peticiones/s en esas rutas) podría frenar a ai, cuyas peticiones salen todas de AWS: se exime a ai
  mediante una cabecera con un secreto compartido (cambio pequeño en ai y en la plantilla del gateway).
- **ai → Firestore** con federación de identidades de AWS a GCP: el rol de la tarea de AWS obtiene credenciales
  temporales de Google, sin archivos de clave. La librería que usa ai (`google/auth` 1.55) lo admite, pidiendo el
  alcance `cloud-platform` (ver «Resultados»).
- **Operación en dos nubes:** dos modelos de permisos y dos consolas; logs en Cloud Logging y CloudWatch,
  correlacionados por `X-Request-ID`.
- **Costo fijo:** el balanceador y las IP públicas cobran aunque no haya tráfico. Se cubre con los créditos de
  AWS para cuentas nuevas y se elimina el servicio cuando no se use.

### Resultados de la ejecución (20/12/2026)

Despliegue real de la fase F7 (detalle en el registro de ejecución del plan de migración, sección 10):
ai-service `v3.0.0-alpha.26` en ECS Express Mode (`us-east-2`, 0,5 vCPU y 1 GB) y el resto en Cloud Run
(`us-central1`).

**Estado actual (22/12/2026).** La imagen de AWS se actualizó a `v3.0.0-alpha.28` (F7.10) y luego a
`v3.0.0-alpha.32` (F7.11), con la definición de tarea `default-ai-service-f7cf:4`. Tiene el mismo digest que en
Artifact Registry (`sha256:59867216…deb7b9`), así que las dos nubes corren la misma versión de ai-service. Las
mediciones de esta sección se hicieron con `alpha.26`. Los cambios posteriores (respaldo determinista, protección
de datos personales, máximo de visitas por día y registro de tokens) no tocan la red ni la autenticación entre
nubes.

**Latencia entre nubes.** Se midió con `curl` abriendo una conexión nueva en cada petición, como las llamadas
entre servicios. GCP → AWS, desde un Job dentro de la VPC que sale por Cloud NAT, contra `/up` de las dos copias
de ai-service. AWS → GCP, desde CloudShell de AWS en `us-east-2`, contra la salud del gateway. Mediana de 10
repeticiones, sin la primera de cada destino (resolución de nombres y arranque en frío).

| Tramo | TCP (ida y vuelta) | TLS establecido | Total | Máximo total |
| --- | --- | --- | --- | --- |
| backend (GCP) → ai en AWS | 19,9 ms | 45,4 ms | **71,2 ms** | 76,6 ms |
| backend (GCP) → ai en Cloud Run (referencia) | 1,9 ms | ≈ 25 ms | **42,1 ms** | 46,3 ms |
| ai (AWS) → gateway de GCP | 10,2 ms | ≈ 38 ms | **67,7 ms** | 89 ms |

- **Cruzar de nube suma unos 18 ms de ida y vuelta y unos 29 ms por llamada** con conexión nueva (TCP y TLS)
  frente a la misma llamada dentro de GCP. El tramo AWS → GCP conecta en 10 ms porque `tourismai.cloud` entra por
  el borde de la red de Google más cercano a Ohio; desde ahí el viaje a `us-central1` va por la red de Google y
  queda dentro del total.
- **Peso en una generación real.** Un itinerario con Gemini tardó 22 s. Incluyó 1 llamada backend → ai (+29 ms) y
  unas 10 consultas de ai al catálogo por el gateway (cada una de 61 a 155 ms en el gateway, más el tramo entre
  nubes). El costo adicional total es de ≈ 0,35 a 0,5 s, **1,5 a 2,3 % del tiempo de la generación**. La premisa
  de la decisión («decenas de milisegundos, marginal frente al LLM») se confirma.
- **Lo que más pesa es el número de llamadas, no cada una.** Las consultas de ai al catálogo suman más que la
  llamada principal. Si ai-service se quedara en AWS de forma permanente, conviene agruparlas en menos
  peticiones o reutilizar la conexión.

**Otras consecuencias verificadas:**

| Consecuencia prevista | Resultado |
| --- | --- |
| Misma imagen en las dos nubes | Mismo digest en Artifact Registry y ECR (`alpha.23` y `alpha.26`), sin reconstruir |
| Filtro de red | El balanceador solo admite la IP de Cloud NAT: sin respuesta desde Cloud Shell de GCP y desde CloudShell de AWS (PA16). Sin el filtro, la URL recibió bots a los pocos segundos de publicarse |
| ai → Firestore sin claves | Funciona desde `v3.0.0-alpha.26`. Con `alpha.23`, `iamcredentials` rechazaba el token federado (403, alcances insuficientes): `google/auth` pide ese token con el alcance recibido, y la suplantación de la cuenta exige `cloud-platform`. No se detectó antes porque en local se usa el emulador y en Cloud Run la cuenta del servicio |
| ai → catálogo por el gateway | 200 en todas las consultas y ningún 429: la cabecera de servicio de confianza exime a ai del límite por IP |
| Logs correlacionados por `X-Request-ID` | La petición del turista se sigue en gateway, backend, catálogo e itinerary (Cloud Logging) y en ai (CloudWatch) con el mismo identificador. Las consultas de ai al catálogo, en cambio, reciben uno nuevo: entran por el gateway público, que no acepta identificadores externos; se correlacionan por la IP de la tarea y la hora |
| Aislamiento de fallos | Con ai detenido, la generación responde 503 controlado y el resto de la app sigue funcionando (PA15) |
| Reversibilidad | Volver a ai en Cloud Run fue un solo cambio de configuración del backend |

---

## AD-02. Estrategia multiempresa por etapas

### Contexto

Hoy el sistema sirve a una sola empresa (empresa A): sus usuarios, su catálogo y sus itinerarios. Si otra
empresa quisiera usarlo con sus propios datos, ninguna debería ver la información de la otra. El sistema ya
tiene **organizaciones**, pero estas son participantes de una misma plataforma (el turista ve el catálogo de
todas); lo que se plantea aquí es aislar plataformas completas, es decir, un modelo **multi-inquilino**
(*multi-tenant*).

### Modelos evaluados

| Modelo | Funcionamiento | Aislamiento | Cambios en el código | Costo por empresa adicional |
| --- | --- | --- | --- | --- |
| **Silo** | Un despliegue completo por empresa | Máximo | Ninguno | Alto (sección 3) |
| **Base por empresa** | Servicios compartidos; una base de datos por empresa | Alto | Medio: elegir la conexión en cada petición; más conexiones | Medio |
| **Tablas compartidas + RLS** | Todo compartido; cada fila lleva `empresa_id` y PostgreSQL filtra con *Row-Level Security* | Alto si está bien implementado | Alto | Bajo |

### Decisión

> **Revisada el 14/12/2026.** La versión anterior proponía un silo por empresa mientras fueran pocas. El
> producto final es un SaaS en el que varias empresas de turismo comparten la plataforma desde el inicio, y un
> silo por empresa multiplica el costo y la operación (sección 3). Se adoptan **tablas compartidas** ya.

1. **Tablas compartidas, con el aislamiento en la aplicación y en el esquema.** Cada recurso del catálogo y
   cada itinerario lleva la empresa (`organizacion_id`, la organización del backend). El código filtra todas
   las consultas por la empresa de la petición, y PostgreSQL impide mezclar empresas con claves foráneas
   compuestas.
2. **RLS como segunda capa, más adelante.** Las políticas del diseño de abajo se añaden sobre el mismo
   esquema cuando el sistema esté en la nube con los roles separados; no cambian el código de las consultas.
3. **Preparación desde ya, sin costo:** en Cloud SQL se separan el rol dueño de cada base (usado solo por las
   migraciones) y el rol con el que funciona el servicio. Mejora la seguridad aunque nunca se use RLS, y es
   requisito de RLS porque el dueño de una tabla no está sujeto a sus políticas.

### Implementación (rumbo a 3.0.0)

| Aspecto | Implementación |
| --- | --- |
| Empresa de la petición | El backend añade el claim `org` (organización del usuario; `null` para turistas y para el administrador de plataforma) a la identidad firmada hacia catálogo, itinerary e IA. Todos los firmantes de catálogo usan un único emisor (`EmisorIdentidadCatalogo`) |
| Datos del catálogo | `organizacion_id NOT NULL` en destinos, atractivos, establecimientos, actividades y rutas. Los hijos apuntan a su destino con la FK compuesta `(destino_id, organizacion_id)`, y un trigger exige que las paradas de una ruta sean atractivos de su misma empresa. Horarios, imágenes, paradas, categorías asignadas, cargas y valoraciones heredan la empresa de su recurso |
| Datos globales | Categorías de interés (de la plataforma), preferencias de los turistas y favoritos |
| Itinerarios | `itinerarios.organizacion_id NOT NULL`, tomado del destino al crear el itinerario |
| Consultas | Alcance global de Eloquent (`PerteneceAEmpresa`) con la empresa actual: un recurso de otra empresa responde 404. La empresa nunca se toma del cuerpo de la petición |
| Paneles | Administradores de empresa, operadores y proveedores sin empresa reciben 403 (`empresa_requerida`); el operador ve solo los destinos asignados de su empresa y el administrador de una empresa, toda su empresa. El rol `administrador_plataforma` (siempre sin empresa, lo exige un CHECK en `usuarios`) no tiene alcance y solo consulta los destinos |
| Portal público | Cada empresa tiene su portal en `/e/{slug}`: el backend envía su `organizacion_id` a los listados y detalles públicos del catálogo, y a ai-service al generar un itinerario (el turista no tiene empresa en su identidad). El portal principal (`/`) lista las empresas activas, sin mezclar catálogos; una empresa inexistente o desactivada responde 404 |
| Configuración por empresa | Columnas de `organizaciones`: `slug`, logo (en un disco configurable, `EMPRESAS_DISCO`), idioma, color principal (contraste mínimo 4.5 con texto blanco), WhatsApp y correo de contacto. El administrador de la empresa la edita en `/admin/empresa`; el slug solo lo cambia el administrador de la plataforma, porque rompería los enlaces ya repartidos |
| Alta de empresas | El administrador de la plataforma las crea, o se registran solas en `/registro-empresa`: quedan `pendiente`, su administrador confirma el correo con un enlace firmado y la plataforma las aprueba (`activo`) o rechaza con motivo (`rechazada`). Una empresa no activa no tiene portal ni acceso a los paneles |
| Tendencias del proveedor | Solo cuentan las preferencias de los turistas que planificaron con su empresa |
| Datos existentes | La migración asigna todo lo anterior a la empresa inicial (`EMPRESA_ORGANIZACION_ID`, por defecto 1: Antonella Tours) sin recrear las bases |
| Verificación | Matriz de la sección siguiente. Un 404 nunca revela el modelo ni el identificador buscado, y un rol sin permiso recibe 403 antes de que se busque el recurso, exista o no |

#### Matriz de verificación del aislamiento

Regla general: con un recurso de otra empresa (o de otro turista), la respuesta es **idéntica** (código y cuerpo)
a la de un identificador inexistente, y ningún dato cambia.

| Quién | Recurso de otra empresa o de otro turista | Acción | Resultado | Dónde se prueba |
| --- | --- | --- | --- | --- |
| Operador, proveedor, administrador o moderador de A | Cualquier recurso del catálogo de B, por identificador | Ver, editar, eliminar, cambiar estado, imágenes, horarios | 404 igual al inexistente; las tablas no cambian | Barrido automático de **todas** las rutas de catalogo-service (`BarridoAislamientoPostgresTest`); una ruta nueva sin barrer ni excluir con motivo hace fallar la prueba |
| Personal de A | Listados, opciones y filtros que apuntan a B (`destino_id`, `ids[]`, `atractivo_id`) | Listar | Sin datos ni identificadores de B | Mismo barrido |
| Visitante del portal de A | Recursos de B | Ver y listar | 404 / sin datos de B, también si añade `?organizacion_id=` a la URL del portal | Barrido (portal público) y backend (`AislamientoEmpresasTest`) |
| Personal de A | Su identidad firmada | Navegar por el portal de B o añadir `?organizacion_id=` a un panel | La firma lleva siempre `org = A` y nunca un `organizacion_id` enviado por el usuario | Backend (`AislamientoEmpresasTest`) |
| Turista | Su identidad firmada | Cualquier llamada firmada | `org = null`; la empresa sale solo del portal | Backend |
| Administrador de A | Usuarios de B | Ver, editar, actualizar, eliminar, cambiar estado | 404 igual al inexistente; nada cambia | Backend |
| Administrador de A | Empresas (rutas de la plataforma) | Editar, actualizar, aprobar, rechazar, cambiar estado | 403 tanto si la empresa existe como si no | Backend |
| Turista | Itinerarios, días e ítems de otro turista | Ver, editar, eliminar | 404 igual al inexistente | Barrido de itinerary-service |
| Administrador o proveedor de A | Itinerarios y preferencias de B | Resúmenes, agenda, tendencias | Sin datos de B | Barrido de itinerary-service |
| Turista | Propuesta de IA de otro turista o de otra empresa | Ver, ver establecimientos, aceptar | 404 igual a la inexistente; al aceptar, el backend no llega a itinerary-service | ai-service (`ContextoTuristicoTest`) y backend (`AceptarPropuestaIATest`) |
| Turista | `propuesta_id` de otra turista | Aceptar | Crea su propio itinerario; nunca recibe el ajeno. La empresa del itinerario es la del destino | itinerary-service (`ItinerariosPostgresTest`) |
| Administrador de B | Viajes enviados a A (calendario, detalle, atender, cancelar) | Ver, listar, cambiar | 404 igual al inexistente; el calendario no incluye viajes de A | Barrido de itinerary-service y `EnvioItinerariosPostgresTest` |
| Operador de A | Viajes de destinos de A que no tiene asignados | Ver, atender, cancelar | 404 igual al inexistente (el alcance sale de `operador_id` del catálogo, leído con la identidad firmada) | itinerary-service (`EnvioItinerariosPostgresTest`) y catálogo (`AislamientoEmpresasPostgresTest`) |
| Turista | Plan enviado a la agencia | Editar o eliminar sin retirar el envío | 422; el plan queda fijo hasta retirarlo (solo antes de la fecha de inicio) | itinerary-service (`EnvioItinerariosPostgresTest`) y backend (`CalendarioViajesTest`) |
| Identidades de Andes (org 2) contra Antonella (org 1) | Atractivo, establecimiento, destino, itinerario, viaje enviado y propuesta reales del seeder | Ver, cambiar estado, eliminar, listar | 404 y listados sin datos de Antonella, con el sistema completo en Docker | Newman, carpeta «6. Aislamiento entre empresas» |

Las pruebas de PostgreSQL real cubren además las paradas cruzadas entre empresas, el token de panel sin
empresa, el administrador de la plataforma y las tendencias del proveedor.

### Diseño previsto con RLS (segunda capa)

| Aspecto | Diseño |
| --- | --- |
| Datos | Columna `organizacion_id` en las tablas de negocio (ya creada en el catálogo y en los itinerarios; ver «Implementación»), con índices |
| Políticas | Cada tabla solo muestra y acepta filas de la empresa activa; sin empresa definida, no devuelve nada (falla cerrado) |
| Roles | Rol dueño para migraciones; rol del servicio sin privilegios de dueño ni `BYPASSRLS`; rol con `BYPASSRLS` solo para el mantenimiento |
| Empresa activa | La misma que ya usa la aplicación: el claim `org` del JWT firmado o el filtro `organizacion_id` del portal público. Cada servicio la fija en su conexión al iniciar la petición |
| Fuera de PostgreSQL | Firestore y Cloud Storage: rutas separadas por empresa en el código. Claves de caché con la empresa |
| Verificación | Pruebas automáticas por servicio: la empresa A no puede leer ni modificar datos de B |

Ejemplo de política (tabla `destinos`):

```sql
ALTER TABLE destinos ENABLE ROW LEVEL SECURITY;
ALTER TABLE destinos FORCE ROW LEVEL SECURITY;

CREATE POLICY aislamiento_empresa ON destinos
    USING (organizacion_id = NULLIF(current_setting('app.empresa_id', true), '')::bigint)
    WITH CHECK (organizacion_id = NULLIF(current_setting('app.empresa_id', true), '')::bigint);

-- Al iniciar cada petición, el servicio fija la empresa recibida en el JWT:
SELECT set_config('app.empresa_id', '42', false);
```

`set_config(..., false)` vale para toda la conexión; es seguro porque cada petición PHP abre la suya. Si en el
futuro se usa un *pooler* de conexiones, debe fijarse por transacción (`true`).

### Riesgos

| Modelo | Riesgo | Mitigación |
| --- | --- | --- |
| Tablas compartidas | Un error en el código, los roles o las políticas expone a todas las empresas | Pruebas de aislamiento obligatorias; FK compuestas en el esquema; RLS como segunda capa |
| Tablas compartidas | Una empresa con mucha carga afecta a las demás (*vecino ruidoso*) | Cuotas por empresa; los planes ya limitan el personal activo de cada empresa (plan de migración, 11.1) |
| Tablas compartidas | Exportar o borrar los datos de una sola empresa | Procedimientos específicos por `organizacion_id` |
| Silo | Costo y operación crecen con cada empresa | Compartir la instancia de Cloud SQL; migrar a tablas compartidas al crecer |

---

## 3. Costos de las combinaciones

Precios de lista en USD consultados el 12/12/2026 (fuentes al final); se recalcularán con las calculadoras
oficiales de GCP y AWS antes de desplegar.

### 3.1 Componente en AWS (ai-service, ECS Express Mode, `us-east-2`)

| Recurso | Supuesto | Costo mensual estimado |
| --- | --- | --- |
| Fargate | 1 tarea de 0,5 vCPU y 1 GB todo el mes (0,04048 USD/vCPU-h; 0,004445 USD/GB-h) | ≈ 18 USD |
| Application Load Balancer | 0,0225 USD/h y poco tráfico | ≈ 17–20 USD |
| IP públicas | Balanceador y tarea (cobro por hora de cada IPv4 pública) | ≈ 7–11 USD |
| ECR, CloudWatch, transferencia de datos | Volúmenes pequeños | ≈ 1–2 USD |
| **Total AWS** | | **≈ 45–50 USD/mes** |

Los créditos para cuentas nuevas de AWS (100 USD al registrarse y hasta 100 más) cubren el periodo del
proyecto. Fuera de uso, el servicio se elimina: el balanceador y las IP cobran aunque no haya tráfico.

**Gasto real (PA12, 22/12/2026).** La cuenta (plan Free con 120 USD de créditos) consumió **1,05 USD** del 20 al
22/12: la prueba multinube con la tarea encendida y, después, el balanceador y su IP con el servicio detenido en
0/0. Equivale a unos 0,5 USD al día sin tráfico, en línea con la estimación de esta tabla (17–20 USD al mes del
balanceador más las IP). En el mismo periodo, GCP costó 2,86 USD; los dos gastos los cubren los créditos. El
detalle está en la sección 9.4 del plan de migración.

### 3.2 Comparación por arquitectura (escenario de demostración)

| Escenario | Solo GCP | GCP + ai en AWS (ECS, elegida) | GCP + ai en AWS (Lambda) |
| --- | --- | --- | --- |
| Una empresa | ≈ 30–40 USD/mes | ≈ 75–90 USD/mes | ≈ 30–42 USD/mes |
| Cada empresa adicional en **silo** | + 30–40 | + 75–90 (o + 55–65 compartiendo Cloud SQL) | + 30–42 |
| Varias empresas con **tablas compartidas + RLS** | Casi plano: crece con el uso | Casi plano, con un solo ai en AWS | Casi plano |

**Lectura.** En silo, todo, incluida la parte de AWS, se multiplica por empresa, y la multinube con ECS
encarece cada empresa nueva. Es el argumento para pasar a tablas compartidas con RLS cuando crezca el número
de empresas, o para cambiar la parte de AWS a Lambda en producción.

---

## Fuentes (consultadas el 12/12/2026)

- [Amazon ECS Express Mode](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/express-service-overview.html) · [Recursos que crea](https://docs.aws.amazon.com/AmazonECS/latest/developerguide/express-service-work.html)
- [AWS App Runner availability change](https://docs.aws.amazon.com/apprunner/latest/dg/apprunner-availability-change.html)
- [AWS Fargate pricing](https://aws.amazon.com/fargate/pricing/) · [Elastic Load Balancing pricing](https://aws.amazon.com/elasticloadbalancing/pricing/)
- [AWS Lambda pricing](https://aws.amazon.com/lambda/pricing/) · [Lambda Web Adapter](https://aws.amazon.com/blogs/compute/using-response-streaming-with-aws-lambda-web-adapter-to-optimize-performance/)
- [AWS Free Tier: créditos para cuentas nuevas](https://aws.amazon.com/about-aws/whats-new/2025/07/aws-free-tier-credits-month-free-plan/)
- [Workload Identity Federation con AWS](https://docs.cloud.google.com/iam/docs/workload-identity-federation-with-other-clouds)
- [PostgreSQL: Row Security Policies](https://www.postgresql.org/docs/16/ddl-rowsecurity.html)
