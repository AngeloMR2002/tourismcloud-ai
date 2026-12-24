# Imagen de una sola tarea para preparar Cloud SQL (bases, roles y cupos): se ejecuta como Cloud Run Job
# dentro de la VPC. Incluye psql, que también sirve para consultas de verificación desde otro Job.
FROM postgres:16-alpine

COPY --chmod=0755 preparar.sh /usr/local/bin/preparar.sh

# No arranca un servidor PostgreSQL: solo el cliente.
ENTRYPOINT []
CMD ["/usr/local/bin/preparar.sh"]
