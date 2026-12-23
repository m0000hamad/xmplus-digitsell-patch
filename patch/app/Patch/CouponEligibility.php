<?php
declare(strict_types=1);

namespace App\Patch;

use PDO;

final class CouponEligibility
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function rule(int $couponId): array
    {
        $query = $this->db->prepare('SELECT fresh, unique_ip, audience FROM patch_coupon_rules WHERE coupon_id = ?');
        $query->execute([$couponId]);
        $rule = $query->fetch(PDO::FETCH_ASSOC);
        $audience = (string) ($rule['audience'] ?? 'all');

        return [
            'fresh' => !empty($rule['fresh']),
            'unique_ip' => !empty($rule['unique_ip']),
            'audience' => in_array($audience, ['new', 'old'], true) ? $audience : 'all',
        ];
    }

    public function store(int $couponId, bool $fresh, bool $uniqueIp, ?string $audience = null): void
    {
        $current = $this->rule($couponId);
        if ($audience === null) {
            $audience = $current['audience'];
        }
        if (!in_array($audience, ['all', 'new', 'old'], true)) {
            $audience = 'all';
        }
        if (!$fresh && !$uniqueIp && $audience === 'all') {
            $this->db->prepare('DELETE FROM patch_coupon_rules WHERE coupon_id = ?')->execute([$couponId]);
            return;
        }
        $query = $this->db->prepare('INSERT INTO patch_coupon_rules (coupon_id, fresh, unique_ip, audience) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE fresh = VALUES(fresh), unique_ip = VALUES(unique_ip), audience = VALUES(audience)');
        $query->execute([$couponId, (int) $fresh, (int) $uniqueIp, $audience]);
    }

    public function reasonForCode(string $code, int $userId): ?string
    {
        $query = $this->db->prepare('SELECT digitsell_coupon_eligibility(?, ?)');
        $query->execute([$code, $userId]);
        $reason = $query->fetchColumn();
        return is_string($reason) ? $reason : null;
    }
}
