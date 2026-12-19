<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Limitación de intentos por clave (`login_throttles`) para proteger el acceso,
 * el registro y la recuperación de contraseña sin depender de Redis.
 */
final class ThrottleRepository extends Repository
{
    public function isLocked(string $key, int $nowTimestamp): bool
    {
        $row = $this->db->fetchOne(
            'SELECT locked_until FROM login_throttles WHERE throttle_key = ?',
            [$key]
        );
        if ($row === null || $row['locked_until'] === null) {
            return false;
        }
        $until = strtotime((string) $row['locked_until'] . ' UTC');
        return $until !== false && $until > $nowTimestamp;
    }

    public function hit(string $key, int $maxAttempts, int $windowSeconds, int $nowTimestamp): int
    {
        $row = $this->db->fetchOne(
            'SELECT attempts, locked_until, updated_at FROM login_throttles WHERE throttle_key = ?',
            [$key]
        );

        $attempts = 1;
        if ($row !== null) {
            $updated = strtotime((string) $row['updated_at'] . ' UTC') ?: 0;
            if ($nowTimestamp - $updated <= $windowSeconds) {
                $attempts = (int) $row['attempts'] + 1;
            }
        }

        $lockedUntil = $attempts >= $maxAttempts
            ? gmdate('Y-m-d H:i:s', $nowTimestamp + $windowSeconds)
            : null;
        $nowUtc = gmdate('Y-m-d H:i:s', $nowTimestamp);

        $this->db->execute(
            'INSERT INTO login_throttles (throttle_key, attempts, locked_until, updated_at) VALUES (?, ?, ?, ?) '
            . $this->db->onConflictUpdate('throttle_key', 'attempts = VALUES(attempts), locked_until = VALUES(locked_until), updated_at = VALUES(updated_at)'),
            [$key, $attempts, $lockedUntil, $nowUtc]
        );

        return $attempts;
    }

    public function clear(string $key): void
    {
        $this->db->execute('DELETE FROM login_throttles WHERE throttle_key = ?', [$key]);
    }

    public function pruneExpired(int $olderThanSeconds, int $nowTimestamp): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', $nowTimestamp - $olderThanSeconds);
        return $this->db->execute('DELETE FROM login_throttles WHERE updated_at < ?', [$cutoff]);
    }
}
