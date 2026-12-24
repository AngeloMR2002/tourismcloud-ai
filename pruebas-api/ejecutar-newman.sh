#!/bin/sh
# Ejecuta el «Flujo de demostración» de la colección con Newman, dentro de la red de docker-compose.
#
#   sh pruebas-api/ejecutar-newman.sh            (con el sistema levantado y los datos de prueba cargados)
#
# Lee los secretos de firma del .env de la raíz y los pasa solo a esta ejecución: no se guardan en ningún
# archivo versionado. Deja el informe JSON en pruebas-api/resultados/ (excluido de Git).
set -eu
cd "$(dirname "$0")/.."

leer() { sed -n "s/^$1=//p" .env | tail -n 1 | tr -d '\r"'; }

carpeta="$PWD/pruebas-api"
if command -v cygpath >/dev/null 2>&1; then carpeta="$(cygpath -m "$carpeta")"; fi
mkdir -p pruebas-api/resultados

codigo=0
MSYS_NO_PATHCONV=1 docker run --rm --network tourismcloud_interna -v "$carpeta:/etc/newman" postman/newman:6.1.3 \
    run tourismcloud.postman_collection.json --folder "Flujo de demostración" -e local.postman_environment.json \
    --env-var gatewayUrl=http://gateway \
    --env-var catalogoUrl=http://catalogo:8080 \
    --env-var itineraryUrl=http://itinerary:8080 \
    --env-var aiUrl=http://ai:8080 \
    --env-var "catalogoSecreto=$(leer CATALOGO_IDENTIDAD_FIRMADA_SECRET)" \
    --env-var "itinerarySecreto=$(leer ITINERARY_IDENTIDAD_FIRMADA_SECRET)" \
    --env-var "aiSecreto=$(leer AI_IDENTIDAD_FIRMADA_SECRET)" \
    --reporters cli,json --reporter-json-export resultados/newman.json "$@" || codigo=$?

# El informe incluye las variables del entorno: se borran los secretos para poder compartirlo como evidencia.
informe=pruebas-api/resultados/newman.json
if [ -f "$informe" ]; then
    for variable in CATALOGO_IDENTIDAD_FIRMADA_SECRET ITINERARY_IDENTIDAD_FIRMADA_SECRET AI_IDENTIDAD_FIRMADA_SECRET; do
        secreto="$(leer "$variable")"
        [ -n "$secreto" ] || continue
        awk -v s="$secreto" '{ while ((i = index($0, s)) > 0) { $0 = substr($0, 1, i - 1) "***" substr($0, i + length(s)) } print }' \
            "$informe" > "$informe.tmp" && mv "$informe.tmp" "$informe"
    done
fi
exit "$codigo"
