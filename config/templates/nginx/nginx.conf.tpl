# Generado desde config/templates/nginx/nginx.conf.tpl — NO editar el generado.
worker_processes auto;
worker_rlimit_nofile 4096;
pid          @@PROJECT_ROOT@@/storage/run/nginx.pid;
error_log    @@PROJECT_ROOT@@/storage/logs/nginx-error.log warn;

events {
    worker_connections 1024;
}

http {
    include       mime.types;
    default_type  application/octet-stream;

    sendfile           on;
    tcp_nopush         on;
    keepalive_timeout  65;
    server_tokens      off;

    # Compresión: solo texto. El audio y las imágenes ya están comprimidos.
    gzip            on;
    gzip_comp_level 5;
    gzip_min_length 512;
    gzip_vary       on;
    gzip_types      text/plain text/css text/javascript application/javascript
                    application/json image/svg+xml application/xml;

    # Si el proxy (Ubuntu) terminó TLS, PHP debe saber que el cliente usa HTTPS.
    map $http_x_forwarded_proto $melenudos_https {
        default "";
        https   "on";
    }

    # Dos pools PHP-FPM: páginas/API y SSE (conexiones largas aisladas).
    upstream melenudos_web { server unix:@@BREW_PREFIX@@/var/run/melenudos-web.sock; }
    upstream melenudos_sse { server unix:@@BREW_PREFIX@@/var/run/melenudos-sse.sock; }

    include @@PROJECT_ROOT@@/config/generated/nginx/melenudos.conf;
}
