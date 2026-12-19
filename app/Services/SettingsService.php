<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SettingsRepository;

/**
 * Ajustes globales con tipo y valor por defecto.
 *
 * Para añadir un ajuste: declararlo en DEFAULTS (el tipo se deduce del valor por defecto).
 * Solo se acepta leer/escribir claves declaradas.
 */
final class SettingsService
{
    /** @var array<string,string|int|bool> */
    public const DEFAULTS = [
        'site_name' => 'Melenudos',
        'site_description' => 'Servidor de música personal y biblioteca multimedia privada.',
        'site_logo' => '',
        'site_favicon' => '',
        // Red, dominio e interfaz de escucha de la aplicación web
        'app_domain' => '', // Nombre de dominio o IP fija (ej: melenudos.com, 192.168.1.50)
        'app_port' => 8080, // Puerto de publicación (8080 en desarrollo, 80 o 443 en producción)
        'force_https' => false, // Forzar redirección HTTPS y HSTS cuando esté activo el dominio
        // Página de inicio / frontal personalizada (landing / marketing)
        'custom_landing_enabled' => false,
        'custom_landing_view' => 'pages/landing',
        // Ajustes globales por defecto de apariencia del sitio
        'default_font_scale' => 'normal',
        'default_accent_color' => 'orange',
        'default_pagination_mode' => 'pages',
        'default_view' => 'visual',
        // Registro público de usuarios (se gestiona desde Administración, fase 2).
        'registration_enabled' => false,
        'registration_mode' => 'disabled', // 'disabled' | 'auto' | 'manual'
        // Modo privado granular para usuarios no autenticados
        'restrict_site_access' => false,
        'private_mode' => false,
        'restrict_playback' => false,
        'restrict_flac_playback' => false,
        'restrict_playlists' => false,
        'restrict_covers' => false,
        'restrict_info' => false,
        'restrict_technical_audio' => false,
        // Sistemas de puntuación activables / desactivables (coexistentes)
        'enable_favorites' => true,
        'enable_ratings' => true,
        // Playflow: salas de escucha compartida y chat
        'playflow_chat_enabled' => true,
        // Seguridad anti-leeching de audio
        'enable_track_encryption' => false,
        // Límites granulares de reproducción por rol (0 = ilimitado)
        'limit_track_sec_anon' => 0,
        'limit_track_sec_guest' => 0,
        'limit_track_sec_member' => 0,
        'limit_track_sec_admin' => 0,
        'limit_daily_min_anon' => 0,
        'limit_daily_min_guest' => 0,
        'limit_daily_min_member' => 0,
        'limit_daily_min_admin' => 0,
    ];

    /** @var array<string,string|null>|null caché dentro de la petición */
    private ?array $cache = null;

    public function __construct(private readonly SettingsRepository $repository)
    {
    }

    public function get(string $key): string|int|bool
    {
        $default = $this->defaultFor($key);
        $raw = $this->stored()[$key] ?? null;
        if ($raw === null) {
            return $default;
        }
        return match (true) {
            is_bool($default) => in_array($raw, ['1', 'true'], true),
            is_int($default) => (int) $raw,
            default => $raw,
        };
    }

    public function getBool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function getString(string $key): string
    {
        return (string) $this->get($key);
    }

    public function getInt(string $key): int
    {
        return (int) $this->get($key);
    }

    public function isPlayflowChatEnabled(): bool
    {
        return $this->getBool('playflow_chat_enabled');
    }

    public function set(string $key, string|int|bool $value): void
    {
        $default = $this->defaultFor($key);
        if (is_bool($default)) {
            if (!is_bool($value)) {
                throw new \InvalidArgumentException("El ajuste '{$key}' es booleano.");
            }
            $stored = $value ? '1' : '0';
        } elseif (is_int($default)) {
            if (!is_int($value)) {
                throw new \InvalidArgumentException("El ajuste '{$key}' es entero.");
            }
            $stored = (string) $value;
        } else {
            $stored = (string) $value;
            $allowEmpty = ($default === '');
            if ((!$allowEmpty && $stored === '') || mb_strlen($stored) > 200) {
                throw new \InvalidArgumentException("El ajuste '{$key}' debe tener entre 1 y 200 caracteres.");
            }
        }
        $this->repository->save($key, $stored);
        if ($key === 'registration_mode') {
            $this->repository->save('registration_enabled', $stored !== 'disabled' ? '1' : '0');
        } elseif ($key === 'registration_enabled') {
            $currentMode = $this->stored()['registration_mode'] ?? 'disabled';
            if ($stored === '0') {
                $this->repository->save('registration_mode', 'disabled');
            } elseif ($currentMode === 'disabled') {
                $this->repository->save('registration_mode', 'auto');
            }
        }
        $this->cache = null;
    }

    private function defaultFor(string $key): string|int|bool
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException("Ajuste desconocido: {$key}");
        }
        return self::DEFAULTS[$key];
    }

    /** @return array<string,string|null> */
    private function stored(): array
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach ($this->repository->all() as $key => $setting) {
                $this->cache[$key] = $setting->value;
            }
        }
        return $this->cache;
    }

    /**
     * Construye la URL base / origen del servidor respetando el dominio y puerto configurados.
     * En producción con puerto 80 o 443, el puerto se omite según estándar web.
     */
    public function formatOrigin(?\App\Core\Request $request = null): string
    {
        $domain = trim($this->getString('app_domain'));
        $port = $this->getInt('app_port');
        if ($port <= 0) {
            $port = 8080;
        }

        $scheme = ($request !== null && $request->isSecure()) ? 'https' : 'http';

        if ($domain !== '') {
            $domain = preg_replace('#^https?://#i', '', $domain) ?? $domain;
            if (str_contains($domain, ':')) {
                [$domainHost, $domainPort] = explode(':', $domain, 2);
                $domain = $domainHost;
                if ($port === 8080 && is_numeric($domainPort)) {
                    $port = (int) $domainPort;
                }
            }
            $domain = rtrim($domain, '/');
            $portSuffix = ($port === 80 || $port === 443) ? '' : ":{$port}";
            return "{$scheme}://{$domain}{$portSuffix}";
        }

        if ($request !== null) {
            return $request->origin();
        }

        $portSuffix = ($port === 80 || $port === 443) ? '' : ":{$port}";
        return "{$scheme}://localhost{$portSuffix}";
    }
}
