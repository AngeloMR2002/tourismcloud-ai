#!/usr/bin/env bash
# Ejecuta el «Flujo de demostración» de pruebas-api con Newman dentro del clúster (namespace tourismcloud),
# igual que pruebas-api/ejecutar-newman.sh lo hace en la red de docker compose: las pruebas de contrato
# llaman a los microservicios internos, que no se publican fuera del clúster.
#
#   k8s/ejecutar-newman.sh        (tras k8s/desplegar.sh --sembrar)
#
# La colección viaja en un ConfigMap; el pod se borra al terminar. Deja el informe en pruebas-api/resultados/
# con los secretos de firma sustituidos por ***.
set -euo pipefail
# Git Bash (Windows): no convertir las rutas del contenedor (/coleccion, /tmp) en rutas de Windows.
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."

NS=tourismcloud
POD=newman
leer() { sed -n "s/^$1=//p" .env | tail -n 1 | tr -d '\r"'; }
limpiar() {
  kubectl -n "$NS" delete pod "$POD" --ignore-not-found --wait=false > /dev/null
  kubectl -n "$NS" delete configmap newman-coleccion --ignore-not-found > /dev/null
}
trap limpiar EXIT

mkdir -p pruebas-api/resultados
# Por si quedó uno de una ejecución anterior.
kubectl -n "$NS" delete pod "$POD" --ignore-not-found --wait=true > /dev/null
kubectl -n "$NS" create configmap newman-coleccion \
  --from-file=pruebas-api/tourismcloud.postman_collection.json \
  --from-file=pruebas-api/local.postman_environment.json \
  --dry-run=client -o yaml | kubectl apply -f - > /dev/null

# Pod en espera: Newman se lanza con exec para poder copiar después el informe.
kubectl -n "$NS" run "$POD" --image=postman/newman:6.1.3 --restart=Never --overrides='{
  "spec": {
    "enableServiceLinks": false,
    "containers": [{
      "name": "newman", "image": "postman/newman:6.1.3",
      "command": ["sleep", "900"],
      "workingDir": "/etc/newman",
      "volumeMounts": [{"name": "coleccion", "mountPath": "/coleccion"}]
    }],
    "volumes": [{"name": "coleccion", "configMap": {"name": "newman-coleccion"}}]
  }}' > /dev/null
kubectl -n "$NS" wait --for=condition=Ready "pod/$POD" --timeout=180s > /dev/null

codigo=0
kubectl -n "$NS" exec "$POD" -- newman run /coleccion/tourismcloud.postman_collection.json \
  --folder "Flujo de demostración" -e /coleccion/local.postman_environment.json \
  --env-var gatewayUrl=http://gateway:8080 \
  --env-var catalogoUrl=http://catalogo:8080 \
  --env-var itineraryUrl=http://itinerary:8080 \
  --env-var aiUrl=http://ai:8080 \
  --env-var "catalogoSecreto=$(leer CATALOGO_IDENTIDAD_FIRMADA_SECRET)" \
  --env-var "itinerarySecreto=$(leer ITINERARY_IDENTIDAD_FIRMADA_SECRET)" \
  --env-var "aiSecreto=$(leer AI_IDENTIDAD_FIRMADA_SECRET)" \
  --reporters cli,json --reporter-json-export /tmp/newman.json "$@" || codigo=$?

informe=pruebas-api/resultados/newman-k8s.json
kubectl -n "$NS" exec "$POD" -- cat /tmp/newman.json > "$informe" 2> /dev/null || true
for variable in CATALOGO_IDENTIDAD_FIRMADA_SECRET ITINERARY_IDENTIDAD_FIRMADA_SECRET AI_IDENTIDAD_FIRMADA_SECRET; do
  secreto="$(leer "$variable")"
  [ -n "$secreto" ] || continue
  awk -v s="$secreto" '{ while ((i = index($0, s)) > 0) { $0 = substr($0, 1, i - 1) "***" substr($0, i + length(s)) } print }' \
    "$informe" > "$informe.tmp" && mv "$informe.tmp" "$informe"
done
exit "$codigo"
