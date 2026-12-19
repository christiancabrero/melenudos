; Generado desde config/templates/php-fpm/melenudos-sse.conf.tpl — NO editar el generado.
; Pool DEDICADO a Server-Sent Events (Playflow). Ver docs/research/sse-playflow.md
; y docs/decisions/0002. Cada conexión SSE ocupa un worker hasta ~SSE_MAX_DURATION
; segundos y luego el navegador reconecta. Con <10 usuarios 20 workers sobran.

[melenudos-sse]
user  = @@RUN_USER@@
group = @@RUN_GROUP@@

listen       = @@BREW_PREFIX@@/var/run/melenudos-sse.sock
listen.owner = @@RUN_USER@@
listen.group = @@RUN_GROUP@@
listen.mode  = 0660

pm                      = dynamic
pm.max_children         = 20
pm.start_servers        = 2
pm.min_spare_servers    = 2
pm.max_spare_servers    = 6
pm.max_requests         = 200
; Debe ser > SSE_MAX_DURATION. Mata workers colgados.
request_terminate_timeout = 60s

catch_workers_output = yes
clear_env            = yes

php_admin_flag[display_errors]   = off
php_admin_flag[log_errors]       = on
php_admin_value[error_log]       = @@PROJECT_ROOT@@/storage/logs/php-sse-error.log
php_admin_value[error_reporting] = E_ALL

php_admin_value[memory_limit]       = 64M
; El bucle SSE controla su propia duración; el límite protege de bucles locos.
php_admin_value[max_execution_time] = 55
php_admin_flag[expose_php]          = off
; Zona horaria interna SIEMPRE UTC (ADR 0003); la presentación usa APP_TIMEZONE.
php_admin_value[date.timezone]      = UTC

php_admin_value[session.save_path]       = @@PROJECT_ROOT@@/storage/sessions
php_admin_flag[session.use_strict_mode]  = on
php_admin_flag[session.use_only_cookies] = on
php_admin_flag[session.cookie_httponly]  = on
php_admin_value[session.cookie_samesite] = Lax
