<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PlaybackRepository;
use App\Repositories\TrackRepository;
use App\Services\AuthService;
use App\Services\SettingsService;
use App\Services\StreamingService;

/**
 * Controlador de entrega de audio bajo demanda y por rangos HTTP (`GET /stream/{id}`).
 * Aplica restricciones de modo privado, límites granulares por rol y seguridad anti-leeching.
 */
final class StreamController
{
    public function __construct(
        private readonly TrackRepository $tracks,
        private readonly StreamingService $streaming,
        private readonly SettingsService $settings,
        private readonly AuthService $auth,
        private readonly ?PlaybackRepository $playback = null,
    ) {
    }

    public function stream(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $isPrivate = $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_playback');
        if ($user === null && $isPrivate) {
            throw new HttpException(401, 'Debes iniciar sesión para reproducir audio en modo privado.');
        }

        $role = $user !== null ? $user->role : 'anon';

        // 1. Límite diario de escucha por rol (minutos al día)
        $dailyLimitMin = (int) $this->settings->get('limit_daily_min_' . $role);
        if ($dailyLimitMin > 0 && $this->playback !== null) {
            $playedToday = $this->playback->todayPlayedMinutes($user?->id, $request->ip());
            if ($playedToday >= $dailyLimitMin) {
                throw new HttpException(429, "Has alcanzado el límite de escucha diaria ({$dailyLimitMin} min/día) para tu rol.");
            }
        }

        $id = (int) $request->param('id', '0');
        if ($id <= 0) {
            throw new HttpException(404, 'Pista no encontrada.');
        }

        $track = $this->tracks->findById($id);
        if ($track === null || $track->isMissing) {
            throw new HttpException(404, 'Pista no encontrada.');
        }

        if ($user === null) {
            $flacRestricted = $this->settings->getBool('private_mode') || $this->settings->getBool('restrict_flac_playback');
            if ($flacRestricted && (strtolower($track->format) === 'flac' || $track->isLossless)) {
                throw new HttpException(403, 'La reproducción de álbumes y pistas en formato FLAC está restringida a usuarios registrados.');
            }
        }

        $quality = max(0, (int) $request->query('quality', '0'));
        $format = trim((string) $request->query('format', ''));

        // 2. Límite de segundos por pista por rol
        $trackSecLimit = (int) $this->settings->get('limit_track_sec_' . $role);

        // 3. Modo Anti-leeching / troceado y cifrado
        $encryptionEnabled = $this->settings->getBool('enable_track_encryption');
        if ($encryptionEnabled) {
            $referer = (string) $request->header('referer', '');
            if ($referer !== '' && !str_starts_with($referer, $request->origin())) {
                throw new HttpException(403, 'Acceso no autorizado: reproducción externa bloqueada por anti-leeching.');
            }
        }

        $response = $this->streaming->streamTrack($track, $request, $quality, $format);

        if ($trackSecLimit > 0) {
            $response = $response->withHeader('X-Track-Time-Limit', (string) $trackSecLimit);
        }
        if ($encryptionEnabled) {
            $response = $response->withHeader('X-Anti-Leech', '1')
                                 ->withHeader('X-Content-Type-Options', 'nosniff')
                                 ->withHeader('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
