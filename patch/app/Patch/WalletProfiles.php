<?php
declare(strict_types=1);

require_once __DIR__ . '/SubscriptionProfiles.php';

/** Wallet access is temporary. No package membership is written to the user. */
final class WalletProfiles
{
    // A settled subscription takes precedence even before the next job tick.
    // Match PaygJob's payment grace interval at the start of a wallet period.
    public const GRACE = 600;
    public const PERIOD = "w.mode IN ('balance','empty') AND NOT EXISTS
        (SELECT 1 FROM orders o WHERE o.userid=w.userid AND o.status=1
         AND o.packagetype=2 AND o.pay_date > w.since - " . self::GRACE . ")";
    public const FUNDED = "w.mode='balance' AND w.auto=1 AND w.balance>0";

    public static function usageSql(): string
    {
        return "SELECT t.userid, CASE WHEN t.payg_profile = 2 THEN 1000000 + t.serverid ELSE t.serverid END AS billing_id, SUM(t.u + t.d) AS bytes
			   FROM trafficlog t
			   JOIN payg_wallet w ON w.userid = t.userid
			  WHERE t.datetime > ? AND t.datetime <= ?
			    AND " . self::PERIOD . " AND t.datetime > w.since
			  GROUP BY t.userid, billing_id";
    }

    public static function ids(string $json): array
    {
        $ids = [];
        foreach (SubscriptionProfiles::read($json) as $profile) {
            if (empty($profile['enabled'])) continue;
            foreach (($profile['servers'] ?? []) as $id) {
                if ((int) $id > 0) $ids[(int) $id] = (int) $id;
            }
        }
        return array_values($ids);
    }

    public static function account(PDO $db, int $id, int $group, bool $enabled): array
    {
        $native = ['server_group' => $group];
        if (!$enabled || $id <= 0) return $native;
        $q = $db->prepare("SELECT u.server_group, CASE WHEN " . self::PERIOD . "
            THEN CASE WHEN " . self::FUNDED . " AND u.status=1 AND u.expire_in>?
                AND u.transfer_enable>u.u+u.d THEN 1 ELSE -1 END ELSE 0 END AS access_mode
            FROM user u LEFT JOIN payg_wallet w ON w.userid=u.id WHERE u.id=?");
        $q->execute([date('Y-m-d H:i:s'), $id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['access_mode'] < 0) return ['blocked'=>true];
        return ['server_group'=>(int) $row['server_group'], 'wallet'=>(int) $row['access_mode'] === 1];
    }

    /** A selected relay may authenticate at its private transport node. */
    public static function node($config, $server): ?bool
    {
        if ($config->get('payg_enabled') != 1) return null;
        $json = (string) $config->get('sub_profiles');
        if (!SubscriptionProfiles::read($json)) return null;
        $ids = self::ids($json);
        if (!$ids || (int) $server->status !== 1) return false;
        if (in_array((int) $server->id, $ids, true)) return true;
        return \Illuminate\Database\Capsule\Manager::table('servers')->whereIn('id', $ids)
            ->where('status', 1)->where('relay_type', 2)->where('relayid', $server->id)->exists();
    }

    /** Called inside the existing AND group after status, quota and suspension checks. */
    public static function feed($query, array $groups, bool $selected): void
    {
        $period = 'SELECT 1 FROM payg_wallet w WHERE w.userid=user.id AND ' . self::PERIOD;
        $query->where(static function ($native) use ($groups, $period) {
            $native->whereIn('server_group', $groups)->whereRaw("NOT EXISTS ($period)");
        });
        if ($selected) $query->orWhereRaw("EXISTS ($period AND " . self::FUNDED . ")");
    }

    /** The native serializer filters by CSV group. Present only the authorized
     * active rows with the subscriber's group for this signed read. Keep all
     * other native predicates, fields and private relay lookups intact. */
    public static function project($query, array $ids, int $group): void
    {
        $builder = $query->getQuery();
        $connection = $builder->getConnection();
        $columns = $connection->getSchemaBuilder()->getColumnListing('servers');
        $columns = array_values(array_diff($columns, ['server_group']));
        $source = $connection->table('servers')->select($columns)
            ->selectRaw('? as server_group', [(string) $group])
            ->whereIn('id', $ids)->where('status', 1);
        $builder->fromSub($source, 'servers');
    }
}
