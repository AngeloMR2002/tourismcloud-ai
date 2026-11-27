#!/bin/sh
# Registra aproximadamente cada segundo las conexiones a PostgreSQL por servicio mientras dura una prueba de carga.
# Uso: sh pruebas-carga/monitor-conexiones.sh <segundos>   (con el sistema levantado)
segundos="${1:-90}"
echo "muestra,backend,catalogo,itinerary"
i=0
while [ "$i" -lt "$segundos" ]; do
    fila=$(docker compose exec -T postgres psql -U postgres -tA -F, -c \
        "select count(*) filter (where usename = 'backend'), count(*) filter (where usename = 'catalogo'),
                count(*) filter (where usename = 'itinerary') from pg_stat_activity")
    echo "$i,$fila"
    i=$((i + 1))
    sleep 1
done
