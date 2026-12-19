<?php

declare(strict_types=1);

return [
    // Extensiones de audio contempladas en el escaneo recursivo (en minúsculas).
    'extensions' => ['mp3', 'flac', 'wav', 'aac', 'm4a', 'ogg', 'opus', 'wma'],

    // Candidatos de portada externa en la carpeta del álbum si no hay portada incrustada.
    'folder_cover_names' => [
        'cover.jpg', 'cover.jpeg', 'cover.png', 'cover.webp',
        'folder.jpg', 'folder.jpeg', 'folder.png', 'folder.webp',
        'front.jpg', 'front.jpeg', 'front.png', 'front.webp',
        'album.jpg', 'album.jpeg', 'album.png', 'album.webp',
        'artwork.jpg', 'artwork.png',
    ],

    // Tamaño máximo de lado para las portadas normalizadas en storage/covers/albums/.
    'cover_max_size' => 600,

    // Columnas de la interfaz técnica (estilo Cog): clave => [etiqueta, visible por defecto, ordenable]
    'technical_columns' => [
        'track_number' => ['label' => '#',           'default' => true,  'sortable' => true],
        'favorite'     => ['label' => 'Fav',         'default' => true,  'sortable' => true],
        'title'        => ['label' => 'Título',      'default' => true,  'sortable' => true],
        'artist'       => ['label' => 'Artista',     'default' => true,  'sortable' => true],
        'album'        => ['label' => 'Álbum',       'default' => true,  'sortable' => true],
        'album_artist' => ['label' => 'Art. álbum',  'default' => false, 'sortable' => true],
        'genre'        => ['label' => 'Género',      'default' => true,  'sortable' => true],
        'year'         => ['label' => 'Año',         'default' => true,  'sortable' => true],
        'country'      => ['label' => 'País',        'default' => false, 'sortable' => true],
        'disc_number'  => ['label' => 'Disco',       'default' => false, 'sortable' => true],
        'duration'     => ['label' => 'Duración',    'default' => true,  'sortable' => true],
        'format'       => ['label' => 'Formato',     'default' => true,  'sortable' => true],
        'codec'        => ['label' => 'Codec',       'default' => true,  'sortable' => true],
        'bitrate'      => ['label' => 'Bitrate',     'default' => true,  'sortable' => true],
        'sample_rate'  => ['label' => 'Sample rate', 'default' => true,  'sortable' => true],
        'bit_depth'    => ['label' => 'Bits',        'default' => true,  'sortable' => true],
        'channels'     => ['label' => 'Canales',     'default' => false, 'sortable' => true],
        'file_size'    => ['label' => 'Tamaño',      'default' => false, 'sortable' => true],
        'rating'       => ['label' => 'Valoración',  'default' => true,  'sortable' => true],
        'plays'        => ['label' => 'Reprod.',     'default' => false, 'sortable' => true],
        'popularity'   => ['label' => 'Popularidad', 'default' => false, 'sortable' => true],
        'created_at'   => ['label' => 'Incorporada', 'default' => false, 'sortable' => true],
    ],
];
