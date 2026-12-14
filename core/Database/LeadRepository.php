<?php
declare(strict_types=1);

namespace App\Database;

use PDO;

final class LeadRepository
{
    public function __construct(private readonly PDO $db) {}

    public function saveContact(int|string $userId, string $phone, string $name, bool $consented): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO leads (user_id, phone, name, consented, channel_join_verified, created_at, updated_at) '
            . 'VALUES (:user_id, :phone, :name, :consented, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP()) '
            . 'ON DUPLICATE KEY UPDATE phone = VALUES(phone), name = VALUES(name), consented = VALUES(consented), '
            . 'channel_join_verified = 0, discount_code = NULL, channel_joined_at = NULL, updated_at = UTC_TIMESTAMP()'
        );
        $statement->execute([
            'user_id' => (string) $userId,
            'phone' => $phone,
            'name' => $name,
            'consented' => $consented ? 1 : 0,
        ]);
    }

    public function markChannelVerified(int|string $userId, string $discountCode): void
    {
        $statement = $this->db->prepare(
            'UPDATE leads SET channel_join_verified = 1, discount_code = :discount_code, '
            . 'channel_joined_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE user_id = :user_id'
        );
        $statement->execute(['discount_code' => $discountCode, 'user_id' => (string) $userId]);
    }
}
