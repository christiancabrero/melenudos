# Proxy inverso en Ubuntu (Virtualmin) — referencia

> **Estado: Referencia.** El administrador gestionará el acceso externo por su cuenta (DNS, proxy inverso, Cloudflare Tunnel o VPN); esta guía sirve como plantilla de referencia para Nginx. La aplicación funciona igual accediendo directamente por red privada.

Objetivo: el Ubuntu termina HTTPS (Let's Encrypt de Virtualmin) y reenvía al Nginx del Mac mini por la red privada (`http://IP_PRIVADA_MAC:8080`).

En el `.env` del Mac mini: `LISTEN_ADDR=<IP privada del Mac>` y `TRUSTED_PROXY=<IP privada del Ubuntu>`; en el Ubuntu, el firewall solo debe dejar al Mac recibir desde ese Ubuntu en el puerto 8080.

## Nginx en Ubuntu

```nginx
location / {
    proxy_pass http://IP_PRIVADA_MAC:8080;
    proxy_http_version 1.1;
    proxy_set_header Host              $host;
    proxy_set_header X-Real-IP         $remote_addr;
    proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;

    # Audio: dejar pasar Range y no almacenar en disco las respuestas grandes
    proxy_request_buffering off;
    proxy_max_temp_file_size 0;
    client_max_body_size 10m;
}

# SSE (Playflow): sin buffering y con lectura larga
location ^~ /sse/ {
    proxy_pass http://IP_PRIVADA_MAC:8080;
    proxy_http_version 1.1;
    proxy_set_header Connection "";
    proxy_set_header Host              $host;
    proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_buffering off;
    proxy_cache off;
    gzip off;
    proxy_read_timeout 75s;     # > SSE_MAX_DURATION
}
```

## Puntos críticos

1. **`proxy_buffering off` en `/sse/`** — sin él los eventos se retienen y Playflow no funciona.
2. **No cachear audio en el proxy** y no usar `proxy_cache` en rutas autenticadas.
3. **`X-Forwarded-Proto: https`** es lo que hace que PHP sepa que la conexión es segura (cookies `Secure`).
4. Si Virtualmin usa **Apache** en lugar de Nginx: `ProxyPass` + `ProxyPassReverse` y, para SSE, `flushpackets=on` / `ProxyTimeout`. Pendiente de documentar tras probar.
5. El DDNS debe apuntar al Ubuntu; el Mac mini **no** necesita puertos abiertos en el router.
