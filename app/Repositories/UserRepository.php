<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use App\Models\UserIdentity;
use App\Models\UserPreferences;
use App\Models\UserPrivacy;

/**
 * Persistencia de usuarios, preferencias, privacidad e identidades externas.
 */
final class UserRepository extends Repository
{
    private const COLUMNS = 'id, username, email, password_hash, display_name, avatar_path, '
        . 'use_gravatar, role, email_verified, last_login, login_attempts, locked_until, '
        . 'is_active, invitation_code, created_at, updated_at';

    /** ¿Existe la tabla `users` en la base de datos actual? */
    public function hasUsersTable(): bool
    {
        return $this->db->hasTable('users');
    }

    public function countAll(): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users');
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1"
        );
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?', [$id]);
        return $row !== null ? User::fromRow($row) : null;
    }

    public function findByUsername(string $username): ?User
    {
        $row = $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE username = ?',
            [$username]
        );
        return $row !== null ? User::fromRow($row) : null;
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email = ?',
            [strtolower(trim($email))]
        );
        return $row !== null ? User::fromRow($row) : null;
    }

    /** Busca por correo electrónico o por nombre de usuario. */
    public function findByIdentifier(string $identifier): ?User
    {
        $identifier = trim($identifier);
        $row = $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email = ? OR username = ? LIMIT 1',
            [strtolower($identifier), $identifier]
        );
        return $row !== null ? User::fromRow($row) : null;
    }

    public function findByEmailToken(string $tokenHash, string $nowUtc): ?User
    {
        $row = $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE email_token = ? AND email_token_expires >= ?',
            [$tokenHash, $nowUtc]
        );
        return $row !== null ? User::fromRow($row) : null;
    }

    public function findByResetToken(string $tokenHash, string $nowUtc): ?User
    {
        $row = $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE reset_token = ? AND reset_expires >= ?',
            [$tokenHash, $nowUtc]
        );
        return $row !== null ? User::fromRow($row) : null;
    }

    /** @return list<User> */
    public function listAll(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM users ORDER BY created_at ASC, id ASC'
        );
        return array_map(User::fromRow(...), $rows);
    }

    /** @return list<array<string,mixed>> */
    public function listUsersForStats(): array
    {
        if (!$this->hasUsersTable()) {
            return [];
        }
        $sql = 'SELECT u.id, u.username, u.display_name, u.email, u.role, u.is_active, u.created_at, u.updated_at, '
            . 'u.invitation_code, u.avatar_path, u.use_gravatar, '
            . 'COALESCE(p.accent_color, "orange") AS accent_color, '
            . 'COALESCE(p.font_scale, "normal") AS font_scale, '
            . 'COALESCE(SUM(h.played_seconds), 0) AS total_played_seconds '
            . 'FROM users u '
            . 'LEFT JOIN user_preferences p ON p.user_id = u.id '
            . 'LEFT JOIN playback_history h ON h.user_id = u.id '
            . 'GROUP BY u.id, u.username, u.display_name, u.email, u.role, u.is_active, u.created_at, u.updated_at, u.invitation_code, u.avatar_path, u.use_gravatar, p.accent_color, p.font_scale '
            . 'ORDER BY u.created_at DESC';
        return $this->db->fetchAll($sql);
    }

    /**
     * Crea el usuario junto con sus filas por defecto en `user_preferences` y `user_privacy`.
     *
     * @param array{
     *   username:string,
     *   email:string,
     *   password_hash:string,
     *   display_name:string,
     *   role?:string,
     *   email_verified?:bool,
     *   email_token?:?string,
     *   email_token_expires?:?string,
     *   is_active?:bool
     * } $data
     */
    public function create(array $data): User
    {
        $ownTx = !$this->db->pdo()->inTransaction();
        if ($ownTx) {
            $this->db->pdo()->beginTransaction();
        }
        try {
            $this->db->execute(
                'INSERT INTO users (username, email, password_hash, display_name, role, email_verified, email_token, email_token_expires, is_active, invitation_code) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $data['username'],
                    strtolower(trim($data['email'])),
                    $data['password_hash'],
                    $data['display_name'],
                    $data['role'] ?? 'member',
                    !empty($data['email_verified']) ? 1 : 0,
                    $data['email_token'] ?? null,
                    $data['email_token_expires'] ?? null,
                    ($data['is_active'] ?? true) ? 1 : 0,
                    $data['invitation_code'] ?? null,
                ]
            );
            $userId = $this->db->lastInsertId();
            $this->db->execute('INSERT INTO user_preferences (user_id) VALUES (?)', [$userId]);
            $this->db->execute('INSERT INTO user_privacy (user_id) VALUES (?)', [$userId]);

            if ($ownTx) {
                $this->db->pdo()->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $this->db->pdo()->inTransaction()) {
                $this->db->pdo()->rollBack();
            }
            throw $e;
        }

        $created = $this->findById($userId);
        if ($created === null) {
            throw new \RuntimeException('No se pudo recuperar el usuario recién creado.');
        }
        return $created;
    }

    public function updateProfile(
        int $userId,
        string $username,
        string $email,
        string $displayName,
        bool $useGravatar,
        bool $resetEmailVerified = false,
    ): User {
        $sql = 'UPDATE users SET username = ?, email = ?, display_name = ?, use_gravatar = ?'
            . ($resetEmailVerified ? ', email_verified = 0' : '')
            . ' WHERE id = ?';
        $this->db->execute($sql, [
            $username,
            strtolower(trim($email)),
            $displayName,
            $useGravatar ? 1 : 0,
            $userId,
        ]);
        return $this->findById($userId) ?? throw new \RuntimeException('Usuario no encontrado.');
    }

    public function updatePassword(int $userId, string $passwordHash): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL, login_attempts = 0, locked_until = NULL WHERE id = ?',
            [$passwordHash, $userId]
        );
    }

    public function updateAvatar(int $userId, ?string $avatarPath): void
    {
        $this->db->execute('UPDATE users SET avatar_path = ? WHERE id = ?', [$avatarPath, $userId]);
    }

    public function setEmailVerificationToken(int $userId, string $tokenHash, string $expiresUtc): void
    {
        $this->db->execute(
            'UPDATE users SET email_token = ?, email_token_expires = ? WHERE id = ?',
            [$tokenHash, $expiresUtc, $userId]
        );
    }

    public function markEmailVerified(int $userId): void
    {
        $this->db->execute(
            'UPDATE users SET email_verified = 1, email_token = NULL, email_token_expires = NULL WHERE id = ?',
            [$userId]
        );
    }

    public function setResetToken(int $userId, ?string $tokenHash, ?string $expiresUtc): void
    {
        $this->db->execute(
            'UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?',
            [$tokenHash, $expiresUtc, $userId]
        );
    }

    public function recordSuccessfulLogin(int $userId, string $nowUtc): void
    {
        $this->db->execute(
            'UPDATE users SET last_login = ?, login_attempts = 0, locked_until = NULL WHERE id = ?',
            [$nowUtc, $userId]
        );
    }

    public function recordFailedLogin(int $userId, int $maxAttempts, string $lockUntilUtc): int
    {
        $this->db->execute(
            'UPDATE users SET '
            . 'locked_until = CASE WHEN login_attempts + 1 >= ? THEN ? ELSE locked_until END, '
            . 'login_attempts = login_attempts + 1 '
            . 'WHERE id = ?',
            [$maxAttempts, $lockUntilUtc, $userId]
        );
        return (int) $this->db->fetchValue('SELECT login_attempts FROM users WHERE id = ?', [$userId]);
    }

    public function unlock(int $userId): void
    {
        $this->db->execute(
            'UPDATE users SET login_attempts = 0, locked_until = NULL WHERE id = ?',
            [$userId]
        );
    }

    public function setActive(int $userId, bool $active): void
    {
        $this->db->execute('UPDATE users SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $userId]);
    }

    public function setRole(int $userId, string $role): void
    {
        $this->db->execute('UPDATE users SET role = ? WHERE id = ?', [$role, $userId]);
    }

    public function getPreferences(int $userId): UserPreferences
    {
        $row = $this->db->fetchOne('SELECT * FROM user_preferences WHERE user_id = ?', [$userId]);
        if ($row === null) {
            $this->db->execute($this->db->insertIgnoreVerb() . ' INTO user_preferences (user_id) VALUES (?)', [$userId]);
            $row = $this->db->fetchOne('SELECT * FROM user_preferences WHERE user_id = ?', [$userId]);
        }
        return $row !== null ? UserPreferences::fromRow($row) : new UserPreferences($userId);
    }

    /**
     * @param array{
     *   default_view:string,
     *   default_quality:int,
     *   show_technical_info:bool,
     *   volume:int,
     *   shuffle:bool,
     *   repeat_mode:string,
     *   font_scale?:string,
     *   accent_color?:string,
     *   pagination_mode?:string,
     *   custom_columns?:list<string>|null
     * } $prefs
     */
    public function savePreferences(int $userId, array $prefs): UserPreferences
    {
        $current = $this->getPreferences($userId);
        $colsList = array_key_exists('custom_columns', $prefs)
            ? $prefs['custom_columns']
            : $current->customColumns;
        $colsJson = is_array($colsList)
            ? json_encode(array_values($colsList), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;

        $fontScale = (string) ($prefs['font_scale'] ?? $current->fontScale);
        $accentColor = (string) ($prefs['accent_color'] ?? $current->accentColor);
        $paginationMode = (string) ($prefs['pagination_mode'] ?? $current->paginationMode);
        $crossfadeSec = isset($prefs['crossfade_sec']) ? (int) $prefs['crossfade_sec'] : $current->crossfadeSec;

        $this->db->execute(
            'INSERT INTO user_preferences (user_id, font_scale, accent_color, default_view, pagination_mode, default_quality, show_technical_info, volume, crossfade_sec, shuffle, repeat_mode, custom_columns) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate(
                'user_id',
                'font_scale = VALUES(font_scale), '
                . 'accent_color = VALUES(accent_color), '
                . 'default_view = VALUES(default_view), '
                . 'pagination_mode = VALUES(pagination_mode), '
                . 'default_quality = VALUES(default_quality), '
                . 'show_technical_info = VALUES(show_technical_info), '
                . 'volume = VALUES(volume), '
                . 'crossfade_sec = VALUES(crossfade_sec), '
                . 'shuffle = VALUES(shuffle), '
                . 'repeat_mode = VALUES(repeat_mode), '
                . 'custom_columns = VALUES(custom_columns)'
            ),
            [
                $userId,
                $fontScale,
                $accentColor,
                $prefs['default_view'],
                $paginationMode,
                $prefs['default_quality'],
                $prefs['show_technical_info'] ? 1 : 0,
                $prefs['volume'],
                $crossfadeSec,
                $prefs['shuffle'] ? 1 : 0,
                $prefs['repeat_mode'],
                $colsJson,
            ]
        );
        return $this->getPreferences($userId);
    }

    public function getPrivacy(int $userId): UserPrivacy
    {
        $row = $this->db->fetchOne('SELECT * FROM user_privacy WHERE user_id = ?', [$userId]);
        if ($row === null) {
            $this->db->execute($this->db->insertIgnoreVerb() . ' INTO user_privacy (user_id) VALUES (?)', [$userId]);
            $row = $this->db->fetchOne('SELECT * FROM user_privacy WHERE user_id = ?', [$userId]);
        }
        return $row !== null ? UserPrivacy::fromRow($row) : new UserPrivacy($userId);
    }

    /**
     * @param array{show_activity:bool,allow_follow:bool,show_listening:bool,show_stats:bool} $privacy
     */
    public function savePrivacy(int $userId, array $privacy): UserPrivacy
    {
        $this->db->execute(
            'INSERT INTO user_privacy (user_id, show_activity, allow_follow, show_listening, show_stats) '
            . 'VALUES (?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate(
                'user_id',
                'show_activity = VALUES(show_activity), '
                . 'allow_follow = VALUES(allow_follow), '
                . 'show_listening = VALUES(show_listening), '
                . 'show_stats = VALUES(show_stats)'
            ),
            [
                $userId,
                $privacy['show_activity'] ? 1 : 0,
                $privacy['allow_follow'] ? 1 : 0,
                $privacy['show_listening'] ? 1 : 0,
                $privacy['show_stats'] ? 1 : 0,
            ]
        );
        return $this->getPrivacy($userId);
    }

    public function findIdentity(string $provider, string $providerUserId): ?UserIdentity
    {
        $row = $this->db->fetchOne(
            'SELECT * FROM user_identities WHERE provider = ? AND provider_user_id = ?',
            [$provider, $providerUserId]
        );
        return $row !== null ? UserIdentity::fromRow($row) : null;
    }

    /**
     * @param array<string,mixed>|null $metadata
     */
    public function linkIdentity(
        int $userId,
        string $provider,
        string $providerUserId,
        ?string $providerEmail = null,
        ?array $metadata = null,
    ): UserIdentity {
        $metaJson = $metadata !== null
            ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;
        $this->db->execute(
            'INSERT INTO user_identities (user_id, provider, provider_user_id, provider_email, metadata) '
            . 'VALUES (?, ?, ?, ?, ?) '
            . $this->db->onConflictUpdate('provider, provider_user_id', 'provider_email = VALUES(provider_email), metadata = VALUES(metadata)'),
            [$userId, $provider, $providerUserId, $providerEmail, $metaJson]
        );
        return $this->findIdentity($provider, $providerUserId)
            ?? throw new \RuntimeException('No se pudo registrar la identidad externa.');
    }
}
