#!/bin/sh
# Prepara Cloud SQL para PostgreSQL (o cualquier PostgreSQL 16) para TourismCloud AI. Se ejecuta como Cloud Run
# Job dentro de la VPC, con el usuario administrador de la instancia (en Cloud SQL, «postgres», que no es
# superusuario). Es idempotente: puede repetirse sin perder datos, por ejemplo después de las migraciones.
#
# Por servicio crea:
#   - un rol dueño (backend, catalogo, itinerary): dueño de su base; solo lo usan las migraciones y los seeders;
#   - un rol de aplicación (<servicio>_app): lee y escribe filas, pero no puede crear, alterar ni borrar tablas.
# Ningún rol puede conectarse a la base de otro servicio.
#
# Variables: PGHOST, PGUSER y PGPASSWORD (administrador); BACKEND_DB_PASSWORD, BACKEND_APP_DB_PASSWORD,
# CATALOGO_DB_PASSWORD, CATALOGO_APP_DB_PASSWORD, ITINERARY_DB_PASSWORD e ITINERARY_APP_DB_PASSWORD.
set -eu

: "${PGHOST:?Falta PGHOST}" "${PGUSER:?Falta PGUSER}" "${PGPASSWORD:?Falta PGPASSWORD}"

preparar() {
    servicio="$1"
    base="$2"
    clave_duenio="$3"
    clave_app="$4"
    cupo_app="$5"

    [ "${#clave_duenio}" -ge 16 ] && [ "${#clave_app}" -ge 16 ] \
        || { echo "preparar: las contraseñas de $servicio deben tener al menos 16 caracteres" >&2; exit 1; }

    echo "preparar: $servicio"
    psql -v ON_ERROR_STOP=1 --dbname postgres \
        -v servicio="$servicio" -v app="${servicio}_app" -v base="$base" \
        -v clave_duenio="$clave_duenio" -v clave_app="$clave_app" -v cupo_app="$cupo_app" <<'SQL'
SELECT format('CREATE ROLE %I LOGIN', :'servicio')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = :'servicio') \gexec
SELECT format('CREATE ROLE %I LOGIN', :'app')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = :'app') \gexec

ALTER ROLE :"servicio" WITH LOGIN NOCREATEDB NOCREATEROLE PASSWORD :'clave_duenio' CONNECTION LIMIT 3;
ALTER ROLE :"app" WITH LOGIN NOCREATEDB NOCREATEROLE PASSWORD :'clave_app' CONNECTION LIMIT :cupo_app;

-- Ninguna consulta ni transacción abandonada retiene una conexión indefinidamente (las migraciones pueden tardar más).
ALTER ROLE :"app" SET statement_timeout = '5s';
ALTER ROLE :"app" SET idle_in_transaction_session_timeout = '15s';
ALTER ROLE :"servicio" SET idle_in_transaction_session_timeout = '60s';

-- PostgreSQL 16: para crear una base a nombre de otro rol y fijar sus privilegios por defecto, el administrador
-- debe poder actuar como ese rol.
GRANT :"servicio" TO CURRENT_USER;

SELECT format('CREATE DATABASE %I OWNER %I', :'base', :'servicio')
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = :'base') \gexec

REVOKE ALL ON DATABASE :"base" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"base" TO :"servicio";
GRANT CONNECT ON DATABASE :"base" TO :"app";

\connect :"base"
GRANT USAGE ON SCHEMA public TO :"app";
-- Tablas que creen las migraciones a partir de ahora (las crea el rol dueño)...
ALTER DEFAULT PRIVILEGES FOR ROLE :"servicio" IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"app";
ALTER DEFAULT PRIVILEGES FOR ROLE :"servicio" IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO :"app";
-- ...y las que ya existan si el script se repite después de migrar.
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO :"app";
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO :"app";
SQL
}

# Reparto de max_connections = 100: aplicación 35 + 30 + 20 = 85 y 3 por rol dueño = 9 (ver el plan de migración, 2.1).
preparar backend   tourism_backend   "${BACKEND_DB_PASSWORD:?}"   "${BACKEND_APP_DB_PASSWORD:?}"   35
preparar catalogo  tourism_catalogo  "${CATALOGO_DB_PASSWORD:?}"  "${CATALOGO_APP_DB_PASSWORD:?}"  30
preparar itinerary tourism_itinerary "${ITINERARY_DB_PASSWORD:?}" "${ITINERARY_APP_DB_PASSWORD:?}" 20

psql -v ON_ERROR_STOP=1 --dbname postgres -Atc "SHOW max_connections" | sed 's/^/preparar: max_connections = /'
echo 'preparar: listo'
