<?php

declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AlbumController;
use App\Controllers\ArtistController;
use App\Controllers\AuthController;
use App\Controllers\FavoriteController;
use App\Controllers\GenreController;
use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\LibraryController;
use App\Controllers\PlayerController;
use App\Controllers\PlayflowController;
use App\Controllers\PlaylistController;
use App\Controllers\SectionController;
use App\Controllers\SetupController;
use App\Controllers\StatsController;
use App\Controllers\StreamController;
use App\Controllers\UserController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RoleMiddleware;

/**
 * Definición de rutas. Devuelve una función que recibe el Router.
 *
 * Convenciones:
 *  - Páginas HTML en español (/biblioteca, /albumes…); API JSON bajo /api/…
 *  - Cada ruta apunta a [Controlador::class, 'método']; el controlador solo orquesta,
 *    la lógica vive en Services y el SQL en Repositories.
 *  - Los middleware se declaran por ruta o con $router->group().
 */
return static function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/dashboard', [HomeController::class, 'dashboard']);
    $router->get('/health', [HealthController::class, 'index']);

    // ── Instalación inicial (primer arranque sin administrador) ────
    $router->get('/instalacion', [SetupController::class, 'show']);
    $router->post('/instalacion', [SetupController::class, 'store']);

    // ── Autenticación y recuperación de contraseña ─────────────────
    $router->get('/acceso', [AuthController::class, 'showLogin'], [GuestMiddleware::class]);
    $router->post('/acceso', [AuthController::class, 'login'], [GuestMiddleware::class, RateLimitMiddleware::class]);
    $router->post('/salir', [AuthController::class, 'logout']);

    $router->get('/registro', [AuthController::class, 'showRegister'], [GuestMiddleware::class]);
    $router->post('/registro', [AuthController::class, 'register'], [GuestMiddleware::class, RateLimitMiddleware::class]);

    $router->get('/verificar-email', [AuthController::class, 'verifyEmail']);
    $router->post('/verificar-email/reenviar', [AuthController::class, 'resendVerification'], [AuthMiddleware::class, RateLimitMiddleware::class]);

    $router->get('/recuperar-contrasena', [AuthController::class, 'showForgot'], [GuestMiddleware::class]);
    $router->post('/recuperar-contrasena', [AuthController::class, 'sendResetLink'], [GuestMiddleware::class, RateLimitMiddleware::class]);

    $router->get('/restablecer-contrasena', [AuthController::class, 'showReset'], [GuestMiddleware::class]);
    $router->post('/restablecer-contrasena', [AuthController::class, 'resetPassword'], [GuestMiddleware::class, RateLimitMiddleware::class]);

    // ── Biblioteca musical, álbumes, artistas, géneros y portadas ──
    $router->get('/biblioteca', [LibraryController::class, 'index']);
    $router->get('/canciones', [LibraryController::class, 'tracks']);
    $router->get('/albumes', [AlbumController::class, 'index']);
    $router->get('/albumes/{id:\d+}', [AlbumController::class, 'show']);
    $router->get('/artistas', [ArtistController::class, 'index']);
    $router->get('/artistas/{id:\d+}', [ArtistController::class, 'show']);
    $router->get('/generos', [GenreController::class, 'index']);
    $router->get('/generos/{slug}', [GenreController::class, 'show']);
    $router->get('/portadas/{file}', [LibraryController::class, 'cover']);
    $router->get('/logo-sitio', [AdminController::class, 'siteLogo']);
    $router->get('/favicon-sitio', [AdminController::class, 'siteFavicon']);
    $router->post('/admin/favicon', [AdminController::class, 'uploadFavicon'], [AuthMiddleware::class, RoleMiddleware::class]);
    $router->post('/admin/favicon/eliminar', [AdminController::class, 'deleteFavicon'], [AuthMiddleware::class, RoleMiddleware::class]);

    // ── Streaming de audio y reproductor (Fase 4 · Módulos 4 y 5) ──
    $router->get('/cola', [PlayerController::class, 'viewQueue']);
    $router->get('/stream/{id:\d+}', [StreamController::class, 'stream']);
    $router->get('/api/reproductor/estado', [PlayerController::class, 'getState']);
    $router->post('/api/reproductor/estado', [PlayerController::class, 'saveState']);
    $router->get('/api/reproductor/resolver-cola', [PlayerController::class, 'resolveQueueTracks']);
    $router->post('/api/reproductor/resolver-cola', [PlayerController::class, 'resolveQueueTracks']);
    $router->post('/api/reproductor/evento', [PlayerController::class, 'recordPlayEvent']);

    // ── Listas de reproducción (Fase 4 · /listas) ────────────────
    $router->get('/listas', [PlaylistController::class, 'index']);
    $router->get('/listas/{id:\d+}', [PlaylistController::class, 'show']);
    $router->post('/listas/crear', [PlaylistController::class, 'create'], [AuthMiddleware::class]);
    $router->post('/listas/{id:\d+}/editar', [PlaylistController::class, 'update'], [AuthMiddleware::class]);
    $router->post('/listas/{id:\d+}/eliminar', [PlaylistController::class, 'delete'], [AuthMiddleware::class]);
    $router->post('/listas/{id:\d+}/pistas', [PlaylistController::class, 'addTracksJson'], [AuthMiddleware::class]);
    $router->post('/listas/{id:\d+}/reordenar', [PlaylistController::class, 'reorderTracks'], [AuthMiddleware::class]);
    $router->post('/listas/{id:\d+}/pistas/{trackId:\d+}/eliminar', [PlaylistController::class, 'removeTrack'], [AuthMiddleware::class]);
    $router->get('/api/listas', [PlaylistController::class, 'listUserPlaylistsJson'], [AuthMiddleware::class]);
    $router->get('/api/listas/{id:\d+}', [PlaylistController::class, 'showJson']);
    $router->post('/api/listas/crear', [PlaylistController::class, 'create'], [AuthMiddleware::class]);
    $router->post('/api/listas/{id:\d+}/pistas', [PlaylistController::class, 'addTracksJson'], [AuthMiddleware::class]);

    // ── Favoritos y valoraciones 1–5 estrellas (Fase 5 · /favoritos)
    $router->get('/favoritos', [FavoriteController::class, 'index']);
    $router->get('/api/canciones/{id:\d+}/rating', [FavoriteController::class, 'getTrackRating']);
    $router->post('/api/canciones/{id:\d+}/favorito', [FavoriteController::class, 'toggleLike'], [AuthMiddleware::class]);
    $router->post('/api/canciones/{id:\d+}/valorar', [FavoriteController::class, 'rateTrack'], [AuthMiddleware::class]);

    // ── Playflow: Escucha compartida en tiempo real y sincronización SSE (Fase 6)
    $router->get('/playflow', [PlayflowController::class, 'index']);
    $router->get('/playflow/mi-sala', [PlayflowController::class, 'myRoom']);
    $router->post('/playflow/crear', [PlayflowController::class, 'create'], [AuthMiddleware::class]);
    $router->get('/playflow/{token:[a-f0-9]+}', [PlayflowController::class, 'room']);
    $router->post('/playflow/{token:[a-f0-9]+}/unirse', [PlayflowController::class, 'join']);
    $router->post('/playflow/{token:[a-f0-9]+}/salir', [PlayflowController::class, 'leave']);
    $router->post('/playflow/{token:[a-f0-9]+}/heartbeat', [PlayflowController::class, 'heartbeat']);
    $router->post('/playflow/{token:[a-f0-9]+}/sync', [PlayflowController::class, 'sync']);
    $router->post('/playflow/{token:[a-f0-9]+}/cerrar', [PlayflowController::class, 'close']);
    $router->post('/playflow/{token:[a-f0-9]+}/eliminar', [PlayflowController::class, 'delete'], [AuthMiddleware::class]);
    $router->post('/playflow/{token:[a-f0-9]+}/chat', [PlayflowController::class, 'chat'], [AuthMiddleware::class]);
    $router->post('/playflow/{token:[a-f0-9]+}/cola/anadir', [PlayflowController::class, 'addTracksToQueue'], [AuthMiddleware::class]);
    $router->get('/playflow/{token:[a-f0-9]+}/sse', [PlayflowController::class, 'sse']);
    $router->get('/api/time', [PlayflowController::class, 'time']);

    // ── API JSON de biblioteca y escáner ───────────────────────────
    $router->get('/api/canciones/{id:\d+}', [LibraryController::class, 'trackDetailJson']);
    $router->post('/api/preferencias/columnas', [LibraryController::class, 'saveColumnsJson'], [AuthMiddleware::class]);
    $router->get('/api/escaner/estado', [AdminController::class, 'scanStatusJson'], [AuthMiddleware::class, RoleMiddleware::class]);

    // ── Perfil de usuario, avatar, preferencias y privacidad ───────
    $router->get('/perfil/avatar/{id:\d+}', [UserController::class, 'avatar']);

    $router->group(['prefix' => '/perfil', 'middleware' => [AuthMiddleware::class]], static function (Router $r): void {
        $r->get('', [UserController::class, 'show']);
        $r->post('/datos', [UserController::class, 'updateProfile']);
        $r->post('/contrasena', [UserController::class, 'updatePassword']);
        $r->post('/avatar', [UserController::class, 'updateAvatar']);
        $r->post('/avatar/eliminar', [UserController::class, 'deleteAvatar']);
        $r->post('/preferencias', [UserController::class, 'updatePreferences']);
        $r->post('/privacidad', [UserController::class, 'updatePrivacy']);
    });

    // ── Administración (requiere rol admin) ────────────────────────
    $router->group(['prefix' => '/admin', 'middleware' => [AuthMiddleware::class, RoleMiddleware::class]], static function (Router $r): void {
        $r->get('', [AdminController::class, 'index']);
        $r->post('/ajustes', [AdminController::class, 'updateSettings']);
        $r->post('/logo', [AdminController::class, 'updateLogo']);
        $r->post('/logo/eliminar', [AdminController::class, 'deleteLogo']);
        $r->post('/apariencia', [AdminController::class, 'updateAppearance']);
        $r->post('/biblioteca/raices', [AdminController::class, 'addLibraryRoot']);
        $r->post('/biblioteca/raices/{id:\d+}/estado', [AdminController::class, 'toggleLibraryRoot']);
        $r->post('/escaner/iniciar', [AdminController::class, 'startScan']);
        $r->get('/usuarios', [AdminController::class, 'users']);
        $r->post('/usuarios/crear', [AdminController::class, 'createUser']);
        $r->post('/usuarios/{id:\d+}/rol', [AdminController::class, 'updateRole']);
        $r->post('/usuarios/{id:\d+}/estado', [AdminController::class, 'updateStatus']);
        $r->post('/usuarios/{id:\d+}/desbloquear', [AdminController::class, 'unlockUser']);
        $r->post('/usuarios/{id:\d+}/contrasena', [AdminController::class, 'resetUserPassword']);
        $r->post('/invitaciones/crear', [AdminController::class, 'createInvitation']);
        $r->post('/invitaciones/{id:\d+}/regenerar', [AdminController::class, 'regenerateInvitation']);
        $r->post('/invitaciones/{id:\d+}/toggle', [AdminController::class, 'toggleInvitation']);
        $r->post('/invitaciones/{id:\d+}/eliminar', [AdminController::class, 'deleteInvitation']);
        $r->get('/estadisticas', [StatsController::class, 'index']);
        $r->get('/estadisticas/exportar', [StatsController::class, 'exportCsv']);
        $r->get('/estadisticas/usuario/{id:\d+}', [StatsController::class, 'userStats']);
        $r->get('/estadisticas/usuario/{id:\d+}/exportar', [StatsController::class, 'exportUserCsv']);
    });

    // Secciones aún no implementadas: página «próximamente».
    $implemented = ['/', '/biblioteca', '/canciones', '/albumes', '/artistas', '/generos', '/listas', '/favoritos', '/playflow', '/perfil', '/admin', '/admin/usuarios', '/admin/estadisticas'];
    foreach ((array) require __DIR__ . '/navigation.php' as $item) {
        if (!in_array($item['path'], $implemented, true)) {
            $router->get($item['path'], [SectionController::class, 'show']);
        }
    }
};
