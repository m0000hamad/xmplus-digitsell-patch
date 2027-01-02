<?php
declare(strict_types=1);

require_once __DIR__ . '/WalletProfiles.php';

final class ServerProfileCards
{
    /** Supply the native card serializer with the same selection as wallet subscriptions. */
    public static function scopeWallet($query, string $json, array $account): void
    {
        if (empty($account['wallet']) || !empty($account['blocked']) || !SubscriptionProfiles::read($json)) return;
        $ids = [];
        foreach (SubscriptionProfiles::sources(SubscriptionProfiles::read($json), $account) as $source) {
            $ids = array_merge($ids, $source['servers']);
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            $query->whereIn('servers.id', []);
            return;
        }
        $dependencies = \Illuminate\Database\Capsule\Manager::table('servers')
            ->whereIn('id', $ids)->where('status', 1)->where('relay_type', 2)
            ->pluck('relayid')->all();
        $selected = SubscriptionProfiles::queryIds($ids, array_map('intval', $dependencies), $query->getQuery()->wheres ?? []);
        if ($selected === $ids) WalletProfiles::project($query, $ids, (int) $account['server_group']);
        $query->whereIn('servers.id', $selected);
    }

    public static function expand(iterable $cards, array $settings, array $user): array
    {
        if (!empty($user['blocked'])) return [];
        $configured = SubscriptionProfiles::read((string) ($settings['sub_profiles'] ?? '[]'));
        if (!$configured) return is_array($cards) ? $cards : iterator_to_array($cards, false);
        $slots = [];
        foreach (SubscriptionProfiles::sources($configured, $user) as $index => $profile) {
            foreach ($profile['servers'] ?? [] as $id) $slots[(int) $id][] = $index + 1;
        }
        $result = [];
        foreach ($cards as $card) {
            $id = (int) $card['id'];
            if (empty($slots[$id])) continue;
            $billing = json_decode((string) ($settings['server_profile_billing_' . $id] ?? '{}'), true);
            $domains = json_decode((string) ($settings['server_profile_domains_' . $id] ?? '{}'), true);
            $variants = [];
            foreach ($slots[$id] as $slot) {
                $port = null;
                if (!empty($billing['enabled'])) {
                    $port = filter_var($billing['ports'][$slot] ?? null, FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1, 'max_range' => 65535]]);
                    if (!$port) continue;
                }
                $label = $card['name'];
                $host = (string) ($domains[$slot] ?? '');
                $link = self::link((string) $card['link'], $host, $port, $label);
                if ($link === null && $host === '' && $port === null) $link = (string) $card['link'];
                if (!$link) continue;
                $name = $port === null ? $label : $label . ' (' . $port . ')';
                $variants[$link] = array_replace($card, ['name' => $name, 'link' => $link]);
            }
            foreach ($variants as $variant) $result[] = $variant;
        }
        return $result;
    }

    /** Preserve credentials, TLS/SNI, transport, plugin and all native query options. */
    public static function link(string $link, string $host, ?int $port, string $name): ?string
    {
        if (strpos($link, 'vmess://') === 0) {
            $payload = self::decode(substr($link, 8));
            $config = $payload === false ? null : json_decode($payload, true);
            if (!is_array($config) || !isset($config['add'], $config['port'])) return null;
            if ($host !== '') $config['add'] = $host;
            if ($port !== null) $config['port'] = $port;
            $config['ps'] = $name;
            return 'vmess://' . base64_encode(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        if (!preg_match('~^(vless|trojan|ss)://([^#]*)(?:#.*)?$~s', $link, $match)) return null;
        $scheme = $match[1];
        $body = $match[2];
        // Legacy Shadowsocks encodes the entire userinfo@host:port, unlike SIP002.
        $legacy = $scheme === 'ss' && strpos($body, '@') === false;
        if ($legacy) {
            $queryAt = strpos($body, '?');
            $query = $queryAt === false ? '' : substr($body, $queryAt);
            $body = self::decode($queryAt === false ? $body : substr($body, 0, $queryAt));
            if ($body === false) return null;
        }
        if (!preg_match('~^(.*@)(\[[^\]]+\]|[^:/?]+):([0-9]+)(.*)$~s', $body, $endpoint)) return null;
        $address = $host === '' ? $endpoint[2] : $host;
        if (strpos($address, ':') !== false && $address[0] !== '[') $address = '[' . $address . ']';
        $body = $endpoint[1] . $address . ':' . ($port ?? $endpoint[3]) . $endpoint[4];
        if ($legacy) $body = base64_encode($body) . $query;
        return $scheme . '://' . $body . '#' . rawurlencode($name);
    }

    private static function decode(string $value)
    {
        return base64_decode(strtr($value, '-_', '+/'), true);
    }
}
