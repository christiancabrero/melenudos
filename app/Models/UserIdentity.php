<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Identidad externa asociada a un usuario (`user_identities`).
 * Prepara la arquitectura para conectar proveedores OAuth en el futuro.
 */
final readonly class UserIdentity
{
    /** @param array<string,mixed>|null $metadata */
    public function __construct(
        public int $id,
        public int $userId,
        public string $provider,
        public string $providerUserId,
        public ?string $providerEmail,
        public ?array $metadata,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row): self
    {
        $meta = null;
        if (isset($row['metadata']) && is_string($row['metadata']) && $row['metadata'] !== '') {
            $decoded = json_decode($row['metadata'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        return new self(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            provider: (string) $row['provider'],
            providerUserId: (string) $row['provider_user_id'],
            providerEmail: isset($row['provider_email']) ? (string) $row['provider_email'] : null,
            metadata: $meta,
            createdAt: (string) $row['created_at'],
            updatedAt: (string) $row['updated_at'],
        );
    }
}
