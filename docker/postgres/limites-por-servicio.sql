-- Límites por servicio en el PostgreSQL compartido. Se aplica en cada arranque (servicio
-- postgres-limites de docker-compose); ALTER ROLE es idempotente.
--
-- Al compartir servidor, una avalancha contra un servicio no debe dejar sin conexiones a los demás.
-- Reparto de max_connections = 100: backend 35 + catálogo 30 + itinerary 20 = 85; el resto queda
-- para administración. Cada servicio limita además sus procesos de Apache por debajo de su cupo
-- (APACHE_MAX_WORKERS), de modo que ante un pico las peticiones esperan en Apache en vez de fallar.

\set ON_ERROR_STOP on

ALTER ROLE backend   CONNECTION LIMIT 35;
ALTER ROLE catalogo  CONNECTION LIMIT 30;
ALTER ROLE itinerary CONNECTION LIMIT 20;

-- Ninguna consulta ni transacción abandonada puede retener una conexión indefinidamente.
ALTER ROLE backend   SET statement_timeout = '5s';
ALTER ROLE catalogo  SET statement_timeout = '5s';
ALTER ROLE itinerary SET statement_timeout = '5s';

ALTER ROLE backend   SET idle_in_transaction_session_timeout = '15s';
ALTER ROLE catalogo  SET idle_in_transaction_session_timeout = '15s';
ALTER ROLE itinerary SET idle_in_transaction_session_timeout = '15s';
