<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\AlbumRepository;
use App\Repositories\ArtistRepository;
use App\Repositories\TrackRepository;
use App\Services\HealthService;
use App\Services\SettingsService;

final class HomeController
{
    public function __construct(
        private readonly PageRenderer $pages,
        private readonly HealthService $health,
        private readonly TrackRepository $tracks,
        private readonly AlbumRepository $albums,
        private readonly ArtistRepository $artists,
        private readonly SettingsService $settings,
    ) {
    }

    public function index(Request $request): Response
    {
        if ($this->settings->getBool('custom_landing_enabled')) {
            $view = trim($this->settings->getString('custom_landing_view'));
            if ($view === '') {
                $view = 'pages/landing';
            }
            return $this->pages->render($view, [
                'title' => 'Inicio',
                'siteName' => $this->settings->getString('site_name'),
                'siteDescription' => $this->settings->getString('site_description'),
                'summary' => $this->tracks->hasTracksTable() ? $this->tracks->summaryCounts() : null,
            ]);
        }

        return $this->dashboard($request);
    }

    public function dashboard(Request $request): Response
    {
        $hasLibrary = $this->tracks->hasTracksTable();
        $summary = $hasLibrary
            ? $this->tracks->summaryCounts()
            : ['tracks' => 0, 'albums' => 0, 'artists' => 0, 'genres' => 0, 'total_duration' => 0.0, 'total_size' => 0];
        $recentAlbums = $hasLibrary && $summary['albums'] > 0
            ? $this->albums->listFiltered([], 'recent', 'desc', 6, 0)
            : [];
        $recentArtists = $hasLibrary && $summary['artists'] > 0
            ? $this->artists->listFiltered('', '', 'recent', 'desc', 6, 0)
            : [];
        $recentTracks = $hasLibrary && $summary['tracks'] > 0
            ? $this->tracks->searchAndFilter([], 'created_at', 'desc', 8, 0)['items']
            : [];

        $isCustomLanding = $this->settings->getBool('custom_landing_enabled');

        return $this->pages->render('pages/home', [
            'title' => $isCustomLanding ? 'Dashboard' : 'Inicio',
            'health' => $this->health->check(),
            'summary' => $summary,
            'recentAlbums' => $recentAlbums,
            'recentArtists' => $recentArtists,
            'recentTracks' => $recentTracks,
        ]);
    }
}
