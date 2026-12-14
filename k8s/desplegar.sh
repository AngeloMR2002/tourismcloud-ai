#!/usr/bin/env bash
# Despliega TourismCloud AI en Kubernetes por fases y espera a que cada una esté lista:
#   datos (PostgreSQL, Firestore, ConfigMaps, volumen) → tareas (límites y migraciones)
#   → servicios (Deployments y CronJobs) → entrada (gateway).
#
# Uso:  k8s/desplegar.sh [entorno] [--sembrar]
#   entorno     carpeta de k8s/ con el kustomization (por defecto: local, Kubernetes de Docker Desktop)
#   --sembrar   carga los datos de demostración (backend → catálogo → itinerarios)
#
# Los Secrets se crean desde el .env de la raíz (el mismo de docker compose): uno por servicio y solo con
# las claves que ese servicio necesita. Nunca se escriben en el repositorio.
set -euo pipefail

RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
cd "$RAIZ"

ENTORNO=local
SEMBRAR=0
for arg in "$@"; do
  case "$arg" in
    --sembrar) SEMBRAR=1 ;;
    -*) echo "Opción desconocida: $arg" >&2; exit 2 ;;
    *) ENTORNO="$arg" ;;
  esac
done

NS=tourismcloud
ESPERA=300s
[ -f "k8s/$ENTORNO/kustomization.yaml" ] || { echo "No existe k8s/$ENTORNO/kustomization.yaml" >&2; exit 1; }
[ -f .env ] || { echo "Falta .env: genéralo con php scripts/generar-env-docker.php" >&2; exit 1; }

paso() { printf '\n==> %s\n' "$*"; }

# Valor de una clave del .env (sin comillas, como lo genera scripts/generar-env-docker.php).
valor() { grep -m1 "^$1=" .env | cut -d= -f2- | tr -d '\r' || true; }

requerida() {
  [ -n "$(valor "$1")" ] || { echo "Falta $1 en .env" >&2; exit 1; }
}
for clave in POSTGRES_PASSWORD BACKEND_DB_PASSWORD CATALOGO_DB_PASSWORD ITINERARY_DB_PASSWORD \
  BACKEND_APP_KEY CATALOGO_APP_KEY ITINERARY_APP_KEY AI_APP_KEY \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET ITINERARY_IDENTIDAD_FIRMADA_SECRET AI_IDENTIDAD_FIRMADA_SECRET; do
  requerida "$clave"
done

# Fichero temporal dentro del repositorio (ruta relativa: kubectl en Windows no entiende /tmp de Git Bash).
TMP="k8s/.secretos.tmp"
trap 'rm -f "$TMP"' EXIT

# aplicar_secreto <nombre> <CLAVE_EN_SECRET=CLAVE_EN_.env>...
aplicar_secreto() {
  local nombre="$1"; shift
  : > "$TMP"
  for par in "$@"; do
    printf '%s=%s\n' "${par%%=*}" "$(valor "${par#*=}")" >> "$TMP"
  done
  kubectl -n "$NS" create secret generic "$nombre" --from-env-file="$TMP" \
    --dry-run=client -o yaml | kubectl apply -f - > /dev/null
  echo "secret/$nombre"
}

RENDER="$(kubectl kustomize --load-restrictor LoadRestrictionsNone "k8s/$ENTORNO")"
aplicar_fase() { printf '%s\n' "$RENDER" | kubectl apply -l "tourismcloud/fase=$1" -f -; }

paso "Contexto: $(kubectl config current-context) · entorno: $ENTORNO"

paso "Namespace y Secrets (desde .env)"
aplicar_fase datos > /dev/null 2>&1 || true   # crea el namespace antes que los Secrets
kubectl get namespace "$NS" > /dev/null
aplicar_secreto postgres-secretos \
  POSTGRES_PASSWORD=POSTGRES_PASSWORD BACKEND_DB_PASSWORD=BACKEND_DB_PASSWORD \
  CATALOGO_DB_PASSWORD=CATALOGO_DB_PASSWORD ITINERARY_DB_PASSWORD=ITINERARY_DB_PASSWORD
aplicar_secreto catalogo-secretos \
  APP_KEY=CATALOGO_APP_KEY DB_PASSWORD=CATALOGO_DB_PASSWORD \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET=CATALOGO_IDENTIDAD_FIRMADA_SECRET
aplicar_secreto itinerary-secretos \
  APP_KEY=ITINERARY_APP_KEY DB_PASSWORD=ITINERARY_DB_PASSWORD \
  ITINERARY_IDENTIDAD_FIRMADA_SECRET=ITINERARY_IDENTIDAD_FIRMADA_SECRET \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET=CATALOGO_IDENTIDAD_FIRMADA_SECRET
aplicar_secreto ai-secretos \
  APP_KEY=AI_APP_KEY AI_IDENTIDAD_FIRMADA_SECRET=AI_IDENTIDAD_FIRMADA_SECRET \
  GEMINI_API_KEY=GEMINI_API_KEY OPENAI_API_KEY=OPENAI_API_KEY
aplicar_secreto backend-secretos \
  APP_KEY=BACKEND_APP_KEY DB_PASSWORD=BACKEND_DB_PASSWORD \
  CATALOGO_IDENTIDAD_FIRMADA_SECRET=CATALOGO_IDENTIDAD_FIRMADA_SECRET \
  ITINERARY_IDENTIDAD_FIRMADA_SECRET=ITINERARY_IDENTIDAD_FIRMADA_SECRET \
  AI_IDENTIDAD_FIRMADA_SECRET=AI_IDENTIDAD_FIRMADA_SECRET \
  GOOGLE_CLIENT_ID=GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET=GOOGLE_CLIENT_SECRET \
  GOOGLE_MAPS_API_KEY=GOOGLE_MAPS_API_KEY

# Configuración del modelo de lenguaje (no secreta): se toma del .env, con los valores por defecto de compose.
kubectl -n "$NS" create configmap ai-llm \
  --from-literal=LLM_PROVEEDOR="$(v=$(valor LLM_PROVEEDOR); echo "${v:-gemini}")" \
  --from-literal=LLM_RESPALDO="$(v=$(valor LLM_RESPALDO); echo "${v:-openai}")" \
  --from-literal=GEMINI_MODEL="$(valor GEMINI_MODEL)" \
  --from-literal=GEMINI_MODELOS_AUTORIZADOS="$(valor GEMINI_MODELOS_AUTORIZADOS)" \
  --from-literal=OPENAI_MODEL="$(valor OPENAI_MODEL)" \
  --from-literal=OPENAI_MODELOS_AUTORIZADOS="$(valor OPENAI_MODELOS_AUTORIZADOS)" \
  --from-literal=FIREBASE_PROJECT_ID="$(v=$(valor FIREBASE_PROJECT_ID); echo "${v:-demo-tourismcloud}")" \
  --dry-run=client -o yaml | kubectl apply -f - > /dev/null
echo "configmap/ai-llm"

# Versión de la plataforma (APP_VERSION), desde la misma fuente que docker-compose.
kubectl -n "$NS" create configmap tourismcloud-version --from-env-file=version.env \
  --dry-run=client -o yaml | kubectl apply -f - > /dev/null
echo "configmap/tourismcloud-version"

paso "Fase datos: PostgreSQL, Firestore, configuración y volumen"
aplicar_fase datos
kubectl -n "$NS" rollout status statefulset/postgres --timeout="$ESPERA"
kubectl -n "$NS" rollout status deployment/firestore --timeout="$ESPERA"

paso "Fase tareas: límites de conexiones y migraciones"
# Los Jobs son inmutables: se borran los de un despliegue anterior para volver a ejecutarlos.
kubectl -n "$NS" delete job -l tourismcloud/fase=tareas --ignore-not-found
aplicar_fase tareas
kubectl -n "$NS" wait --for=condition=complete job -l tourismcloud/fase=tareas --timeout="$ESPERA"

paso "Fase servicios: microservicios, backend y mantenimiento"
previos="$(kubectl -n "$NS" get deployment -l tourismcloud/fase=servicios -o name)"
aplicar_fase servicios
# Si cambió un ConfigMap o Secret, los pods que ya existían no lo ven: se reinician (sin corte, por la estrategia).
for d in $previos; do
  kubectl -n "$NS" rollout restart "$d" > /dev/null
done
for d in catalogo itinerary ai backend; do
  kubectl -n "$NS" rollout status "deployment/$d" --timeout="$ESPERA"
done

paso "Fase entrada: API Gateway"
aplicar_fase entrada
kubectl -n "$NS" rollout status deployment/gateway --timeout="$ESPERA"

if [ "$SEMBRAR" = 1 ]; then
  paso "Datos de demostración (orden: backend → catálogo → itinerarios)"
  for d in backend catalogo itinerary; do
    kubectl -n "$NS" exec "deployment/$d" -- php artisan db:seed --force --no-interaction
  done
fi

paso "Listo"
kubectl -n "$NS" get pods,svc
