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

## [3.0.0] - 2026-12-23

**Versión final del SaaS multiempresa**, desplegada en Google Cloud con ai-service también en AWS. Cierra las 32
versiones preliminares `3.0.0-alpha.N` publicadas del 14 al 22/12/2026. El código de la aplicación es el de
`3.0.0-alpha.32`: no cambia ninguna imagen ni hay migraciones nuevas.

### Resumen de la versión 3 (frente a 2.0.0)
- **Varias empresas en la misma plataforma**: cada una con su portal (`/e/{empresa}`), su catálogo aislado por
  `organizacion_id`, su personal por roles (administrador, operador y proveedor) y su configuración (nombre, logo,
  color e idioma). Registro de empresas con RUC y verificación de correo; rol de administrador de la plataforma.
- **Planes y cobro**: Empresa Gratis y Pro (S/ 99), Turista Gratis y Pro (S/ 9,90), con suscripción de Mercado Pago
  en modo de prueba y precio referencial en dólares. Cuota semanal de itinerarios con IA (3 o 5).
- **Viajes enviados a la agencia**: el turista envía su itinerario, la agencia lo ve en su calendario de viajes, lo
  atiende o lo cancela, con avisos por correo.
- **IA**: interpretación de las indicaciones con Gemini, máximo de visitas por día, propuesta automática si el
  proveedor falla, protección de datos personales antes de llamar al modelo y registro de tokens por generación.
- **Nube**: despliegue en Cloud Run, Cloud SQL, Firestore, Cloud Storage y Secret Manager (`us-central1`), con
  dominio propio `tourismai.cloud`; ai-service en AWS ECS Express Mode (`us-east-2`) con federación de identidades
  y filtro de IP. Mantenimiento programado, alerta de disponibilidad y dashboard.
- **Pruebas**: 1 109 pruebas automáticas sin fallos y 18 de 18 pruebas de aceptación en la nube.

### Cambiado
- La documentación técnica (plan de migración, manual de despliegue, decisiones de arquitectura, modelo de datos y
  diagramas) sale del repositorio y se entrega con el informe final, como pidió el docente. Quedan el README, este
  historial y los contratos OpenAPI de `docs/api/`, que generan la colección de las pruebas de API. Los enlaces a
  `docs/` de las versiones anteriores de este historial ya no se pueden abrir.
- La definición del dashboard de Cloud Monitoring pasa a `scripts/dashboard-cloud-monitoring.json`, porque es
  configuración que se descarga al crear el dashboard.
- Colección de Postman regenerada con los contratos de `3.0.0-alpha.32`: valida la portada de los destinos y
  suma la operación para subir una portada temporal (104 operaciones). El flujo de demostración se adapta a la
  regla de `3.0.0-alpha.24`: la turista ya no puede retirar un viaje atendido (se espera 422), la agencia lo cancela
  y la dueña lo elimina, así que el flujo sigue dejando los datos como estaban (54 peticiones). PA1 repetida en
  local con `3.0.0-alpha.32`: 54 peticiones y 268 aserciones sin fallos.

### Mejora futura (fuera del alcance de 3.0)
- Límite de destinos por plan como tercer beneficio del plan Pro, controlado en catalogo-service. Está estudiado
  y diseñado (plan de migración, 11.4) y se presenta en el estudio de mercado; no se implementa en 3.0.

## [3.0.0-alpha.32] - 2026-12-22

Aplica el máximo de visitas por día que pide el turista y registra el consumo de tokens de la IA. Cambia solo la
imagen de ai-service; no hay migraciones.

### Corregido
- **ai-service**: el pedido «no más de tres atractivos por día» se quedaba como texto en las preferencias y el
  optimizador no lo aplicaba; en una prueba, un día recibió 4 visitas y los demás 1. Gemini extrae ahora
  `max_visitas_por_dia` cuando el texto fija ese tope; el optimizador no lo supera y el validador rechaza una
  propuesta que lo supere. Si el tope deja fuera alguna visita posible, la propuesta lo avisa.
- **ai-service**: el optimizador repartía las visitas solo por minutos, así que cuatro visitas cortas
  «equilibraban» a una larga en un mismo día. Ahora reparte primero por número de visitas y la puntuación
  de equilibrio tiene en cuenta los minutos y el número de visitas de cada día.

### Agregado
- **ai-service**: el historial de cada generación guarda los tokens de entrada, salida y razonamiento que informa
  el proveedor en cada llamada (`intentos_llm[].tokens`) y su total (`tokens_llm`), para medir el costo de la IA.

## [3.0.0-alpha.31] - 2026-12-22

Completa la corrección de `3.0.0-alpha.30` para las cuentas desactivadas con la sesión abierta. Cambia solo la
imagen del backend; no hay migraciones.

### Corregido
- **backend**: con la cuenta desactivada, las páginas del catálogo respondían 403 «Forbidden». El botón «Agregar a
  mi itinerario» consultaba itinerary-service, que rechaza una cuenta inactiva, y ese rechazo tumbaba la página.
  Por eso el aviso de alpha.30 llevaba a una página de error al intentar valorar. Ahora el botón no consulta los
  itinerarios de una cuenta desactivada y la página se muestra con el aviso.
- **backend**: al guardar un favorito con la cuenta desactivada, el botón mostraba «No pudimos guardar el cambio.
  Inténtalo de nuevo.», como si fuera un fallo pasajero. Ahora indica que la cuenta está desactivada.

## [3.0.0-alpha.30] - 2026-12-22

Mensajes más claros en dos pantallas. Cambia solo la imagen del backend; no hay migraciones.

### Corregido
- **backend**: si una cuenta se desactivaba con la sesión abierta y su dueño intentaba publicar o eliminar una
  reseña, aparecía una página de error 403 con el texto «Se requiere un operador turístico activo.», aunque fuera
  un turista. Ahora vuelve a la página del lugar con el aviso de que la cuenta está desactivada y conserva lo que
  escribió.
- **backend**: debajo del nombre del administrador de la plataforma, la cabecera mostraba la clave
  `ui.role_administrador_plataforma` recortada en lugar del rol. Ahora muestra «Admin. de plataforma».

## [3.0.0-alpha.29] - 2026-12-22

Cierre de los últimos ajustes pendientes de los requerimientos. Cambia solo la imagen del backend; no hay
migraciones.

### Corregido
- **backend**: al asignar un operador turístico a un destino se comprobaba el perfil y la empresa, pero no que la
  cuenta estuviera activa, así que un destino podía quedar a cargo de alguien que no puede iniciar sesión
  (RF-D04). Ahora solo se acepta un operador activo y, si no lo es, el formulario lo indica.
- **backend**: la política de privacidad no mencionaba a Mercado Pago entre los proveedores que tratan datos.
  Ahora indica que procesa el pago de las suscripciones, qué recibe (correo de pago, plan y monto) y que los
  datos de la tarjeta se ingresan directamente en Mercado Pago.

## [3.0.0-alpha.28] - 2026-12-21

Correcciones de la evaluación de la IA (prueba E7 del protocolo). Cambia solo la imagen de ai-service; no hay
migraciones.

### Corregido
- **ai-service**: el respaldo determinista no podía activarse si el proveedor de respaldo estaba habilitado pero
  sin clave o sin modelo, como OpenAI en la nube. Su error `sin_configuracion` cortaba la cadena y, ante un fallo
  pasajero de Gemini, el turista recibía 503 aunque el formulario tuviera datos suficientes. Ahora ese caso
  equivale a un respaldo que no responde y se genera la propuesta con los campos del formulario y la advertencia.
  Un proveedor principal sin configurar sigue respondiendo 503.

### Seguridad
- **ai-service**: el texto de las indicaciones se enviaba al modelo con los correos y teléfonos que escribiera el
  turista; solo se ocultaban al guardarlo. Ahora se ocultan también antes de enviarlo, en la interpretación y en
  la explicación.
- **ai-service**: la ocultación de teléfonos confundía los rangos de fechas ISO («2027-04-10 - 2027-04-12») con un
  número de teléfono y los borraba. Las fechas se respetan, tanto en lo que se guarda como en lo que se envía.

## [3.0.0-alpha.27] - 2026-12-21

Corrección de la carga de portadas de 2 a 5 MB. Cambian las imágenes del backend y de catalogo-service; no hay
migraciones.

### Corregido
- **backend y catalogo-service**: PHP usaba sus límites de serie (2 MB por archivo), así que descartaba las
  portadas de destinos, actividades y rutas de entre 2 y 5 MB, aunque la validación admite hasta 5 MB. Las
  imágenes fijan `upload_max_filesize = 5M` y `post_max_size = 10M` (el mismo límite que el gateway).
- **backend**: cuando PHP descarta un archivo, el formulario mostraba la clave `validation.uploaded`. Ahora
  muestra «No se pudo subir el archivo … Comprueba que no supere el tamaño máximo permitido.».

### Agregado
- **ai-service**: comando `itinerarios:evaluar-interpretacion` para evaluar con Gemini la interpretación de las
  indicaciones con casos de respuesta conocida (`database/evaluacion/casos-interpretacion.json`). Hace una llamada
  a la vez con pausa entre llamadas, se detiene ante el primer error de límite o de servicio y reanuda sin repetir
  las ejecuciones completadas. Usa las mismas instrucciones y reglas de traducción que la aplicación, que pasan a
  ser públicas en `InterpretadorIndicaciones` sin cambiar su comportamiento. Es una herramienta de pruebas: no
  cambia el comportamiento de ai-service.

## [3.0.0-alpha.26] - 2026-12-21

Corrección de ai-service para funcionar en AWS (fase F7 del despliegue). Solo cambia ai-service.

### Corregido
- Con la federación de identidades (ai-service en AWS), el token de Firestore pide el alcance `cloud-platform`.
  `google/auth` usa el alcance recibido también para el token federado de STS, y con ese token llama a
  `iamcredentials` para actuar como la cuenta `tc-ai-service`; esa API exige `cloud-platform` y, con solo
  `datastore`, respondía 403 «insufficient authentication scopes». Cada petición a ai-service fallaba con 503
  «identidad no disponible», porque el registro de afirmaciones usa Firestore. No amplía permisos: los roles de
  IAM de la cuenta siguen limitándola a Firestore. En Cloud Run y con archivo de clave no cambia nada.
- Prueba que simula el intercambio STS → `iamcredentials` y comprueba el alcance pedido.

## [3.0.0-alpha.25] - 2026-12-20

Cada empresa sube la portada de sus destinos y la ve en su portal. Cambian catalogo-service, el backend y el
gateway; catalogo-service tiene una migración.

### Agregado
- Portada opcional por destino (JPG, PNG o WebP, hasta 5 MB) en el alta y la edición de destinos del
  administrador de la empresa, con vista previa y opción de quitarla. Se sube en dos pasos, como la de las rutas:
  carga temporal de una hora (`POST /api/admin/destinos/cargas/portada`) y `portada_carga` al guardar;
  `quitar_portada` la elimina. Los archivos se guardan en `destinos/portadas/` del disco público (el bucket del
  catálogo en la nube) y el archivo reemplazado o quitado se borra.
- `imagen_portada` y `portada_url` en las respuestas de destinos (administración, catálogo público y consulta
  interna) y la ruta `/storage/destinos/portadas/{archivo}`, que el gateway envía al catálogo.
- Orden `destinos:limpiar-cargas`, incluida en `mantenimiento:ejecutar`.

### Cambiado
- La tarjeta de cada destino en el portal de la empresa usa su portada; sin ella, la foto de respaldo fija
  (Arequipa, Puno) y, si tampoco hay, el degradado.
- En la portada del portal, «Explorar todos» pasa a «Explorar atractivos», porque lleva al listado de atractivos.

## [3.0.0-alpha.24] - 2026-12-20

Un viaje que la agencia ya atendió deja de poder retirarse, y el turista ve ese estado. Cambian el backend e
itinerary-service.

### Cambiado
- El turista ya no puede retirar un viaje atendido por la agencia. itinerary-service rechaza el retiro (422)
  con «La agencia ya atendió este viaje: para cambiarlo o cancelarlo, comunícate con ella.» Antes, retirarlo
  borraba la atención y el viaje desaparecía del calendario de la agencia sin aviso.
- En «Mis itinerarios» y en el detalle, la etiqueta de un viaje atendido dice «Atendido por la agencia» en
  lugar de «Enviado a la agencia». El recuadro del envío usa el mismo título, oculta «Retirar envío» e indica
  que los cambios se coordinan con la agencia.

## [3.0.0-alpha.23] - 2026-12-20

Mejoras en la generación de itinerarios con IA tras la prueba en la nube (PA2). Cambian el backend y ai-service.

### Agregado
- Aviso «Generando tu itinerario…» con indicador de carga mientras la IA arma la propuesta (puede tardar hasta un
  minuto); el botón muestra «Generando itinerario…». Al volver con «Atrás», el formulario se reactiva.

### Cambiado
- Si las indicaciones no tienen fechas completas, el mensaje pide escribirlas con el año (por ejemplo, «24 de
  diciembre de 2026») o elegirlas en el formulario, en lugar de «Indica la fecha de inicio».

### Corregido
- Manual: el archivo de variables de ai-service (F4.1) y la tabla de AWS (F7.5) incluyen `GEMINI_MODEL` y
  `GEMINI_MODELOS_AUTORIZADOS`. Sin modelo, una generación con indicaciones respondía 503.
- Plan de migración: PA1 repetida con la colección de `v3.0.0-alpha.22` (53 peticiones y 262 aserciones sin
  fallos).

## [3.0.0-alpha.22] - 2026-12-20

Prepara ai-service para funcionar en AWS (F7). Solo cambia ai-service; el backend y el gateway no cambian.

### Agregado
- ai-service acepta la configuración de la federación de identidades (AWS → GCP) como texto en la variable
  `GOOGLE_CREDENCIALES_FEDERACION`, sin archivos en la imagen. Solo admite el tipo `external_account`, que no
  contiene secretos; una clave de cuenta de servicio o un texto inválido se rechazan sin consultar Firestore. Tiene
  prioridad sobre `GOOGLE_APPLICATION_CREDENTIALS`, que sigue funcionando igual.

### Cambiado
- Plan de migración: registro de F6.8 (backend `3.0.0-alpha.21` desplegado) y del tercer intento de pago con
  Mercado Pago, rechazado por el desafío de identidad del entorno de prueba; planes Pro de demostración activados
  con el comando de respaldo.
- Manual, F7: primera versión del despliegue de ai-service en AWS (ECS Express Mode, imagen copiada a ECR,
  federación de identidades con GCP, Parameter Store, filtro de IP de Cloud NAT, verificación y reversión).
  Usa la variable `GOOGLE_CREDENCIALES_FEDERACION` de esta versión.

## [3.0.0-alpha.21] - 2026-12-19

Precio de referencia en dólares para los planes Pro. El cobro sigue en soles. Solo cambia el backend; sin
migraciones.

### Agregado
- Junto al botón de suscripción (empresa y turista) se muestra el precio aproximado en dólares, con la misma tasa
  referencial del BCRP/SBS que usa el selector de moneda, y el aviso de que el cobro se hace en soles. Sin una tasa
  reciente, solo se muestra el precio en soles.

### Corregido
- Las secciones de plan ya no se convierten con el selector de moneda: con USD elegido, el botón decía un precio
  en dólares aunque Mercado Pago cobra en soles.
- Manual: la función `registros` mostraba las entradas más antiguas de la última hora; ahora muestra las más
  recientes en orden cronológico. Registro de F6.7 en el plan de migración.

## [3.0.0-alpha.20] - 2026-12-19

Planes para turistas: itinerarios personalizados con IA por semana según el plan, con el plan Pro cobrado por
Mercado Pago. Solo cambia el backend (con una migración); no hay secretos nuevos.

### Agregado
- Plan del turista: **Gratis**, 3 itinerarios con IA por semana; **Pro** (S/9.90 al mes), 5 por semana. La semana
  empieza el lunes a las 00:00, hora de Lima. Cuenta cada propuesta generada; una generación fallida no cuenta.
- Tabla `generaciones_ia` (contador semanal persistente) y columnas de plan y suscripción en `usuarios`; la base
  solo permite el plan Pro a los turistas.
- Página «Mi plan» (`/mi-plan`) para el turista: uso de la semana, fecha de renovación, suscripción al plan Pro y
  cancelación. La página del itinerario personalizado muestra cuántos quedan esta semana.
- Opción `--turista` del comando `planes:activar-pro` (correo o ID del turista) como respaldo de demostración.

### Cambiado
- La suscripción con Mercado Pago sirve a empresas y a turistas: la referencia (`organizacion-N` o `usuario-N`)
  indica quién paga, y cada uno se activa solo con el precio de su plan. Mismo webhook y misma firma.
- La cuota semanal se comprueba dentro del bloqueo de generación, antes de llamar a ai-service; se mantienen los
  límites por minuto y por hora.
- El argumento del comando `planes:activar-pro` se llama ahora `suscriptor` (se usa igual, por posición).
- Manual, F6.7: despliegue del backend con la migración.

## [3.0.0-alpha.19] - 2026-12-19

Respaldo para mostrar el plan Pro en una demostración cuando el entorno de prueba de Mercado Pago rechaza los
pagos. Solo cambia el backend.

### Agregado
- Comando `planes:activar-pro {empresa} [--dias=30] [--revertir]`: activa el plan Pro de una empresa (por slug o
  ID) sin pago, o la devuelve a Gratis. No tiene botón en la interfaz; en la nube se ejecuta con el Job
  `backend-tareas`, queda en los registros como activación de demostración y no modifica la suscripción.

### Cambiado
- Plan de migración: registro de F6.4 y F6.5. El flujo con Mercado Pago funciona hasta su página de pago y la
  firma de los avisos se verifica, pero el antifraude del entorno de prueba (`cc_rejected_high_risk`) rechazó
  todos los pagos con tarjeta.
- Manual, F6.6: uso del comando de respaldo.

## [3.0.0-alpha.18] - 2026-12-19

Corrige la verificación de firma de los avisos de Mercado Pago detrás del gateway. Cambian el backend y el
gateway.

### Corregido
- Todos los avisos de Mercado Pago se rechazaban con 401 en la nube: el gateway reemplaza `X-Request-ID` por su
  propio identificador, y Mercado Pago incluye el suyo en la firma. El gateway reenvía ahora el original en
  `X-Request-ID-Cliente`, y el backend lo usa para verificar la firma (los registros siguen usando el del
  gateway). Se detectó con la simulación de avisos del panel de Mercado Pago.
- Si un aviso no trae `data.id` en la URL, la firma se verifica sin él, como indica Mercado Pago, y el
  identificador del recurso se toma del cuerpo.
- El rechazo de un aviso registra si llegaron la firma, el identificador de la petición y el `data.id` de la URL,
  sin datos secretos.

## [3.0.0-alpha.17] - 2026-12-19

El plan Pro suma la personalización del portal y la edición de los datos de la empresa. Solo cambia el backend,
sin migraciones.

### Cambiado
- Portal: el logo y el color propios se muestran solo con el plan Pro vigente. Con Gratis, o al vencer Pro, el
  portal usa la apariencia de la plataforma; el logo y el color siguen guardados y vuelven al renovar.
- «Mi empresa»: con el plan Gratis los datos se ven pero no se modifican (el formulario queda deshabilitado y el
  guardado responde 403). La plataforma puede corregir cualquier empresa en cualquier plan.
- La caché de portales guarda el plan y lo evalúa en cada petición, y se renueva al sincronizar la suscripción.
- Plan de migración 11.1 y manual F6.4 actualizados.

## [3.0.0-alpha.16] - 2026-12-19

El plan Pro se paga con una suscripción mensual de Mercado Pago (modo de prueba) y se activa solo. Reemplaza la
activación manual de la versión anterior. Solo cambia el backend: el gateway ya reenvía la ruta nueva.

### Agregado
- «Mi empresa» → **Suscribirse al plan Pro (S/99 al mes)**: el backend crea la suscripción en Mercado Pago (API de
  suscripciones sin plan asociado, en soles) y lleva a su página de pago. Se pide el correo de la cuenta de
  Mercado Pago que paga.
- Ruta pública `POST /webhooks/mercadopago`, sin CSRF y con límite por IP. Solo acepta avisos con la firma
  `x-signature` de la clave secreta del webhook; el aviso solo indica qué consultar y el estado se lee de la API,
  así que repetir un aviso no tiene efecto doble. Si la API falla responde 503 y Mercado Pago reintenta.
- Con la suscripción autorizada, la empresa pasa a Pro hasta el próximo cobro más 3 días de gracia; cada cobro
  mensual extiende la fecha. Solo cuentan las suscripciones de una empresa por el precio y la moneda del plan.
- Al volver de la página de pago, la suscripción se sincroniza enseguida, sin esperar al aviso.
- **Cancelar la suscripción**: no hay más cobros y el plan Pro sigue hasta el final del periodo pagado.
- Configuración `MERCADOPAGO_ACCESS_TOKEN` y `MERCADOPAGO_WEBHOOK_SECRET` (opcional en local; sin token, la
  página indica que el pago no está disponible). Pruebas: `SuscripcionMercadoPagoTest`.

### Cambiado
- La plataforma ya no cambia el plan a mano: ve el plan y el estado de la suscripción de cada empresa.
- La migración nueva guarda la suscripción (identificador, estado y próximo cobro) y elimina `pro_solicitado_at`.
- Plan de migración 11.1 y manual (F1.3 y F6.4): Mercado Pago, sus secretos y la configuración del webhook.

### Eliminado
- Solicitud manual del plan Pro y el formulario «Cambiar el plan» de la plataforma.

## [3.0.0-alpha.15] - 2026-12-19

RUC de las empresas y planes por empresa (Gratis y Pro) con activación manual por la plataforma. Solo cambia el
backend y su base: los demás servicios no se tocan.

### Agregado
- RUC de la empresa: obligatorio en el registro público y cuando la plataforma crea una empresa. Se valida el
  formato (11 dígitos, prefijo 10, 15, 17 o 20) y el dígito verificador de SUNAT, sin consultar servicios
  externos; la base lo exige único y con el mismo formato. La empresa lo ve en su configuración y solo la
  plataforma lo corrige. Las empresas anteriores quedan sin RUC hasta que la plataforma lo complete.
- Planes por empresa: **Gratis** (hasta 3 personas activas, una por rol) y **Pro** (hasta 10, S/99 al mes como
  precio referencial). Al crear, reactivar o mover personal se comprueba el límite con la tabla de usuarios
  bloqueada; quien ya está activo puede seguir editándose.
- La empresa solicita el plan Pro desde «Mi empresa»; la plataforma ve la solicitud en el listado de empresas,
  cobra fuera de la aplicación (Yape o transferencia) y activa el plan con fecha de vencimiento. Al vencer, la
  empresa vuelve a los límites de Gratis sin que se desactive a nadie.
- Datos reales de Antonella Tours en `EmpresaSeeder`: RUC, WhatsApp y correo de contacto. En una base ya cargada
  solo se completan los campos vacíos.
- Pruebas: `PlanesEmpresaTest` y `RucValidoTest`.

### Cambiado
- Plan de migración, 11.1: las suscripciones pasan de cuotas de IA para turistas a planes por empresa, según el
  estudio de mercado. La generación con IA sigue siendo solo para turistas.
- Manual, F6.4: despliegue del backend `v3.0.0-alpha.15` con su migración y el seeder de la empresa.

## [3.0.0-alpha.14] - 2026-12-19

Registro de la publicación del inicio de sesión con Google y de la práctica de GKE. Solo cambia la
documentación: en la nube, el backend sigue en `v3.0.0-alpha.13` y los demás servicios en `v3.0.0-alpha.10`.

### Agregado
- Plan de migración, registro de F6.3: el backend se desplegó solo, con la política de privacidad, y la app
  OAuth quedó publicada «En producción». El inicio de sesión se probó con una cuenta fuera de la lista de prueba.
- Plan de migración, registro de F10: prueba puntual en GKE Autopilot con la imagen del gateway (2 pods y un
  balanceador), con capturas y eliminación del clúster en la misma sesión.
- Manual, F10: nombres de las 4 capturas de evidencia.

### Cambiado
- Plan de migración: la decisión «Versión desplegada» indica la versión de cada servicio.

## [3.0.0-alpha.13] - 2026-12-19

Política de privacidad pública, requisito de Google para publicar el inicio de sesión con Google.

### Agregado
- Página `/privacidad`, pública y en español e inglés. Indica el responsable (TourismCloud AI), los datos que se
  recogen (de la cuenta, de Google, de uso y técnicos, con las cookies necesarias) y para qué se usan. Incluye la
  declaración de uso limitado de los datos recibidos de las API de Google, los proveedores que tratan datos, los
  plazos de conservación y los derechos según la Ley N.° 29733. El correo de contacto es `MAIL_FROM_ADDRESS`; sin
  un remitente configurado, no se muestra.
- Enlace «Política de privacidad» en el pie de página y en las pantallas de inicio de sesión y registro.
- Manual, F6.3: despliegue de solo el backend con la versión nueva y publicación de la app OAuth.

### Cambiado
- El pie de página ya no muestra «Proyecto académico»: ahora dice
  `© año TourismCloud AI · Política de privacidad · versión`.

## [3.0.0-alpha.12] - 2026-12-19

Dominio propio: la aplicación en la nube se publica en `https://tourismai.cloud`. Solo cambia la documentación;
en la nube sigue funcionando la imagen de `v3.0.0-alpha.10`.

### Agregado
- Manual, F6.2 «Dominio propio (opcional)»: verificación del dominio en Google Search Console, asignación de la
  raíz y de `www` al gateway con la asignación de dominios de Cloud Run, registros DNS en el proveedor (con las
  particularidades de OVH), espera del certificado gestionado y cambio de la URL pública en servicios, Jobs, clave
  de Maps y cliente OAuth.
- Plan de migración: registro de F6.2 (verificaciones, inicio de sesión, mapas y Newman con 53 peticiones y 262
  aserciones sin fallos sobre el dominio) y decisión «Dirección pública».

### Cambiado
- Plan de migración: la fila «HTTPS» de los cambios respecto a la versión 1.0 pasa a «HTTPS y dominio».

## [3.0.0-alpha.11] - 2026-12-19

Despliegue en Google Cloud ejecutado (fases F0 a F6, F8 y F9) y documentado. Solo cambia la documentación: en la
nube sigue funcionando la imagen de `v3.0.0-alpha.10`.

### Agregado
- Registro de ejecución en el plan de migración (sección 10): fecha, resultado y desviaciones de cada fase, con
  las pruebas de aceptación PA1 (Newman: 53 peticiones y 262 aserciones sin fallos), PA3, PA4, PA5, PA8, PA9,
  PA10, PA11 y PA17 superadas.
- Manual, F6.1: cliente OAuth y clave de Maps propios del proyecto. La clave queda restringida a la URL pública
  y a las APIs Maps JavaScript, Places y Routes, y su valor pasa a Secret Manager sin mostrarse.
- Manual, F9.3: restauración a un punto en el tiempo en una instancia temporal, con un Job que compara la base
  original y la copia mediante una huella de los conteos de filas.
- Manual, F10: prueba puntual de GKE Autopilot con la imagen del gateway, las capturas de evidencia y la
  eliminación del clúster en la misma sesión.

### Corregido
- Manual: cuenta de servicio `tc-ai-service` (el ID exige de 6 a 30 caracteres) y espera entre creaciones por la
  cuota por minuto; reintento de la conexión privada de servicios en proyectos nuevos.
- Manual: clave `SESSION_DRIVER` duplicada en las variables del backend; límite de líneas al leer los registros
  de los Jobs; columna de la lista de ejecuciones.
- Manual: 512 MiB para el gateway, el mínimo de la segunda generación de Cloud Run.
- Manual: reintento del seeder de itinerarios ante el arranque en frío del catálogo.
- Manual: `--color off` en Newman 6, que no acepta `--no-color`, y lectura del resumen desde el final de los
  registros.
- Manual: verificación del mantenimiento filtrada por Job; pausa y reanudación de las tareas de Cloud Scheduler
  junto con Cloud SQL.

## [3.0.0-alpha.10] - 2026-12-16

Preparación del despliegue en Google Cloud (fase A): cambios de código para la nube y documentación para ejecutar
el despliegue a mano desde Cloud Shell.

### Agregado
- Manual de despliegue (`docs/migracion/manual-de-despliegue.md`) con los comandos de cada fase (F0 a F9) para
  Cloud Shell, y versión inicial del plan de migración (`plan-de-migracion-v1.md`) para comparar.
- `cloudbuild.yaml`: construye las 6 imágenes en Cloud Build con la etiqueta de la versión.
- Imagen `docker/postgres/cloud-sql`: prepara Cloud SQL con el administrador de la instancia (que no es
  superusuario): una base por servicio, un rol dueño para migraciones y datos, y un rol de aplicación
  (`<servicio>_app`) que no puede crear, alterar ni borrar tablas, con sus cupos de conexiones. Es repetible.
- `DATOS_DEMO`: permite cargar los datos de demostración fuera de local (demostración en la nube); en ese caso
  `DEMO_PASSWORD` es obligatoria.
- Gateway: `GATEWAY_CLAVE_SERVICIO`. Con la cabecera `X-Clave-Servicio` correcta, un servicio de confianza
  (ai-service desde AWS) no queda sujeto al límite por IP; el gateway no reenvía la cabecera. ai-service la envía
  con `CONTEXTO_CATALOGO_CLAVE_GATEWAY`, solo por HTTPS.

### Cambiado
- ai-service obtiene el acceso a Firestore real sin archivo de clave: en Cloud Run, con la cuenta de servicio del
  propio servicio; con `GOOGLE_APPLICATION_CREDENTIALS`, con una clave o una configuración de federación de
  identidades (AWS). El token se reutiliza hasta poco antes de vencer.
- Plan de migración 2.0: mismas nueve secciones que la versión inicial, con lo que cambió en cada una, ejecución
  manual con el manual de despliegue, roles de base de datos separados y registro de la preparación local.
- Colección de Newman: la contraseña de las cuentas de demostración es la variable `demoPassword` (por defecto
  `password`), para probar también la demostración en la nube.

## [3.0.0-alpha.9] - 2026-12-16

### Eliminado
- Archivos de configuración para asistentes de código en `backend/`: `.claude/` y `.agents/` (skills), `CLAUDE.md`,
  `AGENTS.md`, `boost.json` y `.mcp.json`, y sus exclusiones en los `.dockerignore`.
- Dependencias de desarrollo `laravel/boost` y `laravel/pao` del backend (y las que solo ellas usaban). Las pruebas
  vuelven a la salida normal de PHPUnit.
- Carpeta `frontend/`: solo describía una SPA que no se implementó (las pantallas son Blade en el backend).
- Restos de la plantilla de Laravel en catalogo-service, itinerary-service y ai-service: vista de bienvenida, CSS y
  JS de ejemplo, `package.json`, `vite.config.js`, `VITE_APP_NAME` y los pasos de npm de sus scripts de Composer.

### Cambiado
- La raíz (`/`) de cada microservicio responde un JSON con el nombre y la versión del servicio en lugar de la página
  de bienvenida de Laravel.
- README: la tabla de carpetas incluye `docker/` y `scripts/`.

## [3.0.0-alpha.8] - 2026-12-15

### Añadido
- `URL_PUBLICA` en el `.env` de Docker: la dirección con la que se abre el sistema en un servidor. Arma las URL de
  las imágenes del catálogo, los enlaces de los correos y el retorno del login con Google, que antes estaban fijos
  en `http://localhost:8080` y solo funcionaban en el propio equipo. Sin definirla, todo sigue en `localhost`.
- `DEMO_PASSWORD`: contraseña de las cuentas de demostración (al menos 12 caracteres). Sin definirla sigue siendo
  `password`, solo para un equipo local. En una base ya cargada, el seeder cambia solo las cuentas que aún tienen
  `password`.
- README: «Publicar en un servidor con Docker», con las variables obligatorias, los requisitos medidos (RAM y
  disco), los datos que pierde el emulador de Firestore y los comandos de respaldo y restauración, probados con
  una base y un volumen temporales.

### Cambiado
- El README aclara que la instalación sin Docker levanta solo el backend, y corrige la versión vigente.

## [3.0.0-alpha.7] - 2026-12-15

### Añadido
- El seeder de la empresa carga el logo de Antonella Tours (`database/seeders/recursos/antonella-tours-logo.png`)
  en el disco de logos configurado (local, volumen de Docker o Cloud Storage):
  - Aplica las reglas del panel (PNG, JPG o WebP, hasta 1 MB y 1024×1024 px) y falla con un mensaje claro si
    el archivo no las cumple.
  - No reemplaza un logo subido desde «Mi empresa»; si el archivo de `logo_ruta` se perdió, lo restaura.
  - El nombre sale del contenido del archivo: repetir el seeder no deja copias.

## [3.0.0-alpha.6] - 2026-12-15

### Añadido
- Calendario de viajes para las empresas:
  - El turista envía su plan a la agencia desde el detalle del itinerario. Requiere fecha de inicio desde hoy
    (hora de Perú), al menos una visita y el destino activo. Antes de enviarlo acepta que la agencia vea su
    nombre, su correo y el plan con sus fechas, y puede dejar un teléfono o WhatsApp opcional.
  - El plan enviado pasa al estado `confirmado`: no se edita ni se elimina. El turista puede retirar el envío
    antes de la fecha de inicio y vuelve a `guardado`.
  - `/operador/calendario` (destinos asignados al operador) y `/admin/calendario` (toda la empresa): vista
    mensual de lunes a domingo con una barra por viaje y color por estado, vista semanal con las visitas y sus
    horas, filtros por estado (y por destino para el administrador) y lista en el móvil.
  - Detalle del viaje con el contacto (enlace de WhatsApp), las fechas, el presupuesto y las visitas por día.
    El personal lo marca como atendido (queda quién y cuándo) o lo cancela con un motivo de 10 a 500
    caracteres que el turista ve en su plan.
  - Tarjeta «Próximos viajes (7 días)» con los pendientes de atender, en el calendario y en el panel del
    administrador.
  - Correos: viaje nuevo al operador asignado al destino (o a los administradores si no tiene uno) y
    cancelación al turista, en el idioma de la empresa. Si el correo falla, la acción se registra igual y
    queda una constancia en el log, sin datos personales.
- itinerary-service: `POST` y `DELETE /api/turista/itinerarios/{id}/envio`, y `GET /api/empresa/itinerarios/calendario`,
  `GET /api/empresa/itinerarios/{id}`, `PATCH …/atendido` y `PATCH …/cancelacion` para el operador y el
  administrador. El nombre y el correo del turista los agrega el backend; no viajan a itinerary-service.
- catalogo-service: filtro `asignados=1` en la consulta interna de destinos (los del operador de la identidad
  firmada) y `operador_id` en la respuesta de esa consulta.
- Pruebas: envío, bloqueo, alcance del operador y del administrador, rangos del calendario, atender y cancelar
  en itinerary-service; calendario, consentimiento, correos y enriquecimiento en el backend. El barrido de
  aislamiento cubre las rutas nuevas, y Newman suma el envío, el calendario, la atención, el intento de Andes
  y el retiro (53 pasos). Matriz de AD-02 actualizada.

### Cambiado
- Las confirmaciones del detalle del itinerario (enviar, retirar el envío, eliminar el itinerario y quitar una
  visita) y la cancelación de un viaje por la agencia usan ventanas propias centradas en lugar del mensaje del
  navegador. Componente reutilizable `x-dialogo-confirmacion`.

### Corregido
- Las páginas de inicio de sesión y de registro de empresas no permitían desplazarse: el formulario quedaba
  cortado en pantallas bajas (incluido el botón de Google).
- El encabezado del portal principal mostraba una empresa por defecto; ahora muestra TourismCloud AI hasta que
  el visitante elige una empresa.

## [3.0.0-alpha.5] - 2026-12-15

### Cambiado
- Precios y horarios del catálogo de demostración (tabla en el README, «Datos de prueba»):
  - Paquetes de Antonella Tours con precio por persona (S/ 35 a S/ 80) en lugar de 0, que se mostraba como
    «Gratuita» y dejaba los presupuestos en S/ 0. Los atractivos de Chimbote siguen gratuitos (espacios
    públicos); Laguna Parón, de la agencia Andes, cuesta S/ 30.
  - Rango de precio propio de cada establecimiento (el Salón de la Causa pasa a «Bajo»).
  - Horarios por día en lugar del mismo horario toda la semana: salidas grupales solo el fin de semana,
    la Catedral cierra antes el domingo, el Salón de la Causa cierra los lunes y la agencia, los domingos.
  - Sobre una base existente, el seeder actualiza solo los registros que conservan los valores de la
    carga inicial; respeta lo cambiado desde los paneles.
- El itinerario de demostración empieza un martes y sigue los horarios nuevos.

## [3.0.0-alpha.4] - 2026-12-15

### Añadido
- Pruebas de aislamiento entre empresas en todos los servicios (matriz en AD-02):
  - Barrido automático de las rutas de catalogo-service e itinerary-service: con un recurso de otra empresa
    (o de otro turista) la respuesta es idéntica a la de un identificador inexistente, ningún dato cambia y
    los listados no muestran datos ajenos. Toda ruta nueva debe barrerse o excluirse con un motivo.
  - Backend: la identidad firmada lleva siempre la empresa del usuario (aunque navegue por otro portal o
    añada `?organizacion_id=` a la URL), el turista firma sin empresa y las rutas de usuarios y empresas no
    distinguen un recurso ajeno de uno inexistente.
  - ai-service: la propuesta de otro turista o de otra empresa responde igual que una inexistente, y el
    backend no llega a aceptarla.
- Carpeta «6. Aislamiento entre empresas» en la colección de Newman: identidades de la agencia Andes contra
  recursos reales de Antonella, con el sistema completo en Docker (44 peticiones y 214 aserciones).

### Seguridad
- Un 404 ya no revela el modelo ni el identificador buscado (`No query results for model [...] 999999`) en
  catalogo-service, itinerary-service y las respuestas JSON del backend: todos responden «Recurso no
  encontrado.». La moderación de reseñas respondía distinto según la reseña existiera en otra empresa o no.
- El itinerario de otro turista, y sus visitas, responden 404 en vez de 403: el 403 confirmaba que el
  identificador existía.
- En las rutas de la plataforma (`/plataforma/empresas/{empresa}`), el rol se comprueba antes de buscar la
  empresa: un administrador de empresa recibía 403 si existía y 404 si no, y así podía descubrir empresas
  pendientes de aprobación.

## [3.0.0-alpha.3] - 2026-12-15

### Añadido
- Registro de empresas por autoservicio (`/registro-empresa`), enlazado desde la lista de empresas y el login:
  - La empresa queda **pendiente** y su administrador recibe un enlace firmado (60 minutos) para confirmar
    su correo; puede pedir otro en `/registro-empresa/reenviar`.
  - Al confirmar el correo, los administradores de la plataforma reciben un aviso. Revisan las solicitudes
    en `/plataforma/empresas?estado=pendiente` y las **aprueban** (el portal se publica y su administrador
    puede entrar) o las **rechazan** con un motivo que se envía por correo.
  - Mientras tanto la empresa no aparece en `/`, su portal responde 404 y el login explica el estado:
    correo sin confirmar, en revisión o rechazada.
  - Protección: límite de envíos por correo y por IP (también en el gateway), campo trampa contra bots y la
    misma respuesta si el correo ya tiene cuenta (su dueño recibe un aviso). Los nombres no admiten
    caracteres que formen enlaces en los correos.
  - El mantenimiento horario borra las solicitudes sin confirmar después de 7 días y las rechazadas
    después de 30, con sus cuentas.
- Correo real por SMTP (variables `MAIL_*`, tiempo de espera `MAIL_TIMEOUT`), con plantillas en español e
  inglés. El código de recuperación de contraseña usa la nueva plantilla.
- Mailpit en `docker-compose` (http://localhost:8025): captura el correo en local salvo que `.env` defina un
  servidor SMTP real.

### Cambiado
- `organizaciones.estado` admite `pendiente` y `rechazada`, y guarda quién revisó la solicitud, cuándo y el
  motivo del rechazo. Activar o desactivar solo aplica a empresas ya aprobadas.
- Al entrar con Google, si la cuenta es de una solicitud de empresa, se toma el correo como confirmado y se
  avisa a la plataforma.

## [3.0.0-alpha.2] - 2026-12-14

### ⚠️ Cambios incompatibles
- El catálogo público se mueve a `/e/{empresa}/catalogo/...`. Las direcciones anteriores `/catalogo/...`
  redirigen (301) al portal de la empresa inicial, con la misma consulta.
- La portada pasa de `/` a `/e/{empresa}`; `/` lista ahora las empresas activas.

### Añadido
- Configuración por empresa ([AD-02](docs/arquitectura/multinube-y-multiempresa.md)): dirección del portal
  (`slug`), logo, idioma predeterminado, color principal, WhatsApp y correo de contacto.
  - El administrador de la empresa la edita en `/admin/empresa` (enlace «Mi empresa»); el administrador de la
    plataforma, la de cualquier empresa, y es el único que cambia el `slug`.
  - El color debe tener un contraste de al menos 4.5 con el texto blanco (WCAG AA); el logo, ser PNG, JPG o
    WebP de hasta 1 MB y 1024 px (sin SVG).
  - Los logos se guardan en el disco `EMPRESAS_DISCO` (por defecto `local`) y se sirven desde
    `/e/{empresa}/logo`; en Docker, en el volumen `backend-archivos`.
- Portal de cada empresa (`/e/{empresa}`): portada y catálogo público con solo los datos de esa empresa, su
  logo, su color y un botón de WhatsApp. Una empresa inexistente o desactivada responde 404.
- La sesión recuerda el último portal visitado: el turista sigue viendo esa empresa en sus páginas.
- Idioma de la interfaz: el elegido por el visitante; si no eligió, el de la empresa; si no, español.
- Al generar un itinerario con IA, el backend envía la empresa del portal (`organizacion_id`) y ai-service
  consulta el catálogo de esa empresa. La empresa de la identidad firmada, si la hay, prevalece.

## [3.0.0-alpha.1] - 2026-12-14

### ⚠️ Cambios incompatibles
- Nuevo rol `administrador_plataforma`. El rol `administrador` pasa a ser el administrador **de una empresa**:
  un administrador sin empresa ya no es válido (la migración se detiene y lista las cuentas que lo incumplen).
- La configuración de IA se mueve de `/admin/ia/configuracion` a `/plataforma/ia/configuracion`, y en ai-service
  `/api/ia/admin/configuracion` solo acepta al administrador de la plataforma.
- Una empresa con personal ya no puede borrarse (antes su personal quedaba sin empresa): se desactiva.

### Añadido
- Roles de plataforma y de empresa:
  - **Administrador de la plataforma** (sin empresa): registra empresas con su primer administrador, las
    activa o desactiva (`/plataforma/empresas`), gestiona a todos los usuarios, configura la IA, modera todas
    las reseñas, consulta todos los destinos y crea preferencias en nombre de un turista.
  - **Administrador de empresa**: gestiona solo al personal de su empresa (administradores, operadores y
    proveedores), sus destinos y las reseñas de sus recursos.
  - Restricción en la base de datos: el personal (administrador, operador, proveedor) siempre tiene empresa;
    el turista y el administrador de la plataforma nunca.
  - No se puede desactivar, degradar ni eliminar al último administrador activo de una empresa ni de la
    plataforma.
  - El personal de una empresa desactivada no inicia sesión, pierde la sesión abierta y los servicios no
    reciben su identidad.
  - El operador asignado a un destino debe ser de la misma empresa que el administrador.
  - Comando `php artisan plataforma:crear-administrador {email}` para crear el administrador de la plataforma
    en cualquier entorno, sin contraseñas fijas en los seeders.
  - Catálogo, itinerary y ai-service reconocen el nuevo rol; el catálogo además comprueba el rol en la gestión
    de destinos y en la moderación.
  - En local: cuenta `plataforma@tourismcloud.test`; la proveedora de prueba pasa a la agencia Andes y se
    elimina la organización de prueba «Sur».
- Versionamiento de la plataforma: `version.env`, `GET /api/version`, versión en el pie de página y en los
  contratos OpenAPI, y este historial.
- Datos por empresa ([AD-02](docs/arquitectura/multinube-y-multiempresa.md), revisada):
  - La identidad firmada lleva la empresa del usuario (claim `org`) hacia catálogo e itinerary, como ya hacía
    hacia ai-service.
  - Destinos, atractivos, establecimientos, actividades, rutas e itinerarios pertenecen a una empresa
    (`organizacion_id`). Cada empresa solo ve y modifica lo suyo; un recurso de otra empresa responde 404.
  - Los paneles de operador y proveedor exigen una cuenta de empresa.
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

## [2.0.0] - 2026-12-14

Etiqueta `v2.0.0` (commit `aa3c5e4`), último estado antes del SaaS multiempresa.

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
