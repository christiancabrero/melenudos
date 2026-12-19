server {
    listen      @@LISTEN_ADDR@@:@@LISTEN_PORT@@;
    server_name _;

    root  @@PROJECT_ROOT@@/public;
    index index.php;

    access_log @@PROJECT_ROOT@@/storage/logs/nginx-access.log;

    client_max_body_size 10m;   # avatares / portadas

    # IP real del cliente cuando llega por el proxy inverso (Ubuntu).
    set_real_ip_from @@TRUSTED_PROXY@@;
    real_ip_header   X-Forwarded-For;

    # Las cabeceras de seguridad de las páginas (CSP, X-Frame-Options…) las añade la
    # aplicación (App\Core\SecurityHeaders) para que sean idénticas en cualquier servidor.

    # ── Nunca servir ficheros ocultos ni de configuración ───────
    location ~ /\. { deny all; return 404; }

    # ── Recursos estáticos ──────────────────────────────────────
    location /assets/ {
        try_files $uri =404;
        expires 7d;
        add_header Cache-Control "public";
        add_header X-Content-Type-Options nosniff always;
    }

    # ── Front controller ────────────────────────────────────────
    location / {
        try_files $uri /index.php?$query_string;
    }

    location = /index.php {
        include       fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param HTTPS           $melenudos_https;
        fastcgi_pass  melenudos_web;
        fastcgi_read_timeout 60s;
    }

    # Cualquier otro .php directo se rechaza.
    location ~ \.php$ { return 404; }

    # ── SSE (Playflow): pool PHP-FPM dedicado, sin buffering ────
    location ^~ /sse/ {
        include       fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME     /index.php;
        fastcgi_param HTTPS           $melenudos_https;
        fastcgi_pass  melenudos_sse;
        fastcgi_buffering    off;
        fastcgi_read_timeout 60s;   # > SSE_MAX_DURATION
        gzip off;
        add_header X-Accel-Buffering no;
        add_header Cache-Control "no-cache";
    }

    # ── Rutas INTERNAS (solo accesibles vía X-Accel-Redirect) ───
    # PHP autoriza y responde con  X-Accel-Redirect: /internal/music/<ruta-urlencoded>
    # Nginx entrega el fichero con soporte nativo de Range (206).
    location /internal/music/ {
        internal;
        alias @@LIBRARY_PATH@@/;
    }
    location /internal/transcodes/ {
        internal;
        alias @@STORAGE_PATH@@/transcodes/;
    }
    location /internal/covers/ {
        internal;
        alias @@STORAGE_PATH@@/covers/;
        expires 30d;
        add_header Cache-Control "private, immutable";
    }
}
