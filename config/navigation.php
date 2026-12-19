<?php

declare(strict_types=1);

/**
 * Navegación principal. Alimenta la barra lateral y las páginas «próximamente».
 *
 * - `phase`: fase del plan en la que se implementa la sección (informativo mientras no exista).
 * - `group`: `main` = biblioteca y escucha; `account` = cuenta y administración.
 * - Cuando una sección se implemente se sustituye su ruta en config/routes.php.
 */
return [
    ['key' => 'home',      'label' => 'Inicio',         'icon' => 'fa-house',           'path' => '/',           'group' => 'main',    'phase' => 1, 'description' => 'Resumen de tu actividad musical.'],
    ['key' => 'library',   'label' => 'Biblioteca',     'icon' => 'fa-layer-group',     'path' => '/biblioteca', 'group' => 'main',    'phase' => 3, 'description' => 'Explora toda la música en vista visual o técnica.'],
    ['key' => 'tracks',    'label' => 'Canciones',      'icon' => 'fa-music',           'path' => '/canciones',  'group' => 'main',    'phase' => 3, 'description' => 'Todas las canciones con sus datos técnicos.'],
    ['key' => 'albums',    'label' => 'Álbumes',        'icon' => 'fa-compact-disc',    'path' => '/albumes',    'group' => 'main',    'phase' => 3, 'description' => 'Álbumes con portada y listado de pistas.'],
    ['key' => 'artists',   'label' => 'Artistas',       'icon' => 'fa-microphone-lines','path' => '/artistas',   'group' => 'main',    'phase' => 3, 'description' => 'Artistas y su discografía.'],
    ['key' => 'genres',    'label' => 'Géneros',        'icon' => 'fa-tags',            'path' => '/generos',    'group' => 'main',    'phase' => 3, 'description' => 'Navega la música por género.'],
    ['key' => 'playlists', 'label' => 'Listas',         'icon' => 'fa-list',            'path' => '/listas',     'group' => 'main',    'phase' => 4, 'description' => 'Tus listas de reproducción.'],
    ['key' => 'queue',     'label' => 'Cola de reproducción', 'icon' => 'fa-list-ol',   'path' => '/cola',       'group' => 'main',    'phase' => 4, 'description' => 'Cola de reproducción activa con ordenación y guardado.'],
    ['key' => 'favorites', 'label' => 'Favoritos',      'icon' => 'fa-heart',           'path' => '/favoritos',  'group' => 'main',    'phase' => 5, 'description' => 'Las canciones que te gustan.'],
    ['key' => 'playflow',  'label' => 'Playflow',       'icon' => 'fa-tower-broadcast', 'path' => '/playflow',   'group' => 'main',    'phase' => 6, 'description' => 'Escucha compartida en tiempo real entre dispositivos y familiares.'],
    ['key' => 'profile',   'label' => 'Perfil',         'icon' => 'fa-user',            'path' => '/perfil',     'group' => 'account', 'phase' => 2, 'description' => 'Tu cuenta, avatar y preferencias.'],
    ['key' => 'users',     'label' => 'Usuarios',       'icon' => 'fa-users',           'path' => '/admin/usuarios', 'group' => 'account', 'phase' => 2, 'admin_only' => true, 'description' => 'Gestión de usuarios, roles y campañas.'],
    ['key' => 'admin',     'label' => 'Administración', 'icon' => 'fa-gear',            'path' => '/admin',      'group' => 'account', 'phase' => 2, 'description' => 'Biblioteca, escáner y ajustes globales del sistema.'],
    ['key' => 'stats',     'label' => 'Estadísticas',   'icon' => 'fa-chart-pie',       'path' => '/admin/estadisticas', 'group' => 'account', 'phase' => 5, 'admin_only' => true, 'description' => 'Telemetría, tiempo de reproducción y campañas de usuarios.'],
];
