<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Models\InvitationLink;

final class InvitationRepository extends Repository
{
    public function __construct(Database $db)
    {
        parent::__construct($db);
    }

    public function findByCode(string $code): ?InvitationLink
    {
        if (!$this->hasTable('invitation_links')) {
            return null;
        }
        $row = $this->db->fetchOne(
            'SELECT * FROM invitation_links WHERE code = ? LIMIT 1',
            [trim($code)]
        );
        return $row !== null ? $this->hydrate($row) : null;
    }

    public function findById(int $id): ?InvitationLink
    {
        if (!$this->hasTable('invitation_links')) {
            return null;
        }
        $row = $this->db->fetchOne(
            'SELECT * FROM invitation_links WHERE id = ? LIMIT 1',
            [$id]
        );
        return $row !== null ? $this->hydrate($row) : null;
    }

    /** @return list<InvitationLink> */
    public function listAll(): array
    {
        if (!$this->hasTable('invitation_links')) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT * FROM invitation_links ORDER BY created_at DESC'
        );
        return array_map([$this, 'hydrate'], $rows);
    }

    public function create(
        string $code,
        string $label = '',
        int $maxUses = 0,
        ?int $createdBy = null
    ): InvitationLink {
        $cleanCode = $this->cleanCode($code);
        $this->db->execute(
            'INSERT INTO invitation_links (code, label, max_uses, used_count, is_active, created_by, created_at, updated_at) '
            . 'VALUES (?, ?, ?, 0, 1, ?, NOW(), NOW())',
            [$cleanCode, trim($label), max(0, $maxUses), $createdBy]
        );
        $id = $this->db->lastInsertId();
        return $this->findById($id) ?? new InvitationLink(
            $id,
            $cleanCode,
            trim($label),
            max(0, $maxUses),
            0,
            true,
            $createdBy,
            date('Y-m-d H:i:s'),
            date('Y-m-d H:i:s')
        );
    }

    public function regenerateCode(int $id, ?string $newCode = null): ?InvitationLink
    {
        $code = ($newCode !== null && trim($newCode) !== '')
            ? $this->cleanCode($newCode)
            : $this->generateRandomCode();

        $this->db->execute(
            'UPDATE invitation_links SET code = ?, updated_at = NOW() WHERE id = ?',
            [$code, $id]
        );
        return $this->findById($id);
    }

    public function toggleActive(int $id): ?InvitationLink
    {
        $this->db->execute(
            'UPDATE invitation_links SET is_active = IF(is_active = 1, 0, 1), updated_at = NOW() WHERE id = ?',
            [$id]
        );
        return $this->findById($id);
    }

    public function incrementUsage(string $code): bool
    {
        $affected = $this->db->execute(
            'UPDATE invitation_links SET used_count = used_count + 1, updated_at = NOW() WHERE code = ?',
            [trim($code)]
        );
        return $affected > 0;
    }

    public function delete(int $id): bool
    {
        return $this->db->execute('DELETE FROM invitation_links WHERE id = ?', [$id]) > 0;
    }

    public function generateRandomCode(int $length = 12): string
    {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $code = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, $max)];
        }
        return $code;
    }

    private function cleanCode(string $code): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim($code));
        return ($clean !== '' && $clean !== null) ? $clean : $this->generateRandomCode();
    }

    /** @param array<string,mixed> $row */
    private function hydrate(array $row): InvitationLink
    {
        return new InvitationLink(
            (int) $row['id'],
            (string) $row['code'],
            (string) ($row['label'] ?? ''),
            (int) ($row['max_uses'] ?? 0),
            (int) ($row['used_count'] ?? 0),
            (bool) ($row['is_active'] ?? 1),
            isset($row['created_by']) ? (int) $row['created_by'] : null,
            (string) ($row['created_at'] ?? ''),
            (string) ($row['updated_at'] ?? '')
        );
    }
}
