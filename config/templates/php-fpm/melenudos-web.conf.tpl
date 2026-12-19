; Generado desde config/templates/php-fpm/melenudos-web.conf.tpl — NO editar el generado.
; Pool para páginas y API. Un worker = una petición corta.

[melenudos-web]
user  = @@RUN_USER@@
group = @@RUN_GROUP@@

listen       = @@BREW_PREFIX@@/var/run/melenudos-web.sock
listen.owner = @@RUN_USER@@
listen.group = @@RUN_GROUP@@
listen.mode  = 0660

pm                      = dynamic
pm.max_children         = 12
pm.start_servers        = 3
pm.min_spare_servers    = 2
pm.max_spare_servers    = 5
pm.max_requests         = 500
request_terminate_timeout = 60s

catch_workers_output = yes
clear_env            = yes

; ── Errores: a fichero privado, nunca al usuario ────────────────
php_admin_flag[display_errors]   = off
php_admin_flag[log_errors]       = on
php_admin_value[error_log]       = @@PROJECT_ROOT@@/storage/logs/php-web-error.log
php_admin_value[error_reporting] = E_ALL

; ── Recursos ────────────────────────────────────────────────────
php_admin_value[memory_limit]       = 128M
php_admin_value[max_execution_time] = 30
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size]       = 12M
; Zona horaria interna SIEMPRE UTC (ADR 0003); la presentación usa APP_TIMEZONE.
php_admin_value[date.timezone]       = UTC
php_admin_flag[expose_php]           = off

; ── Sesiones seguras (cookie Secure la fija la app según APP_URL) ─
php_admin_value[session.save_path]        = @@PROJECT_ROOT@@/storage/sessions
php_admin_flag[session.use_strict_mode]   = on
php_admin_flag[session.use_only_cookies]  = on
php_admin_flag[session.cookie_httponly]   = on
php_admin_value[session.cookie_samesite]  = Lax
php_admin_value[session.gc_maxlifetime]   = 1209600
