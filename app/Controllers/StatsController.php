<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\InvitationRepository;
use App\Repositories\PlaybackRepository;
use App\Repositories\UserRepository;

final class StatsController
{
    public function __construct(
        private readonly PlaybackRepository $playback,
        private readonly UserRepository $users,
        private readonly InvitationRepository $invitations,
        private readonly PageRenderer $pages,
    ) {
    }

    public function index(Request $request): Response
    {
        $totalMinutes = $this->playback->totalPlayedMinutes();
        $byArtist = $this->playback->statsByArtist(25);
        $byAlbum = $this->playback->statsByAlbum(25);
        $byTrack = $this->playback->statsByTrack(25);
        $usersStats = $this->users->listUsersForStats();
        $invitations = $this->invitations->listAll();

        return $this->pages->render('pages/admin/stats', [
            'title' => 'Estadísticas y Telemetría',
            'totalMinutes' => $totalMinutes,
            'byArtist' => $byArtist,
            'byAlbum' => $byAlbum,
            'byTrack' => $byTrack,
            'usersStats' => $usersStats,
            'invitations' => $invitations,
        ]);
    }

    public function exportCsv(Request $request): Response
    {
        $type = (string) $request->query('type', 'users');
        $filename = 'melenudos-stats-' . $type . '-' . date('Ymd-His') . '.csv';

        $output = fopen('php://temp', 'r+');
        if ($output === false) {
            return new Response('Error generando CSV', 500);
        }

        // BOM UTF-8 para apertura directa y limpia en Microsoft Excel
        fputs($output, "\xEF\xBB\xBF");

        if ($type === 'artists') {
            fputcsv($output, ['ID Artista', 'Nombre Artista', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByArtist(500) as $row) {
                fputcsv($output, [
                    $row['artist_id'] ?? '—',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        } elseif ($type === 'albums') {
            fputcsv($output, ['ID Álbum', 'Título Álbum', 'Artista', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByAlbum(500) as $row) {
                fputcsv($output, [
                    $row['album_id'] ?? '—',
                    $row['album_title'] ?? 'Desconocido',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        } elseif ($type === 'tracks') {
            fputcsv($output, ['ID Pista', 'Título', 'Artista', 'Álbum', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByTrack(500) as $row) {
                fputcsv($output, [
                    $row['track_id'] ?? '—',
                    $row['track_title'] ?? 'Sin título',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['album_title'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        } else {
            // Usuarios registrados por campaña / invitación
            fputcsv($output, [
                'ID Usuario',
                'Usuario',
                'Nombre Visible',
                'Email',
                'Rol',
                'Estado',
                'Campaña / Código Invitación',
                'Color de Énfasis',
                'Escala de Fuente',
                'Minutos Escuchados',
                'Fecha Registro',
            ], ',', '"', "\\");
            foreach ($this->users->listUsersForStats() as $u) {
                $minPlayed = round(((int) ($u['total_played_seconds'] ?? 0)) / 60, 2);
                fputcsv($output, [
                    $u['id'],
                    $u['username'],
                    $u['display_name'],
                    $u['email'],
                    $u['role'],
                    !empty($u['is_active']) ? 'Activo' : 'Inactivo',
                    $u['invitation_code'] ?? 'Registro orgánico / directo',
                    $u['accent_color'] ?? 'orange',
                    $u['font_scale'] ?? 'normal',
                    $minPlayed,
                    $u['created_at'],
                ], ',', '"', "\\");
            }
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return new Response($csv !== false ? $csv : '', 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function userStats(Request $request): Response
    {
        $id = (int) $request->param('id');
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new HttpException(404, 'Usuario no encontrado');
        }

        $totalMinutes = $this->playback->totalPlayedMinutesForUser($id);
        $todayMinutes = $this->playback->todayPlayedMinutesForUser($id);
        $monthMinutes = $this->playback->monthPlayedMinutesForUser($id);
        $totalPlays = $this->playback->totalPlaysForUser($id);

        $byArtist = $this->playback->statsByArtistForUser($id, 25);
        $byAlbum = $this->playback->statsByAlbumForUser($id, 25);
        $byTrack = $this->playback->statsByTrackForUser($id, 25);
        $daily = $this->playback->dailyHistoryForUser($id, 30);
        $monthly = $this->playback->monthlyHistoryForUser($id, 12);

        return $this->pages->render('pages/admin/stats-user', [
            'title' => 'Estadísticas de ' . $user->displayName,
            'user' => $user,
            'totalMinutes' => $totalMinutes,
            'todayMinutes' => $todayMinutes,
            'monthMinutes' => $monthMinutes,
            'totalPlays' => $totalPlays,
            'byArtist' => $byArtist,
            'byAlbum' => $byAlbum,
            'byTrack' => $byTrack,
            'daily' => $daily,
            'monthly' => $monthly,
        ]);
    }

    public function exportUserCsv(Request $request): Response
    {
        $id = (int) $request->param('id');
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new HttpException(404, 'Usuario no encontrado');
        }

        $type = (string) $request->query('type', 'tracks');
        $filename = 'melenudos-user-' . $user->username . '-' . $type . '-' . date('Ymd-His') . '.csv';

        $output = fopen('php://temp', 'r+');
        if ($output === false) {
            return new Response('Error generando CSV', 500);
        }

        fputs($output, "\xEF\xBB\xBF");

        if ($type === 'artists') {
            fputcsv($output, ['ID Artista', 'Nombre Artista', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByArtistForUser($id, 500) as $row) {
                fputcsv($output, [
                    $row['artist_id'] ?? '—',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        } elseif ($type === 'albums') {
            fputcsv($output, ['ID Álbum', 'Título Álbum', 'Artista', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByAlbumForUser($id, 500) as $row) {
                fputcsv($output, [
                    $row['album_id'] ?? '—',
                    $row['album_title'] ?? 'Desconocido',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        } else {
            fputcsv($output, ['ID Pista', 'Título', 'Artista', 'Álbum', 'Total Reproducciones', 'Minutos Reproducidos'], ',', '"', "\\");
            foreach ($this->playback->statsByTrackForUser($id, 500) as $row) {
                fputcsv($output, [
                    $row['track_id'] ?? '—',
                    $row['track_title'] ?? 'Sin título',
                    $row['artist_name'] ?? 'Desconocido',
                    $row['album_title'] ?? 'Desconocido',
                    $row['total_plays'] ?? 0,
                    $row['total_minutes'] ?? 0.0,
                ], ',', '"', "\\");
            }
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return new Response($csv !== false ? $csv : '', 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
