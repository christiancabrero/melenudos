<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Cuenta de usuario (tabla `users`).
 */
final readonly class User
{
    public function __construct(
        public int $id,
        public string $username,
        public string $email,
        public string $passwordHash,
        public string $displayName,
        public ?string $avatarPath,
        public bool $useGravatar,
        public string $role,
        public bool $emailVerified,
        public ?string $lastLogin,
        public int $loginAttempts,
        public ?string $lockedUntil,
        public bool $isActive,
        public string $createdAt,
        public string $updatedAt,
        public ?string $invitationCode = null,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) ($row['id'] ?? 0),
            username: (string) ($row['username'] ?? ''),
            email: (string) ($row['email'] ?? ''),
            passwordHash: (string) ($row['password_hash'] ?? ''),
            displayName: (string) ($row['display_name'] ?? ($row['username'] ?? '')),
            avatarPath: isset($row['avatar_path']) && $row['avatar_path'] !== '' ? (string) $row['avatar_path'] : null,
            useGravatar: (bool) (int) ($row['use_gravatar'] ?? 0),
            role: (string) ($row['role'] ?? 'guest'),
            emailVerified: (bool) (int) ($row['email_verified'] ?? 0),
            lastLogin: isset($row['last_login']) ? (string) $row['last_login'] : null,
            loginAttempts: (int) ($row['login_attempts'] ?? 0),
            lockedUntil: isset($row['locked_until']) ? (string) $row['locked_until'] : null,
            isActive: (bool) (int) ($row['is_active'] ?? 1),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            invitationCode: isset($row['invitation_code']) && $row['invitation_code'] !== '' ? (string) $row['invitation_code'] : null,
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isLocked(?int $nowTimestamp = null): bool
    {
        if ($this->lockedUntil === null) {
            return false;
        }
        $until = strtotime($this->lockedUntil . ' UTC');
        return $until !== false && $until > ($nowTimestamp ?? time());
    }

    /**
     * URL de imagen de avatar (propio o Gravatar opcional), o cadena vacía si usa iniciales.
     */
    public function avatarUrl(int $size = 96): string
    {
        if ($this->avatarPath !== null && $this->avatarPath !== '') {
            $v = substr(hash('sha256', $this->avatarPath . '|' . $this->updatedAt), 0, 10);
            return '/perfil/avatar/' . $this->id . '?v=' . $v;
        }
        if ($this->useGravatar) {
            $hash = md5(strtolower(trim($this->email)));
            return 'https://www.gravatar.com/avatar/' . $hash . '?s=' . max(24, min(512, $size)) . '&d=mp';
        }
        return '';
    }

    /** Iniciales (1–2 letras) para mostrar cuando no hay imagen de avatar. */
    public function initials(): string
    {
        $source = trim($this->displayName !== '' ? $this->displayName : $this->username);
        $parts = preg_split('/\s+/u', $source, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        }
        return mb_strtoupper(mb_substr($source, 0, 2));
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'admin' => 'Administrador',
            'member' => 'Miembro',
            'guest' => 'Invitado',
            default => $this->role,
        };
    }
}
