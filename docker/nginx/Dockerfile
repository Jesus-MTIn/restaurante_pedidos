# Proxy inverso NGINX para la práctica 4.3.
FROM nginx:1.27-alpine

# curl se usa para comprobar comunicación interna proxy -> backend.
RUN apk add --no-cache curl

# La configuración se monta desde docker/nginx/default.conf en compose.
