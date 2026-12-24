# ai-service — TourismCloud AI

Microservicio de Inteligencia Artificial. Genera **itinerarios personalizados** que respetan las
restricciones registradas por el turista (fechas, presupuesto, intereses y horarios) y ordena
**recomendaciones** de atractivos y actividades según sus preferencias.

| | |
| --- | --- |
| **Puerto local** | `8003` |
| **Persistencia** | Firestore (no usa base de datos relacional ni migraciones) |
| **Lo consume** | `backend` |
| **Depende de** | `catalogo-service` (solo endpoints públicos), Gemini / OpenAI, Firestore |

## Cómo genera un itinerario

1. **Interpretación (LLM):** si el turista escribe indicaciones en texto libre, el proveedor LLM las
   convierte en restricciones estructuradas. Proveedor principal configurable (Gemini por defecto),
   proveedor de respaldo (OpenAI) y, si ambos fallan, un **respaldo determinista**.
2. **Catálogo:** obtiene del catálogo los atractivos, actividades y rutas activos del destino.
3. **Optimización:** un optimizador determinista compone las visitas por día.
4. **Validación:** comprueba presupuesto, horarios de apertura, jornada y separación entre visitas.
   El LLM nunca agrega visitas por su cuenta.
5. **Explicación (LLM):** si intervino un proveedor LLM y hay visitas, redacta por qué se eligió la propuesta.
6. **Trazabilidad:** cada solicitud se guarda en Firestore con sus estados
   (`pendiente` → `procesando` → `completada` / `fallida`) y el historial de etapas.

El turista revisa la propuesta y, si la acepta, `backend` la guarda en `itinerary-service`.

## Datos que gestiona (Firestore)

| Colección / documento | Contenido |
| --- | --- |
| `solicitudes_ia` | Solicitudes de generación: entrada, estado, resultado, motor e historial. |
| `configuracion_ia/proveedores_llm` | Proveedor principal, respaldo y modelo elegidos por el administrador. |
| `afirmaciones_usadas` | Identificadores de tokens ya usados (protección contra reutilización). Configura una **política TTL** sobre el campo `expira_en` para que se eliminen solos. |

## Autenticación

Todas las rutas exigen una **identidad firmada** por `backend`: un JWT HS256 de un solo uso, válido
30 segundos, destinado a la audiencia `tourismcloud-ai` y ligado al método, la ruta y el hash del
cuerpo de la petición. El servicio no lee sesiones ni cookies y no llama de vuelta al backend.

| Respuesta | Causa |
| --- | --- |
| `401 identidad_no_autenticada` | Falta el token, la firma no es válida, venció o ya se usó. |
| `403 acceso_denegado` | El rol no corresponde a la ruta o la cuenta está inactiva. |
| `503 identidad_no_disponible` | El secreto no está configurado o Firestore no responde. |

## Endpoints

| Método | Ruta | Rol | Descripción |
| --- | --- | --- | --- |
| `POST` | `/api/ia/itinerarios/generar` | turista | Genera una propuesta. El cuerpo incluye `contexto` (preferencias y reglas), que añade `backend`. |
| `GET` | `/api/ia/itinerarios/propuestas/{id}` | turista | Devuelve una propuesta propia completada. |
| `GET` | `/api/ia/itinerarios/propuestas/{id}/establecimientos` | turista | Establecimientos opcionales del destino, fuera del presupuesto calculado. |
| `GET` | `/api/ia/admin/configuracion` | administrador | Lee la configuración de proveedores LLM. |
| `POST` | `/api/ia/admin/configuracion` | administrador | Guarda la configuración (solo modelos autorizados). |
| `POST` | `/api/ia/recomendaciones` | turista | Ordena candidatos por intereses y presupuesto. |
| `GET` | `/up` | — | Comprobación de salud. |

Una propuesta de otro turista o de otra organización responde `404`, sin confirmar que exista.

## Variables de entorno

Copia `.env.example` a `.env`. Las principales:

| Variable | Descripción |
| --- | --- |
| `AI_IDENTIDAD_FIRMADA_SECRET` | Debe ser **igual** a la del `backend`. Mínimo 32 caracteres y distinto de `APP_KEY`. |
| `CONTEXTO_CATALOGO_URL` | Origen del catálogo, sin `/api` (por defecto `http://127.0.0.1:8001`). |
| `LLM_PROVEEDOR`, `LLM_RESPALDO` | `gemini` u `openai`. |
| `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_MODELOS_AUTORIZADOS` | Credencial y modelos permitidos de Gemini (lista separada por comas). |
| `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_MODELOS_AUTORIZADOS` | Igual para OpenAI. |
| `FIREBASE_PROJECT_ID`, `FIRESTORE_DATABASE_ID` | Proyecto y base de Firestore. |
| `GOOGLE_APPLICATION_CREDENTIALS` | Ruta al JSON de la cuenta de servicio con permiso sobre Firestore. |

Genera un secreto con: `php -r "echo bin2hex(random_bytes(32));"`

## Puesta en marcha local

Requisitos: PHP 8.4, Composer 2 y una cuenta de servicio de Google con acceso a Firestore.

```bash
cd ai-service
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --port=8003
```

No ejecutes `php artisan migrate` ni `composer setup` (que lo incluye): este servicio no tiene base de
datos relacional.

## Pruebas

```bash
php artisan test
```

No requieren Firestore ni proveedores LLM: el repositorio y las llamadas HTTP se simulan. Las pruebas
firman cada petición igual que el backend (`tests/TestCase.php`) e incluyen casos de token
reutilizado, cuerpo alterado, audiencia equivocada y token vencido (`IdentidadFirmadaTest`).

## Evaluación experimental

```bash
php artisan itinerarios:comparar --repeticiones=100
```

Compara el compositor inicial (línea base) con el optimizador en escenarios controlados: cobertura,
incumplimientos de restricciones, puntuación y mediana del tiempo de cómputo.
