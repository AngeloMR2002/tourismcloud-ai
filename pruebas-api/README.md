# Pruebas de API (Postman / Newman)

## Colección `tourismcloud.postman_collection.json`

Se genera desde los contratos OpenAPI de [`docs/api/`](../docs/api) con `generar-coleccion.mjs`. No se edita a
mano: después de cambiar un contrato, se regenera.

```bash
node pruebas-api/generar-coleccion.mjs
# sin Node: docker run --rm -v "${PWD}:/app" -w /app node:22-alpine node pruebas-api/generar-coleccion.mjs
```

| Carpeta | Contenido |
| --- | --- |
| **Flujo de demostración** | 54 peticiones ordenadas con aserciones. Recorre el gateway, la seguridad entre servicios, el ciclo de vida de una actividad, un itinerario manual, la generación y aceptación de una propuesta de IA a través del BFF y el aislamiento entre empresas. Deja los datos como estaban: borra lo que crea. |
| `catalogo-service`, `itinerary-service`, `ai-service`, `backend` | Las 104 operaciones de los contratos, agrupadas como en Swagger UI, con cuerpos de ejemplo. Sirven para explorarlas una a una. |

**Firma automática.** El script de la colección firma cada petición a un microservicio con una identidad
firmada (JWT HS256 de un solo uso), igual que el backend. Esa identidad queda ligada al método, la ruta, el
`Content-Type` y el hash del cuerpo. Elige la cuenta del seeder según la ruta: `/api/operador` usa el
operador; `/api/proveedor` el proveedor; `/api/admin`, `/api/ia/admin` y `/api/moderacion` el administrador;
el resto, el turista. Algunas marcas en el nombre de la petición cambian ese comportamiento:

| Marca | Efecto |
| --- | --- |
| `[sin firma]` | No envía el JWT. |
| `[firma reutilizada]` | Reenvía el JWT de la petición anterior (se espera rechazo: un solo uso). |
| `[firma alterada]` | Firma con un secreto distinto. |
| `[como <rol>]` | Usa otra cuenta: `operador`, `proveedor`, `administrador` o `turista` (Antonella, organización 1), `operadorAndes`, `proveedorAndes` o `administradorAndes` (Andes, organización 2) y `otraTurista`. |
| `[IA]` | Amplía el umbral de tiempo de respuesta ×15. |

**Aserciones de cada paso del flujo:**

- el código esperado;
- que ese código figure en el contrato;
- que el cuerpo cumpla el esquema del contrato para ese código (prueba de contrato);
- que la respuesta llegue en menos de `umbralRespuestaMs` (2 s);
- que lleve `X-Request-ID`.

## Ejecutar con Newman

Con el sistema levantado y los datos de prueba cargados (ver «Ejecutar con Docker» en el README raíz):

```bash
sh pruebas-api/ejecutar-newman.sh
```

El script corre Newman (`postman/newman:6.1.3`) dentro de la red `tourismcloud_interna`, así que no hace falta
publicar puertos. Toma del `.env` raíz los secretos de firma y los pasa solo a esa ejecución. Deja el informe
JSON en `pruebas-api/resultados/newman.json`, excluido de Git y con los secretos sustituidos por `***`.

## Usar la colección en Postman

1. Importa `tourismcloud.postman_collection.json` y `local.postman_environment.json`.
2. En el entorno, copia los valores de `CATALOGO_IDENTIDAD_FIRMADA_SECRET`, `ITINERARY_IDENTIDAD_FIRMADA_SECRET` y
   `AI_IDENTIDAD_FIRMADA_SECRET` del `.env` en `catalogoSecreto`, `itinerarySecreto` y `aiSecreto`. Guárdalos
   solo como valor actual: no se exportan.
3. Levanta el sistema con los puertos internos publicados en `127.0.0.1`:
   `docker compose -f docker-compose.yml -f docker-compose.depuracion.yml up -d`.

## Resultados (Docker Desktop en un portátil de desarrollo)

**15/12/2026 (3.0.0-alpha.4): 44 peticiones y 214 aserciones, sin fallos.** Tiempo de respuesta: mediana
47 ms, p95 516 ms, máximo 644 ms. La ejecución completa tarda 6,3 s. Los tiempos por paso de las carpetas 1
a 5 y 7 son de la primera ejecución (28/11/2026, 29 peticiones y 139 aserciones). Igual que en las pruebas de carga, todo corre en la misma
máquina: los tiempos sirven para comparar, no como capacidad en la nube.

| Paso | Código | Tiempo |
| --- | --- | --- |
| **1. Gateway y catálogo público** | | |
| Listar atractivos por el gateway | 200 | 217 ms |
| Consultar un atractivo por el gateway | 200 | 86 ms |
| Consultar el tipo de cambio (backend; consulta al BCRP) | 200 | 934 ms |
| El gateway solo permite lecturas del catálogo (`POST`) | 403 | 6 ms |
| **2. Seguridad entre servicios** (catalogo-service) | | |
| Sin identidad firmada | 401 | 16 ms |
| Con identidad firmada del operador | 200 | 114 ms |
| Reutilizar el mismo JWT | 401 | 38 ms |
| JWT firmado con otro secreto | 401 | 23 ms |
| Rol sin permiso (turista en una ruta de operador) | 403 | 45 ms |
| **3. Operador: ciclo de vida de una actividad** | | |
| Listar los destinos del operador | 200 | 49 ms |
| Crear una actividad | 201 | 68 ms |
| Rechazar una actividad incompleta | 422 | 36 ms |
| Alternar el estado de la actividad | 200 | 57 ms |
| Eliminar la actividad | 204 | 48 ms |
| **4. Turista: itinerario manual** (itinerary-service → catalogo-service) | | |
| Crear un itinerario | 201 | 349 ms |
| Añadir una visita (consulta el catálogo) | 201 | 137 ms |
| Consultar el itinerario con sus visitas | 200 | 53 ms |
| Eliminar el itinerario | 204 | 53 ms |
| **5. IA y BFF: generar y aceptar una propuesta** | | |
| Ordenar candidatos por intereses (ai-service) | 200 | 291 ms |
| Obtener el contexto del turista (itinerary-service) | 200 | 104 ms |
| Generar una propuesta de itinerario (ai-service → catalogo-service, Firestore) | 201 | 466 ms |
| Abrir el inicio de sesión (token CSRF) | 200 | 60 ms |
| Iniciar sesión como turista | 200 | 608 ms |
| Aceptar sin token CSRF | 419 | 20 ms |
| Aceptar la propuesta (BFF → ai-service → itinerary-service) | 200 | 556 ms |
| El itinerario aceptado está en itinerary-service | 200 | 33 ms |
| Eliminar el itinerario aceptado | 204 | 40 ms |
| **6. Aislamiento entre empresas** (identidades de Andes contra recursos de Antonella) | | |
| Atractivos de Antonella (operador de Antonella) | 200 | 57 ms |
| Andes no ve el atractivo de Antonella | 404 | 46 ms |
| Andes no cambia su estado | 404 | 42 ms |
| Andes no lo elimina | 404 | 38 ms |
| El listado de Andes no incluye datos de Antonella | 200 | 49 ms |
| El atractivo sigue intacto | 200 | 51 ms |
| Establecimientos de Antonella (proveedor de Antonella) | 200 | 47 ms |
| Andes no ve el establecimiento de Antonella | 404 | 35 ms |
| El administrador de Andes no ve el destino de Antonella | 404 | 40 ms |
| El portal de Andes no publica el atractivo de Antonella (gateway) | 404 | 26 ms |
| Itinerario de una turista | 201 | 135 ms |
| Otra turista no lo ve | 404 | 30 ms |
| Otra turista no lo elimina | 404 | 37 ms |
| Otra turista no ve la propuesta de IA | 404 | 69 ms |
| La dueña elimina su itinerario | 204 | 47 ms |
| **7. Administración** | | |
| Resumen global de itinerarios | 200 | 36 ms |
| Configuración de proveedores LLM | 200 | 56 ms |

**Qué encontraron las pruebas de contrato.** Las primeras ejecuciones detectaron diferencias reales entre los
contratos generados y las respuestas. Todas se corrigieron en el código que genera los contratos, no en las
pruebas:

- Las operaciones de actividades responden desde un cierre que Scramble no analiza, así que no figuraban
  sus códigos `201`, `204`, `409` ni `422`, ni su formato de error.
- `horarios` es un objeto por día, no un texto.
- Varios campos de cuerpos de ejemplo eran obligatorios pero figuraban como opcionales.
- La configuración LLM, el contexto del turista y los traslados de una propuesta tenían tipos inferidos
  como arreglos genéricos.
