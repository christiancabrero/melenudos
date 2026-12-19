<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Setting;

final class SettingsRepository extends Repository
{
    public function find(string $key): ?Setting
    {
        $row = $this->db->fetchOne(
            'SELECT setting_key, setting_value, updated_at FROM settings WHERE setting_key = ?',
            [$key]
        );
        return $row === null ? null : Setting::fromRow($row);
    }

    /** @return array<string,Setting> indexados por clave */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT setting_key, setting_value, updated_at FROM settings ORDER BY setting_key') as $row) {
            $s = Setting::fromRow($row);
            $out[$s->key] = $s;
        }
        return $out;
    }

    /** Crea o actualiza (upsert). */
    public function save(string $key, ?string $value): void
    {
        $this->db->execute(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) '
            . $this->db->onConflictUpdate('setting_key', 'setting_value = VALUES(setting_value), updated_at = UTC_TIMESTAMP()'),
            [$key, $value]
        );
    }

    public function delete(string $key): bool
    {
        return $this->db->execute('DELETE FROM settings WHERE setting_key = ?', [$key]) > 0;
    }
}
