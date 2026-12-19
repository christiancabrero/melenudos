<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Preferencias individuales de interfaz y reproducción (`user_preferences`).
 */
final readonly class UserPreferences
{
    /** @var array<string,bool> */
    public const DEFAULT_TECHNICAL_COLUMNS = [
        'track_number' => true,
        'title' => true,
        'artist' => true,
        'album' => true,
        'year' => true,
        'duration' => true,
        'format' => true,
        'bitrate' => true,
    ];

    /** @param list<string>|null $customColumns */
    public function __construct(
        public int $userId,
        public string $theme = 'dark',
        public string $fontScale = 'normal',
        public string $accentColor = 'orange',
        public string $defaultView = 'visual',
        public string $paginationMode = 'pages',
        public int $defaultQuality = 320,
        public bool $showTechnicalInfo = true,
        public string $language = 'es',
        public int $volume = 80,
        public int $crossfadeSec = 0,
        public bool $shuffle = false,
        public string $repeatMode = 'off',
        public ?array $customColumns = null,
        public string $updatedAt = '',
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        $cols = null;
        if (isset($row['custom_columns']) && is_string($row['custom_columns']) && $row['custom_columns'] !== '') {
            $decoded = json_decode($row['custom_columns'], true);
            if (is_array($decoded)) {
                $cols = array_values(array_map('strval', $decoded));
            }
        }
        return new self(
            userId: (int) $row['user_id'],
            theme: (string) ($row['theme'] ?? 'dark'),
            fontScale: (string) ($row['font_scale'] ?? 'normal'),
            accentColor: (string) ($row['accent_color'] ?? 'orange'),
            defaultView: (string) ($row['default_view'] ?? 'visual'),
            paginationMode: (string) ($row['pagination_mode'] ?? 'pages'),
            defaultQuality: (int) ($row['default_quality'] ?? 320),
            showTechnicalInfo: (bool) (int) ($row['show_technical_info'] ?? 1),
            language: (string) ($row['language'] ?? 'es'),
            volume: (int) ($row['volume'] ?? 80),
            crossfadeSec: (int) ($row['crossfade_sec'] ?? 0),
            shuffle: (bool) (int) ($row['shuffle'] ?? 0),
            repeatMode: (string) ($row['repeat_mode'] ?? 'off'),
            customColumns: $cols,
            updatedAt: (string) ($row['updated_at'] ?? ''),
        );
    }

    /** @return array<string,bool> */
    public function visibleTechnicalColumns(): array
    {
        if (is_array($this->customColumns) && $this->customColumns !== []) {
            $map = [];
            foreach ($this->customColumns as $col) {
                $map[$col] = true;
            }
            return $map;
        }
        return self::DEFAULT_TECHNICAL_COLUMNS;
    }
}
