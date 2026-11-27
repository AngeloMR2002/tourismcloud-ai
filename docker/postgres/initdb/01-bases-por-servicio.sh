#!/bin/sh
# Crea una base y un usuario por microservicio en un mismo servidor PostgreSQL.
# Cada usuario es dueño solo de su base y no puede conectarse a las de los demás:
# el aislamiento de datos lo garantiza PostgreSQL, no una convención.
# Se ejecuta una sola vez, cuando el volumen de datos está vacío.
set -eu

crear_base() {
    base="$1"
    usuario="$2"
    clave="$3"

    psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
        -v base="$base" -v usuario="$usuario" -v clave="$clave" <<'SQL'
CREATE ROLE :"usuario" LOGIN PASSWORD :'clave';
CREATE DATABASE :"base" OWNER :"usuario";
REVOKE CONNECT ON DATABASE :"base" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"base" TO :"usuario";
SQL
}

# Nadie salvo el superusuario puede entrar en la base de mantenimiento.
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    -c 'REVOKE CONNECT ON DATABASE postgres FROM PUBLIC;'

crear_base tourism_backend backend "$BACKEND_DB_PASSWORD"
crear_base tourism_catalogo catalogo "$CATALOGO_DB_PASSWORD"
crear_base tourism_itinerary itinerary "$ITINERARY_DB_PASSWORD"
