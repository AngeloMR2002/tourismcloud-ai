# API Gateway de TourismCloud AI: Nginx con la configuración como plantilla. La misma imagen sirve para
# docker compose (valores por defecto) y para la nube (se cambian solo variables de entorno; ver README).
FROM nginx:1.27-alpine

# Valores por defecto: los de docker compose. Cada uno se puede cambiar al desplegar.
# GATEWAY_PUERTO y GATEWAY_RESOLVER vacíos: se usa PORT (o 80) y el DNS del contenedor, que la imagen detecta.
# NGINX_ENVSUBST_FILTER: solo se sustituyen las variables GATEWAY_*; las de Nginx ($host...) quedan intactas.
ENV GATEWAY_DESTINO_BACKEND=http://backend:8080 \
    GATEWAY_DESTINO_CATALOGO=http://catalogo:8080 \
    GATEWAY_HOST_ENVIADO=publico \
    GATEWAY_PROXIES_CONFIABLES= \
    GATEWAY_CLAVE_SERVICIO= \
    GATEWAY_PUERTO= \
    GATEWAY_RESOLVER= \
    NGINX_ENTRYPOINT_LOCAL_RESOLVERS=1 \
    NGINX_ENVSUBST_FILTER=^GATEWAY_

# Se retira la configuración de ejemplo de la imagen: la genera la plantilla.
RUN rm /etc/nginx/conf.d/default.conf

COPY default.conf.template /etc/nginx/templates/default.conf.template
COPY --chmod=0755 18-gateway.envsh /docker-entrypoint.d/18-gateway.envsh
