# Generado desde config/templates/mariadb/melenudos.cnf.tpl — NO editar el generado.
[mysqld]
# Solo local: MariaDB NUNCA se expone a Internet ni a la red.
bind-address     = 127.0.0.1
skip-name-resolve

character-set-server = utf8mb4
collation-server     = utf8mb4_unicode_ci

default-storage-engine = InnoDB
innodb_buffer_pool_size = 1G
max_connections         = 100

slow_query_log      = 1
slow_query_log_file = @@PROJECT_ROOT@@/storage/logs/mariadb-slow.log
long_query_time     = 1

[client]
default-character-set = utf8mb4
