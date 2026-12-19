# 02 · Núcleo de la aplicación (Fase 1)

Guía de cómo funciona el núcleo y cómo extenderlo. Las decisiones están justificadas en [ADR 0003](decisions/0003-convenciones-del-nucleo.md).

## Ciclo de una petición

```mermaid
flowchart TD
    N["Nginx<br/>(solo /index.php)"] --> I["public/index.php"]
    I --> A["Application::run()"]
    A --> R["Request::capture()"]
    R --> RT["Router::dispatch()<br/>404 / 405"]
    RT --> MW["Middleware global (CSRF)<br/>+ middleware de la ruta"]
    MW --> C["Controlador"]
    C --> S["Servicio"]
    S --> RP["Repositorio (PDO, SQL)"]
    RP --> DB[("MariaDB")]
    C --> PR["PageRenderer → View → plantillas"]
    PR --> RESP["Response"]
    RT -. excepción .-> EH["ErrorHandler<br/>(log privado + página genérica)"]
    MW -. excepción .-> EH
    C -. excepción .-> EH
    EH --> RESP
    RESP --> SH["SecurityHeaders<br/>(CSP, Vary, Cache-Control)"]
    SH --> OUT["send()"]
```

## Mapa de clases (`app/`)

| Capa | Clase | Responsabilidad |
|---|---|---|
| Core | `Application` | Arranque, servicios, ciclo de petición. `handle()` devuelve la respuesta sin enviarla (pruebas) |
| Core | `Env`, `Config`, `Platform` | `.env`, configuración con puntos (`config('app.paths.logs')`), rutas independientes del SO |
| Core | `Container` | Inyección de dependencias con autowiring por tipo |
| Core | `Router`, `Route`, `Middleware` | Rutas con `{param:regex}`, grupos, 404/405, `HEAD`=`GET` |
| Core | `Request`, `Response`, `HttpException` | Entrada/salida HTTP |
| Core | `View`, `PageRenderer` | Plantillas PHP, layout o fragmento según navegación |
| Core | `Session`, `Csrf`, `SecurityHeaders` | Sesión perezosa y segura, CSRF, cabeceras |
| Core | `Database`, `MigrationRunner`, `SqlStatementSplitter` | PDO (UTC, estricto), migraciones versionadas |
| Core | `Logger`, `ErrorHandler` | Log diario en `storage/logs`, errores sin fuga de información |
| Middleware | `CsrfMiddleware` | Exige token en POST/PUT/PATCH/DELETE |
| Controllers | `HomeController`, `HealthController`, `SectionController` | Inicio, `/health`, páginas «próximamente» |
| Services | `SettingsService`, `HealthService`, `BinaryLocator` | Ajustes tipados, estado del sistema, localiza ffmpeg/ffprobe |
| Repositories | `Repository`, `SettingsRepository` | Único lugar con SQL |
| Models | `Setting` | Objeto de valor inmutable |

## Cómo añadir cosas

**Una página nueva**
1. Plantilla `templates/pages/mi-pagina.php` (empieza con `<section class="page …">`; escapa SIEMPRE con `$this->e()`).
2. Controlador en `app/Controllers/` que reciba `PageRenderer` por constructor y devuelva `$this->pages->render('pages/mi-pagina', ['title' => '…', …])`.
3. Ruta en `config/routes.php`. Si la sección ya figuraba en `config/navigation.php`, quita su ruta «próximamente» (el bucle de `routes.php`) o regístrala **antes**.

**Un endpoint JSON**: ruta bajo `/api/…`, el controlador devuelve `Response::json([...])` o un `array`. Las peticiones que modifican estado envían `X-CSRF-Token` (jQuery lo añade solo desde `utils.js`).

**Lógica de negocio**: en un `Service` (constructor con sus repositorios; el contenedor los inyecta). Los controladores no contienen reglas ni SQL.

**Acceso a datos**: clase que extiende `Repository`, solo consultas preparadas (`?` o `:nombre`), devuelve modelos.

**Middleware**: clase que implementa `Middleware`; se aplica por ruta (`$router->get(..., [..], [MiMiddleware::class])`) o por grupo (`$router->group(['middleware' => [...]], …)`). Para que sea global, añadir a `Application::GLOBAL_MIDDLEWARE`.

**Cambio de base de datos**: nuevo fichero `database/migrations/NNNN_descripcion.sql` (nunca editar uno aplicado) → `php scripts/install/migrate.php up`.

**Un ajuste global**: añadirlo en `SettingsService::DEFAULTS` (el tipo sale del valor por defecto).

## Reglas de seguridad ya aplicadas

- Todo SQL con consultas preparadas nativas (`ATTR_EMULATE_PREPARES=false`); prueba de inyección en `DatabaseTest`.
- Escapado HTML por defecto vía `View::e()`; CSP sin código en línea.
- CSRF obligatorio en métodos que modifican estado; sesión con `HttpOnly`, `SameSite=Lax`, `Secure` bajo HTTPS, modo estricto y caducidad.
- Errores 5xx: el usuario ve solo un texto genérico y un código de referencia; el detalle va a `storage/logs/app-AAAA-MM-DD.log`.
- Redirecciones solo a rutas locales; cabeceras con rechazo de saltos de línea; `Host` validado antes de construir URLs.
- El front controller es el único `.php` accesible; ficheros ocultos, `/app`, `/config`, `/storage` no se sirven.

## Pruebas

```bash
composer test                       # 90 pruebas (unitarias + integración)
vendor/bin/phpunit --testsuite Unit # sin base de datos
composer lint                       # comprobación de sintaxis de todo el PHP
```
- Las de integración usan la base **`melenudos_test`** (creada por `04-database.sh`); una guarda aborta si la conexión no apunta a una base `*_test`, y cada prueba restaura el entorno.
- `ApplicationTest` ejecuta el ciclo completo de petición en el proceso (sin servidor web), incluidos errores y CSRF.
- Las pruebas de JavaScript no existen (no hay entorno de pruebas JS sin Node.js): `router.js` se valida en el navegador manualmente (ver informe de la fase).

## Comprobaciones de integración con el servidor

`scripts/install/check-env.sh` comprueba, además del entorno, migraciones al día, `/health`, `/` → 200, ruta inexistente → 404 y que no se sirven ficheros internos.
