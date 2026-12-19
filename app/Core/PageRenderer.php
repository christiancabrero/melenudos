<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\UserPreferences;
use App\Repositories\FavoriteRepository;
use App\Repositories\PlaylistRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Convierte una plantilla en una respuesta HTTP completa de página.
 *
 * - Navegación completa → layout + contenido.
 * - Navegación interna (`X-Melenudos-Partial: 1`) → solo el contenido, más las cabeceras
 *   `X-Page-Title` (URL-encoded) y `X-Page-Path` para que el cliente actualice título e historial.
 */
final class PageRenderer
{
    public function __construct(
        private readonly View $view,
        private readonly Config $config,
        private readonly Csrf $csrf,
        private readonly RequestContext $context,
        private readonly ?AuthService $auth = null,
        private readonly ?Session $session = null,
        private readonly ?UserRepository $users = null,
        private readonly ?SettingsService $settings = null,
        private readonly ?FavoriteRepository $favorites = null,
        private readonly ?PlaylistRepository $playlists = null,
    ) {
    }

    /** @param array<string,mixed> $data `title` = título de la página */
    public function render(string $template, array $data = [], int $status = 200): Response
    {
        $request = $this->context->get();
        $partial = $request->isPartial();
        $appName = (string) $this->config->get('app.name', 'Melenudos');
        $siteDescription = 'Servidor de música personal y biblioteca multimedia privada.';
        $siteLogoUrl = '';
        $siteFaviconUrl = '';
        $globalFontScale = 'normal';
        $globalAccentColor = 'orange';
        $globalPaginationMode = 'pages';
        $globalDefaultView = 'visual';
        $restrictSiteAccess = false;
        $privateMode = false;
        $restrictPlaybackFlag = false;
        $restrictPlaylistsFlag = false;
        $restrictCoversFlag = false;
        $restrictInfoFlag = false;
        $restrictTechAudioFlag = false;
        $enableFavorites = true;
        $enableRatings = true;
        $enableTrackEncryption = false;

        if ($this->settings !== null) {
            try {
                $configuredName = trim($this->settings->getString('site_name'));
                if ($configuredName !== '') {
                    $appName = $configuredName;
                }
                $configuredDesc = trim($this->settings->getString('site_description'));
                if ($configuredDesc !== '') {
                    $siteDescription = $configuredDesc;
                }
                $logoSetting = trim($this->settings->getString('site_logo'));
                if ($logoSetting !== '') {
                    $siteLogoUrl = '/logo-sitio?v=' . rawurlencode($logoSetting);
                }
                $faviconSetting = trim($this->settings->getString('site_favicon'));
                if ($faviconSetting !== '') {
                    $siteFaviconUrl = '/favicon-sitio?v=' . rawurlencode($faviconSetting);
                }
                $globalFontScale = (string) $this->settings->get('default_font_scale');
                $globalAccentColor = (string) $this->settings->get('default_accent_color');
                $globalPaginationMode = (string) $this->settings->get('default_pagination_mode');
                $globalDefaultView = (string) $this->settings->get('default_view');
                $restrictSiteAccess = $this->settings->getBool('restrict_site_access');
                $privateMode = $this->settings->getBool('private_mode');
                $restrictPlaybackFlag = $this->settings->getBool('restrict_playback');
                $restrictFlacFlag = $this->settings->getBool('restrict_flac_playback');
                $restrictPlaylistsFlag = $this->settings->getBool('restrict_playlists');
                $restrictCoversFlag = $this->settings->getBool('restrict_covers');
                $restrictInfoFlag = $this->settings->getBool('restrict_info');
                $restrictTechAudioFlag = $this->settings->getBool('restrict_technical_audio');
                $enableFavorites = $this->settings->getBool('enable_favorites');
                $enableRatings = $this->settings->getBool('enable_ratings');
                $enableTrackEncryption = $this->settings->getBool('enable_track_encryption');
            } catch (\Throwable) {
                // La base de datos podría no estar migrada aún en /instalacion o tests sin BD
            }
        }

        $title = isset($data['title']) ? (string) $data['title'] : $appName;
        $fullTitle = $title === $appName ? $appName : $title . ' · ' . $appName;
        $layout = isset($data['layout']) && is_string($data['layout']) ? $data['layout'] : 'layouts/main';

        $currentUser = null;
        if ($this->auth !== null) {
            try {
                $currentUser = $this->auth->currentUser();
            } catch (\Throwable) {
                $currentUser = null;
            }
        }

        $userPreferences = new UserPreferences(
            userId: 0,
            fontScale: $globalFontScale,
            accentColor: $globalAccentColor,
            defaultView: $globalDefaultView,
            paginationMode: $globalPaginationMode,
        );
        if ($currentUser !== null && $this->users !== null) {
            try {
                $userPreferences = $this->users->getPreferences($currentUser->id);
            } catch (\Throwable) {
                $userPreferences = new UserPreferences($currentUser->id);
            }
        }

        $effectiveFontScale = ($currentUser !== null) ? $userPreferences->fontScale : $globalFontScale;
        $effectiveAccentColor = ($currentUser !== null) ? $userPreferences->accentColor : $globalAccentColor;
        $effectivePaginationMode = ($currentUser !== null) ? $userPreferences->paginationMode : $globalPaginationMode;

        $isAnon = ($currentUser === null);
        $playbackRestricted = $isAnon && ($privateMode || $restrictPlaybackFlag);
        $flacRestricted = $isAnon && ($privateMode || ($restrictFlacFlag ?? false));
        $playlistsRestricted = $isAnon && ($privateMode || $restrictPlaylistsFlag);
        $coversRestricted = $isAnon && ($privateMode || $restrictCoversFlag);
        $infoRestricted = $isAnon && ($privateMode || $restrictInfoFlag);
        $restrictTechnicalAudio = $isAnon && ($privateMode || $restrictTechAudioFlag);

        $likedMap = [];
        $userRatingsMap = [];
        $userPlaylists = [];
        if ($currentUser !== null) {
            if ($this->favorites !== null) {
                try {
                    $likedMap = $this->favorites->likedMapForUser($currentUser->id);
                    $userRatingsMap = $this->favorites->ratingsMapForUser($currentUser->id);
                } catch (\Throwable) {
                }
            }
            if ($this->playlists !== null) {
                try {
                    $userPlaylists = $this->playlists->listByUser($currentUser->id);
                } catch (\Throwable) {
                }
            }
        }

        // Compartir variables globales con todos los parciales
        $this->view->share('currentUser', $currentUser);
        $this->view->share('userPreferences', $userPreferences);
        $this->view->share('playbackRestricted', $playbackRestricted);
        $this->view->share('flacRestricted', $flacRestricted);
        $this->view->share('playlistsRestricted', $playlistsRestricted);
        $this->view->share('coversRestricted', $coversRestricted);
        $this->view->share('infoRestricted', $infoRestricted);
        $this->view->share('restrictTechnicalAudio', $restrictTechnicalAudio);
        $this->view->share('restrictSiteAccess', $restrictSiteAccess);
        $this->view->share('likedMap', $likedMap);
        $this->view->share('userRatingsMap', $userRatingsMap);
        $this->view->share('userPlaylists', $userPlaylists);
        $this->view->share('enableFavorites', $enableFavorites);
        $this->view->share('enableRatings', $enableRatings);
        $this->view->share('enableTrackEncryption', $enableTrackEncryption);

        $flash = null;
        if ($this->session !== null && $this->session->isActive()) {
            $flash = $this->session->pull('_flash');
        }

        $navItems = $this->config->get('navigation', []);
        try {
            if ($this->settings->getBool('custom_landing_enabled')) {
                $adaptedNav = [];
                foreach ($navItems as $item) {
                    $adaptedNav[] = $item;
                    if (($item['key'] ?? '') === 'home') {
                        $adaptedNav[] = [
                            'key' => 'dashboard',
                            'label' => 'Dashboard',
                            'icon' => 'fa-gauge-high',
                            'path' => '/dashboard',
                            'group' => 'main',
                            'phase' => 1,
                            'description' => 'Panel interactivo de tu actividad musical.',
                        ];
                    }
                }
                $navItems = $adaptedNav;
            }
        } catch (\Throwable) {
        }

        $html = $this->view->page($template, array_merge([
            'currentUser' => $currentUser,
            'userPreferences' => $userPreferences,
            'siteLogoUrl' => $siteLogoUrl,
            'siteFaviconUrl' => $siteFaviconUrl,
            'siteDescription' => $siteDescription,
            'effectiveFontScale' => $effectiveFontScale,
            'effectiveAccentColor' => $effectiveAccentColor,
            'effectivePaginationMode' => $effectivePaginationMode,
            'playbackRestricted' => $playbackRestricted,
            'playlistsRestricted' => $playlistsRestricted,
            'coversRestricted' => $coversRestricted,
            'infoRestricted' => $infoRestricted,
            'restrictTechnicalAudio' => $restrictTechnicalAudio,
            'restrictSiteAccess' => $restrictSiteAccess,
            'flash' => $flash,
        ], $data, [
            'title' => $title,
            'fullTitle' => $fullTitle,
            'appName' => $appName,
            'siteLogoUrl' => $siteLogoUrl,
            'siteFaviconUrl' => $siteFaviconUrl,
            'siteDescription' => $siteDescription,
            'effectiveFontScale' => $effectiveFontScale,
            'effectiveAccentColor' => $effectiveAccentColor,
            'effectivePaginationMode' => $effectivePaginationMode,
            'playbackRestricted' => $playbackRestricted,
            'playlistsRestricted' => $playlistsRestricted,
            'coversRestricted' => $coversRestricted,
            'infoRestricted' => $infoRestricted,
            'restrictTechnicalAudio' => $restrictTechnicalAudio,
            'restrictSiteAccess' => $restrictSiteAccess,
            'userPreferences' => $userPreferences,
            'currentPath' => $request->path(),
            'navigation' => $navItems,
            'csrf' => $this->csrf,
        ]), $partial, $layout);

        $response = Response::html($html, $status);
        if ($partial) {
            $response->header('X-Page-Title', rawurlencode($fullTitle))
                     ->header('X-Page-Path', $request->path())
                     ->header('X-Font-Scale', $effectiveFontScale)
                     ->header('X-Accent-Color', $effectiveAccentColor)
                     ->header('X-Pagination-Mode', $effectivePaginationMode)
                     ->header('X-Playback-Restricted', $playbackRestricted ? '1' : '0')
                     ->header('X-Covers-Restricted', $coversRestricted ? '1' : '0');
            if ($this->csrf->available()) {
                $response->header('X-CSRF-Token', $this->csrf->token());
            }
        }
        return $response;
    }
}
