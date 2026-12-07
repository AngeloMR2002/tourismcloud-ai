#!/usr/bin/env bash
# Elimina el despliegue completo, incluidos los datos (volúmenes de PostgreSQL y de archivos del catálogo).
# No afecta a docker compose: sus volúmenes son otros.
set -euo pipefail
kubectl delete namespace tourismcloud --ignore-not-found --wait=true
