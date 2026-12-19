<?php

declare(strict_types=1);

namespace App\Models;

final class InvitationLink
{
    public function __construct(
        public readonly int $id,
        public readonly string $code,
        public readonly string $label,
        public readonly int $maxUses,
        public readonly int $usedCount,
        public readonly bool $isActive,
        public readonly ?int $createdBy,
        public readonly string $createdAt,
        public readonly string $updatedAt,
    ) {
    }

    public function isExhausted(): bool
    {
        return $this->maxUses > 0 && $this->usedCount >= $this->maxUses;
    }

    public function isValid(): bool
    {
        return $this->isActive && !$this->isExhausted();
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'label' => $this->label,
            'max_uses' => $this->maxUses,
            'used_count' => $this->usedCount,
            'is_active' => $this->isActive,
            'created_by' => $this->createdBy,
            'is_exhausted' => $this->isExhausted(),
            'is_valid' => $this->isValid(),
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
