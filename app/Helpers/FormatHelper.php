<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Formateo de magnitudes técnicas de audio, duraciones, tamaños y slugs.
 */
final class FormatHelper
{
    public static function duration(float|int|string|null $seconds): string
    {
        $sec = max(0, (int) round((float) ($seconds ?? 0)));
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        if ($h > 0) {
            return sprintf('%d:%02d:%02d', $h, $m, $s);
        }
        return sprintf('%d:%02d', $m, $s);
    }

    public static function humanDuration(float|int|string|null $seconds): string
    {
        $sec = max(0, (int) round((float) ($seconds ?? 0)));
        if ($sec < 60) {
            return $sec . ' s';
        }
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        if ($h > 0) {
            return $m > 0 ? "{$h} h {$m} min" : "{$h} h";
        }
        return "{$m} min";
    }

    public static function fileSize(int|string|null $bytes): string
    {
        $b = max(0, (int) ($bytes ?? 0));
        if ($b < 1024) {
            return $b . ' B';
        }
        if ($b < 1_048_576) {
            return number_format($b / 1024, 1, ',', '.') . ' KB';
        }
        if ($b < 1_073_741_824) {
            return number_format($b / 1_048_576, 1, ',', '.') . ' MB';
        }
        return number_format($b / 1_073_741_824, 2, ',', '.') . ' GB';
    }

    public static function bitrate(?int $kbps): string
    {
        return $kbps !== null && $kbps > 0 ? $kbps . ' kbps' : '—';
    }

    public static function sampleRate(?int $hz): string
    {
        if ($hz === null || $hz <= 0) {
            return '—';
        }
        $khz = $hz / 1000;
        $formatted = floor($khz) == $khz
            ? (string) (int) $khz
            : rtrim(rtrim(number_format($khz, 1, '.', ''), '0'), '.');
        return $formatted . ' kHz';
    }

    public static function bitDepth(?int $bits): string
    {
        return $bits !== null && $bits > 0 ? $bits . ' bits' : '—';
    }

    public static function channels(?int $channels): string
    {
        return match ($channels) {
            1 => 'Mono (1.0)',
            2 => 'Estéreo (2.0)',
            6 => 'Surround (5.1)',
            8 => 'Surround (7.1)',
            null, 0 => '—',
            default => $channels . ' can.',
        };
    }

    /**
     * Genera un slug URL-safe a partir de un nombre (p. ej. de género).
     * Soporta caracteres acentuados y alfabetos no latinos sin colisionar.
     */
    public static function slug(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return 'sin-clasificar';
        }
        $ascii = $text;
        if (function_exists('transliterator_transliterate')) {
            $t = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
            if (is_string($t) && $t !== '') {
                $ascii = $t;
            }
        }
        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $ascii));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'g-' . substr(hash('sha256', mb_strtolower($text)), 0, 10);
        }
        return substr($slug, 0, 100);
    }

    /**
     * Nombre de ordenación de un artista (quita artículos iniciales como «The » o «Los »).
     */
    public static function sortName(string $name): string
    {
        $name = trim($name);
        $stripped = preg_replace('/^(the|los|las|el|la)\s+/iu', '', $name);
        return $stripped !== null && $stripped !== '' ? $stripped : $name;
    }
}
