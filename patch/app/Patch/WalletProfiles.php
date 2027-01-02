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

    public const HAD_PLAN = 'EXISTS (SELECT 1 FROM orders paid WHERE paid.userid=w.userid AND paid.status=1 AND paid.packagetype=2)';

    /** null means unrestricted for former subscribers. An empty array grants nothing. */
    public static function groups(bool $hadPlan, string $allowed, int $default): ?array
    {
        if (!$hadPlan) return $default > 0 ? [$default] : [];
        $list = json_decode($allowed, true);
        if (!is_array($list)) return [];
        if ($list === [] && trim($allowed) === '[]') return null;
        return array_values(array_unique(array_filter(array_map('intval', $list), static function ($id) {
            return $id > 0;
        })));
    }

    /** A single authorized group must match BOTH the link and its active node. */
    public static function selections(array $profiles, ?array $groups, array $nodes): array
    {
        $slots = [];
        foreach ($profiles as $index => $profile) {
            if (empty($profile['enabled'])) continue;
            $linkGroups = array_map('intval', $profile['groups'] ?? []);
            if ($groups !== null) $linkGroups = array_intersect($linkGroups, $groups);
            foreach ($profile['servers'] ?? [] as $id) {
                $id = (int) $id;
                if ($id <= 0 || !isset($nodes[$id])) continue;
                $nodeGroups = array_map('intval', explode(',', (string) $nodes[$id]));
                if (array_intersect($linkGroups, $nodeGroups)) $slots[$index][] = $id;
            }
        }
        return $slots;
    }

    public static function account(PDO $db, int $id, int $group, bool $enabled): array
    {
        $native = ['server_group' => $group];
        if (!$enabled || $id <= 0) return $native;
        $q = $db->prepare("SELECT u.server_group, " . self::HAD_PLAN . " AS had_plan, CASE WHEN " . self::PERIOD . "
            THEN CASE WHEN " . self::FUNDED . " AND u.status=1 AND u.expire_in>?
                AND u.transfer_enable>u.u+u.d THEN 1 ELSE -1 END ELSE 0 END AS access_mode
            FROM user u LEFT JOIN payg_wallet w ON w.userid=u.id WHERE u.id=?");
        $q->execute([date('Y-m-d H:i:s'), $id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['access_mode'] < 0) return ['blocked'=>true];
        $native = ['server_group'=>(int) $row['server_group']];
        if (!(int) $row['access_mode']) return $native;
        $settings = $db->query("SELECT name,value FROM settings WHERE name IN ('payg_allowed_groups','payg_group','sub_profiles')")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $groups = self::groups((bool) $row['had_plan'], (string) ($settings['payg_allowed_groups'] ?? '[]'),
            (int) ($settings['payg_group'] ?? 0));
        if ($groups === []) return ['blocked'=>true];
        $profiles = SubscriptionProfiles::read((string) ($settings['sub_profiles'] ?? '[]'));
        if (!$profiles) return $native;
        $nodes = $db->query('SELECT id,server_group FROM servers WHERE status=1')->fetchAll(PDO::FETCH_KEY_PAIR);
        $slots = self::selections($profiles, $groups, $nodes);
        if (!$slots) return ['blocked'=>true];
        return $native + ['wallet'=>true, 'wallet_slots'=>$slots];
    }

    /** Evaluate both customer populations for the node and its public relays. */
    public static function node($config, $server): ?array
    {
        if ($config->get('payg_enabled') != 1) return null;
        $profiles = SubscriptionProfiles::read((string) $config->get('sub_profiles'));
        if (!$profiles) return null;
        if ((int) $server->status !== 1) return [false,false];
        $nodes = \Illuminate\Database\Capsule\Manager::table('servers')
            ->where('status', 1)->where('relay_type', 2)->where('relayid', $server->id)
            ->pluck('server_group', 'id')->all();
        $nodes[(int) $server->id] = $server->server_group;
        $allowed = $config->get('payg_allowed_groups');
        $allowed = $allowed === false || $allowed === null ? '[]' : (string) $allowed;
        $default = (int) $config->get('payg_group');
        return [(bool) self::selections($profiles, self::groups(false, $allowed, $default), $nodes),
            (bool) self::selections($profiles, self::groups(true, $allowed, $default), $nodes)];
    }

    /** Called inside the existing AND group after status, quota and suspension checks. */
    public static function feed($query, array $groups, array $access): void
    {
        $period = 'SELECT 1 FROM payg_wallet w WHERE w.userid=user.id AND ' . self::PERIOD;
        $query->where(static function ($native) use ($groups, $period) {
            $native->whereIn('server_group', $groups)->whereRaw("NOT EXISTS ($period)");
        });
        [$first, $former] = $access;
        if (!$first && !$former) return;
        $history = $first === $former ? '' : ' AND ' . ($former ? '' : 'NOT ') . self::HAD_PLAN;
        $query->orWhereRaw("EXISTS ($period AND " . self::FUNDED . $history . ")");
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
