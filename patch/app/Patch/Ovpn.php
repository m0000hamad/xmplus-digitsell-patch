<?php
/**
 * OpenVPN servers on the same subscription.
 *
 * Included by public/xmplus-patch.php, in its global scope, before the blanket
 * requireAdmin(): the node actions are called by the OpenVPN servers and the
 * profile download by ordinary users. Borrows db(), fail(), done(), setting(),
 * putSetting(), startPanelSession(), requireAdmin() and requireToken(). Every
 * path ends in done() or fail().
 *
 * An OpenVPN server runs node/openvpn/ovpn-agent.py next to OpenVPN, holding
 * OpenVPN's management socket with --management-client-auth. For each login
 * it asks ovpn.auth; once a minute it sends every session's running byte
 * counters to ovpn.push. The growth since the last push is added to
 * user.u / user.d (times the node's multiplier, as the panel does for its own
 * servers) and written to trafficlog (raw), so the plan's quota, the wallet
 * billing in PaygJob, the charts and the reports count OpenVPN like any other
 * server. The answer names the sessions whose account may no longer connect
 * (plan over, quota used, disabled, moved to another group) and the agent
 * kills them - the same cut-off the Xray nodes apply.
 *
 *   node, header X-Ovpn-Node / X-Ovpn-Key:
 *     ovpn.hello      the node reports its address and what a profile needs
 *     ovpn.auth       may this login connect (JSON: user, pass, ip)
 *     ovpn.push       session counters; answers the sessions to kill
 *   customer, panel session:
 *     ovpn.profile    the .ovpn file for one node
 *   admin, panel session (+ patch_csrf token for writes):
 *     ovpn.admin / ovpn.sessions                      reports (GET)
 *     ovpn.save / ovpn.nodesave / ovpn.nodekey / ovpn.nodedel
 *
 * Logins are "u<user id>". The password is derived from the account's uuid
 * and the `ovpn_secret` setting (see vpnPassword(); User::ovpnPassword()
 * must stay identical), so resetting the subscription link in the panel also
 * changes the OpenVPN password, and nothing extra has to be stored.
 *
 * What is not about OpenVPN - the derived password, the account checks, the
 * direct-route lists, writing into the panel's own tables - lives in
 * app/Patch/Vpn.php and is shared with WireGuard (app/Patch/Wg.php).
 *
 * Nodes are not rows in `servers`: the panel's encoded subscription builder
 * would put them into every customer's Xray link. Their traffic is logged
 * under the virtual server id OVPN_SERVER_BASE + node id, which PaygJob and
 * the price list know about.
 */

declare(strict_types=1);

require_once __DIR__ . '/Vpn.php';

const OVPN_SERVER_BASE = 900000;
/* a session not pushed for this long has gone; a node silent this long is down */
const OVPN_STALE = 180;
const OVPN_PUSH_INTERVAL = 60;
// OpenVPN 2.4 accepts up to 64 remote lines.
const OVPN_MAX_REMOTES = 64;

// ------------------------------------------------------------------ helpers

function ovpnSetting(string $name, string $fallback): string
{
    return vpnSetting($name, $fallback);
}

function ovpnEnabled(): bool
{
    return ovpnSetting('ovpn_enabled', '0') === '1';
}

function ovpnServerId(int $nodeId): int
{
    return OVPN_SERVER_BASE + $nodeId;
}

/** Keep in step with User::ovpnPassword(). */
function ovpnPassword(int $userId, string $uuid): string
{
    return vpnPassword($userId, $uuid, 'ovpn_secret');
}

// -------------------------------------------------------------------- nodes

function ovpnNode(int $id): ?array
{
    $statement = db()->prepare('SELECT * FROM ovpn_node WHERE id = ? LIMIT 1');
    $statement->execute([$id]);
    $row = $statement->fetch();

    return $row === false ? null : $row;
}

/** The calling OpenVPN server, by the key it was given when it was added. */
function ovpnRequireNode(): array
{
    $id = (int) ($_SERVER['HTTP_X_OVPN_NODE'] ?? 0);
    $key = (string) ($_SERVER['HTTP_X_OVPN_KEY'] ?? '');

    if ($id <= 0 || strlen($key) < 32) {
        fail('node credentials missing', 403);
    }

    $node = ovpnNode($id);

    if ($node === null || !hash_equals((string) $node['keyhash'], hash('sha256', $key))) {
        fail('unknown node or wrong key', 403);
    }

    return $node;
}

/**
 * The domain OpenVPN's certificate should be for: the one customers connect
 * to, or '' when they get an IP. Agents from 1.4.0 issue it themselves
 * (digitsell-ovpn-cert) and report it back as cert_name.
 */
function ovpnCertWanted(array $node): string
{
    $domain = vpnDomainName(vpnNodeHost($node));
    if ($domain !== '') {
        return $domain;
    }

    $routes = vpnNodeRelayRoutes($node);
    // Every relay forwards to this backend and verifies the same certificate.
    return $routes === [] ? '' : (vpnDomainName((string) ($node['cert_name'] ?? '')) ?: $routes[0]['host']);
}

/** The name customer files may check the server by: only once the server has it. */
function ovpnCertReady(array $node): string
{
    $wanted = ovpnCertWanted($node);

    return $wanted !== '' && $wanted === strtolower((string) ($node['cert_name'] ?? '')) ? $wanted : '';
}

/** "443, 8443" -> [443, 8443]: at most $max, in the order given, each once. */
function ovpnPortList($value, int $max = VPN_MAX_SELECTED_PORTS): array
{
    $ports = [];

    foreach (preg_split('~[\s,،]+~u', (string) $value) ?: [] as $item) {
        if ($item === '') {
            continue;
        }
        if (!preg_match('~^[0-9]{1,5}$~', $item) || (int) $item < 1 || (int) $item > 65535) {
            return [];
        }
        $ports[(int) $item] = (int) $item;
    }

    return array_slice(array_values($ports), 0, $max);
}

function ovpnProtoName($value): string
{
    return strpos(strtolower((string) $value), 'tcp') === 0 ? 'tcp' : 'udp';
}

/**
 * What the node runs, per protocol: ['udp' => ['port' => 1194, 'all_ports' =>
 * true, 'excluded' => [22, 80]], 'tcp' => [...]]. Agents from 1.2.0 report it
 * in listen_json; an older agent's single instance is read from proto / port /
 * all_ports / excluded_ports. Empty until the node has reported once.
 */
function ovpnListen(array $node): array
{
    $listen = [];
    $decoded = json_decode((string) ($node['listen_json'] ?? ''), true);

    if (is_array($decoded) && $decoded !== []) {
        foreach (['udp', 'tcp'] as $proto) {
            if (isset($decoded[$proto]) && is_array($decoded[$proto])) {
                $item = $decoded[$proto];
                $listen[$proto] = [
                    'port'      => (int) ($item['port'] ?? 0) ?: (int) $node['port'],
                    'all_ports' => !empty($item['all_ports']),
                    'excluded'  => ovpnPortList(implode(' ', array_map('intval', (array) ($item['excluded'] ?? []))), 65535),
                    // the free ports the node suggested (agents from 1.3.0), kept while they stay free
                    'auto'      => ovpnPortList(implode(' ', array_map('intval', (array) ($item['auto'] ?? [])))),
                ];
            }
        }
        return $listen;
    }

    if ((int) $node['heartbeat'] <= 0 && trim((string) $node['host']) === '') {
        return [];
    }

    $listen[ovpnProtoName($node['proto'])] = [
        'port'      => (int) $node['port'],
        'all_ports' => (int) ($node['all_ports'] ?? 0) === 1,
        'excluded'  => ovpnPortList(str_replace(',', ' ', (string) ($node['excluded_ports'] ?? '')), 65535),
    ];

    return $listen;
}

/** The protocols customers get from this node, UDP first. */
function ovpnOffered(array $node): array
{
    $running = array_keys(ovpnListen($node));
    $offer = (string) ($node['offer'] ?? '');
    $wanted = in_array($offer, ['udp', 'tcp'], true) ? [$offer] : ['udp', 'tcp'];

    return array_values(array_filter(['udp', 'tcp'], static function ($proto) use ($running, $wanted) {
        return in_array($proto, $running, true) && in_array($proto, $wanted, true);
    }));
}

/** The ports customers are sent to for a protocol: the panel's choice, else OpenVPN's own. */
function ovpnNodePorts(array $node, string $proto = 'udp'): array
{
    $ports = ovpnPortList($proto === 'tcp' ? ($node['public_ports_tcp'] ?? '') : ($node['public_ports'] ?? ''));

    $listen = ovpnListen($node);
    $listenPort = (int) ($listen[$proto]['port'] ?? $node['port']);
    $priced = vpnRelayIngressRoutes(vpnNodeRelayRoutes($node));
    $ports = $ports ?: (($listen[$proto]['auto'] ?? []) ?: [$listenPort]);
    $ports = array_values(array_diff($ports, array_keys($priced[$proto])));

    return $ports ?: (isset($priced[$proto][$listenPort]) ? [] : [$listenPort]);
}

function ovpnValidateRouteRates(array $node, array $routes, array $primaryPorts): void
{
    $priced = vpnRelayIngressRoutes($routes);
    if ($priced['udp'] === [] && $priced['tcp'] === []) {
        foreach ($routes as $route) {
            if (isset($route['rate'])) {
                fail('choose custom ports for a priced route');
            }
        }
        return;
    }
    if (empty($node['route_tracking']) || !ovpnNodeLive($node)) {
        fail('the OpenVPN agent must report ingress tracking before saving a route multiplier');
    }
    $listen = ovpnListen($node);
    $offered = ovpnOffered($node);
    foreach ($routes as $index => $route) {
        foreach (['udp', 'tcp'] as $proto) {
            $selection = vpnRelayPortSelection($route, $proto);
            if ($selection === 'auto' && isset($route['rate'])) {
                fail('choose custom ports or disable the protocol for a priced route');
            }
            if ($selection === 'auto' || $selection === 'off') {
                continue;
            }
            foreach (vpnSelectedPorts($selection) as $port) {
                $owner = $priced[$proto][$port]['index'] ?? null;
                if ($owner !== null && ($owner !== $index || in_array($port, $primaryPorts[$proto], true))) {
                    fail(strtoupper($proto) . ' port ' . $port . ' must belong to only one priced route');
                }
                if (isset($route['rate']) && (!in_array($proto, $offered, true)
                    || (!$listen[$proto]['all_ports'] && $port !== $listen[$proto]['port'])
                    || in_array($port, $listen[$proto]['excluded'], true))) {
                    fail(strtoupper($proto) . ' port ' . $port . ' is not available on the OpenVPN backend');
                }
            }
        }
    }
}

/** Ordered public endpoints. A selected relay excludes the main address and other relays. */
function ovpnProfileRemotes(array $node, array $protocols, ?int $routeId = null): array
{
    $routes = vpnNodeRelayRoutes($node, $protocols);
    if ($routeId > 0) {
        $routes = isset($routes[$routeId - 1]) ? [$routes[$routeId - 1]] : [];
    } else {
        if ($routeId === 0) {
            $routes = [];
        }
        $host = vpnNodeHost($node);
        if ($host !== '') {
            array_unshift($routes, ['host' => $host, 'udp' => '', 'tcp' => '']);
        }
    }

    $remotes = [];
    $byPortIndex = [];
    foreach ($routes as $route) {
        foreach ($protocols as $proto) {
            $selection = vpnRelayPortSelection($route, $proto);
            $ports = $selection === 'auto' ? ovpnNodePorts($node, $proto) : ovpnPortList($selection);
            foreach ($ports as $index => $port) {
                $host = $route['host'];
                $key = $proto . ' ' . $host . ' ' . $port;
                $remotes[$key] = [$host, $port, $proto];
                $byPortIndex[$index][$key] = $remotes[$key];
            }
        }
    }

    // Let each route try its first port for each protocol before trying backup ports.
    if (($routeId === null && count($routes) > 1) || count($remotes) > OVPN_MAX_REMOTES) {
        ksort($byPortIndex);
        $remotes = array_merge(...array_values($byPortIndex));
    }
    return array_slice(array_values($remotes), 0, OVPN_MAX_REMOTES);
}

/** A port shared by multiple downloads cannot identify a named route. */
function ovpnObservedRoutes(array $node): array
{
    $protocols = ovpnOffered($node);
    $claims = ['udp' => [], 'tcp' => []];
    $routes = [0 => ['name' => '', 'rate' => (float) $node['rate']]];
    foreach (vpnNodeRelayRoutes($node, $protocols) as $index => $route) {
        $routes[$index + 1] = [
            'name' => $route['name'] ?? $route['host'],
            'rate' => (float) ($route['rate'] ?? $node['rate']),
        ];
    }

    foreach ($routes as $id => $route) {
        foreach (ovpnProfileRemotes($node, $protocols, $id) as [, $port, $proto]) {
            $claims[$proto][$port] = array_key_exists($port, $claims[$proto])
                ? null : $route + ['id' => $id];
        }
    }
    return $claims;
}

function ovpnUsageName(string $node, string $route = ''): string
{
    $name = 'OpenVPN · ' . $node . ($route === '' ? '' : ' · ' . $route);
    return preg_match('~^.{0,191}~us', $name, $match) === 1 ? $match[0] : $name;
}

/** Preserve historical log labels when the same tunnel is renamed. */
function ovpnPreserveUsageAliases(array $node, string $newName, array $routes): array
{
    $identity = static function (array $route): string {
        $parts = [$route['host']];
        foreach (['udp', 'tcp'] as $protocol) {
            $selection = vpnRelayPortSelection($route, $protocol);
            $ports = ovpnPortList($selection);
            sort($ports);
            $parts[] = $ports === [] ? $selection : implode(',', $ports);
        }
        return implode('|', $parts);
    };
    $previous = [];
    foreach (vpnNodeRelayRoutes($node) as $route) {
        $previous[$identity($route)] = $route;
    }
    foreach ($routes as &$route) {
        $key = $identity($route);
        if (!isset($previous[$key])) {
            continue;
        }
        $old = $previous[$key];
        $aliases = $old['usage_aliases'] ?? [];
        $aliases[] = ovpnUsageName($node['name'], $old['name'] ?? $old['host']);
        $current = ovpnUsageName($newName, $route['name'] ?? $route['host']);
        $route['usage_aliases'] = array_values(array_unique(array_diff($aliases, [$current])));
        if ($route['usage_aliases'] === []) {
            unset($route['usage_aliases']);
        }
    }
    unset($route);
    return $routes;
}

/** Merge only labels that identify a single current route on the same node. */
function ovpnUsageAliasMap(array $entries): array
{
    $current = array_fill_keys(array_column($entries, 'log_name'), true);
    $aliases = [];
    foreach ($entries as $entry) {
        foreach ($entry['usage_aliases'] ?? [] as $alias) {
            if (!isset($current[$alias])) {
                $aliases[$alias] = array_key_exists($alias, $aliases) && $aliases[$alias] !== $entry['log_name']
                    ? null : $entry['log_name'];
            }
        }
    }
    return array_filter($aliases);
}

/**
 * Which OpenVPN instances the agent could reach at its last report:
 * ['udp' => true, 'tcp' => false]. Null for agents older than 1.3.0, which
 * say nothing about it.
 */
function ovpnNodeUp(array $node): ?array
{
    $decoded = json_decode((string) ($node['up_json'] ?? ''), true);

    if (!is_array($decoded) || $decoded === []) {
        return null;
    }

    $up = [];
    foreach (['udp', 'tcp'] as $proto) {
        if (array_key_exists($proto, $decoded)) {
            $up[$proto] = !empty($decoded[$proto]);
        }
    }

    return $up === [] ? null : $up;
}

/** The offered protocols whose OpenVPN is not running, per the last report. */
function ovpnNodeDownProtos(array $node): array
{
    $up = ovpnNodeUp($node);

    if ($up === null) {
        return [];
    }

    return array_values(array_filter(ovpnOffered($node), static function ($proto) use ($up) {
        return isset($up[$proto]) && !$up[$proto];
    }));
}

/**
 * Reporting and at least one offered OpenVPN running. A silent agent is down,
 * and so is an agent that reports every instance stopped.
 */
function ovpnNodeLive(array $node): bool
{
    if ((int) $node['heartbeat'] <= time() - OVPN_STALE) {
        return false;
    }

    $offered = ovpnOffered($node);

    return $offered === [] || count(ovpnNodeDownProtos($node)) < count($offered);
}

/** A node a customer can be given a profile for. */
function ovpnNodeUsable(array $node): bool
{
    return (int) $node['enabled'] === 1
        && (vpnNodeHost($node) !== '' || vpnNodeRelayRoutes($node, ovpnOffered($node)) !== [])
        && trim((string) $node['ca']) !== '' && trim((string) $node['tls_crypt']) !== ''
        && ovpnOffered($node) !== [];
}

// ------------------------------------------------------------------ bypass

/*
 * Addresses that go outside the tunnel. The customer's file carries
 * `route <network> <mask> net_gateway` for each of them: net_gateway is the
 * client's own default gateway, and a route to it is more specific than the
 * tunnel's default, so those destinations leave directly. The lists themselves
 * live in app/Patch/Vpn.php, shared with WireGuard, which applies them on the
 * server instead; see that file for what they hold and where they come from.
 */

/** One `route … net_gateway` line per destination that skips the tunnel. */
function ovpnBypassLines(): array
{
    $lines = [];

    foreach (vpnBypassNets() as [$network, $bits]) {
        $mask = (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
        $lines[] = 'route ' . long2ip($network) . ' ' . long2ip($mask) . ' net_gateway';
    }

    return $lines;
}

// -------------------------------------------------------------------- users

/**
 * Why this account may not use this node right now, or '' when it may.
 * OpenVPN keeps no list of who is connected, so this is the reading the admin
 * dashboard uses, and ovpnPush() applies it again to cut the sessions of
 * accounts that may no longer connect.
 */
function ovpnRefusal(?array $user, array $node): string
{
    return vpnRefusal($user, $node, ovpnEnabled() ? '1' : '0');
}

/**
 * The account's device limit, counted over the addresses the Xray nodes
 * reported in online_ip and the live OpenVPN sessions. An address already
 * connected does not count twice.
 */
function ovpnOverIpLimit(array $user, string $ip): bool
{
    return vpnOverIpLimit($user, $ip, 'ovpn_session', OVPN_STALE);
}

// ------------------------------------------------------------- node actions

/**
 * The one block between $begin and $end, and nothing else: whatever is kept
 * here ends up inside every customer's profile, so comments around it (the
 * tls-crypt key file starts with some) are dropped and the body may only be
 * base64 / hex.
 */
function ovpnPem(string $text, string $begin, string $end): string
{
    $text = str_replace("\r", '', $text);
    $pattern = '~' . preg_quote($begin, '~') . '\n([A-Za-z0-9+/=\n]+?)\n?' . preg_quote($end, '~') . '~';

    if (strlen($text) > 16384 || !preg_match($pattern, $text, $match)) {
        return '';
    }

    return $begin . "\n" . trim($match[1]) . "\n" . $end;
}

function ovpnHello(): void
{
    $node = ovpnRequireNode();
    $body = vpnJsonBody();

    $host = trim((string) ($body['host'] ?? ''));
    if ($host !== '' && !preg_match('~^[A-Za-z0-9.:-]{1,253}$~', $host)) {
        fail('bad host');
    }

    $port = (int) ($body['port'] ?? 0);
    if ($port < 1 || $port > 65535) {
        fail('bad port');
    }

    $proto = strtolower((string) ($body['proto'] ?? 'udp'));
    $proto = strpos($proto, 'tcp') === 0 ? 'tcp' : 'udp';

    $ca = ovpnPem((string) ($body['ca'] ?? ''), '-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----');
    $tlsCrypt = ovpnPem((string) ($body['tls_crypt'] ?? ''),
        '-----BEGIN OpenVPN Static key V1-----', '-----END OpenVPN Static key V1-----');

    if ($ca === '' || $tlsCrypt === '') {
        fail('ca or tls_crypt missing or malformed');
    }
    require_once __DIR__ . '/NodeTransition.php';
    try { $pair = transitionPair(db(),'openvpn',(int)$node['id']); }
    catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; $pair = null; }
    if ($pair && transitionSide($pair) === 'new') {
        // Keep the published endpoint, ports and credentials stable during overlap.
        if (trim($ca) !== trim((string)$node['ca']) || trim($tlsCrypt) !== trim((string)$node['tls_crypt'])) {
            fail('different OpenVPN identity');
        }
        done(['node'=>(int)$node['id'],'name'=>$node['name'],'interval'=>OVPN_PUSH_INTERVAL,'cert_name'=>ovpnCertWanted($node)]);
    }

    $version = substr(preg_replace('~[^A-Za-z0-9._-]~', '', (string) ($body['version'] ?? '')), 0, 32);

    $cleanPorts = static function ($list): array {
        $ports = [];
        foreach (is_array($list) ? $list : [] as $item) {
            if (is_int($item) && $item >= 1 && $item <= 65535) {
                $ports[$item] = $item;
            }
        }
        ksort($ports);
        return array_slice(array_values($ports), 0, 2000);
    };

    // agents from 1.1.0 redirect every port and say which ones they leave alone
    $allPorts = !empty($body['all_ports']) ? 1 : 0;
    $excluded = $cleanPorts($body['excluded'] ?? []);

    // agents from 1.2.0 describe every instance they run (UDP and / or TCP)
    $before = ovpnListen($node);
    $listen = [];
    foreach (is_array($body['listen'] ?? null) ? $body['listen'] : [] as $name => $item) {
        $name = ovpnProtoName($name);
        $itemPort = (int) ($item['port'] ?? 0);
        if (is_array($item) && $itemPort >= 1 && $itemPort <= 65535) {
            $itemExcluded = $cleanPorts($item['excluded'] ?? []);
            $itemAll = !empty($item['all_ports']);

            // the ports customers get when the admin chose none: the node's
            // suggestion (agents from 1.3.0), but one that was in use stays as
            // long as it can still work, so downloaded files keep working
            $itemBusy = $cleanPorts($item['busy'] ?? []);
            $suggested = ovpnPortList(implode(' ', array_map('intval', array_filter(
                is_array($item['suggested'] ?? null) ? $item['suggested'] : [], 'is_int'))));
            $available = array_diff(array_merge($before[$name]['auto'] ?? [], $suggested), $itemExcluded, $itemBusy);
            $auto = $itemAll && $available !== [] ? array_slice(array_values(array_unique($available)), 0, 6) : [$itemPort];

            $listen[$name] = [
                'port'      => $itemPort,
                'all_ports' => $itemAll,
                'excluded'  => $itemExcluded,
                'auto'      => $auto,
            ];
        }
    }

    db()->prepare('UPDATE ovpn_node SET host = ?, port = ?, proto = ?, ca = ?, tls_crypt = ?, agent_version = ?,
                          all_ports = ?, excluded_ports = ?, listen_json = ?, cert_name = ?, route_tracking = ?,
                          heartbeat = IF(heartbeat = 0, ?, heartbeat), updated = ? WHERE id = ?')
        ->execute([$host, $port, $proto, $ca, $tlsCrypt, $version, $allPorts, implode(',', $excluded),
            $listen === [] ? null : json_encode($listen), vpnDomainName((string) ($body['cert_name'] ?? '')),
            ($body['route_tracking'] ?? false) === true ? 1 : 0, time(), time(), (int) $node['id']]);

    $node['host'] = $host;
    done(['node' => (int) $node['id'], 'name' => (string) $node['name'], 'interval' => OVPN_PUSH_INTERVAL,
        'cert_name' => ovpnCertWanted($node)]);
}

function ovpnAuth(): void
{
    vpnTimezone();
    $node = ovpnRequireNode();
    $body = vpnJsonBody();

    $login = (string) ($body['user'] ?? '');
    $pass = (string) ($body['pass'] ?? '');
    $ip = substr(trim((string) ($body['ip'] ?? '')), 0, 64);

    $user = vpnUser(vpnUserIdFromLogin($login));
    $expected = $user === null ? '' : ovpnPassword((int) $user['id'], (string) ($user['uuid'] ?? ''));

    if ($user === null || $expected === '' || !hash_equals($expected, strtolower(trim($pass)))) {
        done(['allow' => false, 'reason' => 'password']);
    }

    $reason = ovpnRefusal($user, $node);
    $priced = vpnRelayIngressRoutes(vpnNodeRelayRoutes($node));
    if ($reason === '' && ($priced['udp'] !== [] || $priced['tcp'] !== [])
        && (!in_array($body['ingress_proto'] ?? '', ['udp', 'tcp'], true) || ovpnIngressPort($body) === 0)) {
        $reason = 'ingress';
    }

    if ($reason === '' && ovpnOverIpLimit($user, $ip)) {
        $reason = 'iplimit';
    }

    done(['allow' => $reason === '', 'reason' => $reason, 'user' => vpnLogin((int) $user['id'])]);
}

function ovpnIngressPort(array $report): int
{
    $port = $report['ingress_port'] ?? 0;
    return is_int($port) && $port >= 1 && $port <= 65535 ? $port : 0;
}

function ovpnPush(): void
{
    vpnTimezone();
    $node = ovpnRequireNode();
    $body = vpnJsonBody();
    $pdo = db();
    $now = time();
    $nodeId = (int) $node['id'];
    $rate = max(0.0, (float) $node['rate']);
    $serverId = ovpnServerId($nodeId);
    $observedRoutes = ovpnObservedRoutes($node);

    $reports = [];
    foreach (['sessions' => false, 'closed' => true] as $key => $closed) {
        foreach (is_array($body[$key] ?? null) ? $body[$key] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $sid = (string) ($item['sid'] ?? '');
            if (!preg_match('~^[A-Za-z0-9._:-]{1,80}$~', $sid)) {
                continue;
            }
            $reports[] = [
                'sid'    => $sid,
                'userid' => vpnUserIdFromLogin((string) ($item['user'] ?? '')),
                'ip'     => substr(trim((string) ($item['ip'] ?? '')), 0, 64),
                'vip'    => substr(trim((string) ($item['vip'] ?? '')), 0, 64),
                'rx'     => max(0, (int) ($item['rx'] ?? 0)),
                'tx'     => max(0, (int) ($item['tx'] ?? 0)),
                'closed' => $closed,
                'ingress_proto' => in_array($item['ingress_proto'] ?? '', ['udp', 'tcp'], true) ? $item['ingress_proto'] : '',
                'ingress_port' => ovpnIngressPort($item),
            ];
        }
    }

    $usage = [];   // account and ingress route => raw counters and rate
    $live = [];    // sid => user id, sessions still connected

    $pdo->beginTransaction();

    try {
        $find = $pdo->prepare('SELECT id, userid, rx, tx, closed, ingress_proto, ingress_port FROM ovpn_session WHERE nodeid = ? AND sid = ? FOR UPDATE');
        $create = $pdo->prepare('INSERT INTO ovpn_session (nodeid, sid, userid, ip, vip, rx, tx, started, seen, closed, ingress_proto, ingress_port)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $update = $pdo->prepare('UPDATE ovpn_session SET rx = ?, tx = ?, ip = ?, vip = ?, seen = ?, closed = ?, ingress_proto = ?, ingress_port = ? WHERE id = ?');

        foreach ($reports as $report) {
            if ($report['userid'] <= 0) {
                continue;
            }

            $find->execute([$nodeId, $report['sid']]);
            $row = $find->fetch();
            $closedAt = $report['closed'] ? $now : 0;
            // a session belongs to the account it connected as
            $owner = $row === false ? $report['userid'] : (int) $row['userid'];
            // Pin a connection to its first observed ingress, including on retransmitted reports.
            $ingressPort = (int) ($row['ingress_port'] ?? 0);
            $ingressProto = (string) ($row['ingress_proto'] ?? '');
            if ($ingressPort === 0 && $report['ingress_proto'] !== '') {
                $ingressPort = $report['ingress_port'];
                $ingressProto = $report['ingress_proto'];
            }

            if ($row === false) {
                // counters start at zero when a session connects
                $up = $report['rx'];
                $down = $report['tx'];
                $create->execute([$nodeId, $report['sid'], $report['userid'], $report['ip'], $report['vip'],
                    $report['rx'], $report['tx'], $now, $now, $closedAt, $ingressProto, $ingressPort]);
            } else {
                // running totals: only the growth counts, so a resent push - or a
                // repeated "closed" report - adds nothing; a session marked
                // closed for silence and reported again is simply open again
                $up = max(0, $report['rx'] - (int) $row['rx']);
                $down = max(0, $report['tx'] - (int) $row['tx']);
                $update->execute([max($report['rx'], (int) $row['rx']), max($report['tx'], (int) $row['tx']),
                    $report['ip'], $report['vip'], $now, $closedAt, $ingressProto, $ingressPort, (int) $row['id']]);
            }

            if ($up + $down > 0) {
                $route = $observedRoutes[$ingressProto][$ingressPort] ?? null;
                $key = $owner . ':' . ($route['id'] ?? 0);
                if (!isset($usage[$key])) {
                    $usage[$key] = [$owner, $route, 0, 0];
                }
                $usage[$key][2] += $up;
                $usage[$key][3] += $down;
            }

            if (!$report['closed']) {
                $live[$report['sid']] = $owner;
            }
        }

        $total = vpnHasColumn('user', 'total_data_used');
        $touch = vpnHasColumn('user', 't');
        $sql = 'UPDATE user SET u = u + ?, d = d + ?'
            . ($total ? ', total_data_used = total_data_used + ?' : '')
            . ($touch ? ', t = ?' : '')
            . ' WHERE id = ?';
        $charge = $pdo->prepare($sql);

        foreach ($usage as [$userId, $route, $up, $down]) {
            $routeRate = $route['rate'] ?? $rate;
            $upCharged = (int) round($up * $routeRate);
            $downCharged = (int) round($down * $routeRate);

            $params = [$upCharged, $downCharged];
            if ($total) {
                $params[] = $upCharged + $downCharged;
            }
            if ($touch) {
                $params[] = $now;
            }
            $params[] = $userId;
            $charge->execute($params);

            // raw bytes, as the nodes log them; PaygJob bills from these
            vpnInsert('trafficlog', [
                'userid'     => $userId,
                'serverid'   => $serverId,
                'servername' => ovpnUsageName((string) $node['name'], $route['name'] ?? ''),
                'u'          => $up,
                'd'          => $down,
                'total'      => $up + $down,
                'rate'       => $routeRate,
                'traffic'    => vpnBytesText((float) ($up + $down)),
                'datetime'   => $now,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        error_log('ovpn.push: ' . $error->getMessage());
        // only the node sees this; it lands in its log, where the admin looks
        fail('push not stored: ' . substr($error->getMessage(), 0, 300));
    }

    // who is online, for the device limit and the dashboard's "connected" mark
    $seenIp = [];
    foreach ($reports as $report) {
        if (!$report['closed'] && $report['userid'] > 0 && $report['ip'] !== ''
            && !isset($seenIp[$report['userid'] . '|' . $report['ip']])) {
            $seenIp[$report['userid'] . '|' . $report['ip']] = true;
            try {
                vpnInsert('online_ip', [
                    'userid'   => $report['userid'],
                    'serverid' => $serverId,
                    'ip'       => $report['ip'],
                    'datetime' => $now,
                ], ['datetime', 'serverid']);
            } catch (Throwable $error) {
                // the mark is cosmetic; the usage above is already stored
            }
        }
    }

    // sessions whose account may not connect any more
    $kick = [];
    $verdicts = [];
    foreach ($live as $sid => $userId) {
        if (!array_key_exists($userId, $verdicts)) {
            $verdicts[$userId] = ovpnRefusal(vpnUser($userId), $node);
        }
        if ($verdicts[$userId] !== '') {
            $kick[] = ['sid' => $sid, 'reason' => $verdicts[$userId]];
        }
    }

    // agents from 1.3.0 say which instances they could reach
    $upNow = null;
    if (is_array($body['instances'] ?? null)) {
        $upNow = [];
        foreach ($body['instances'] as $name => $running) {
            $upNow[ovpnProtoName($name)] = empty($running) ? 0 : 1;
        }
    }

    $onlineCount = count($live);
    require_once __DIR__ . '/NodeTransition.php';
    try { $onlineCount = transitionOpenVpn($pdo,$nodeId,$now,$body,$onlineCount,$upNow ?? []); }
    catch (Throwable $e) { error_log('OpenVPN transition sample unavailable'); }
    $pdo->prepare('UPDATE ovpn_node SET heartbeat = ?, online = ?, up_json = ?, updated = ? WHERE id = ?')
        ->execute([$now, $onlineCount, $upNow === null || $upNow === [] ? null : json_encode($upNow), $now, $nodeId]);

    // agents from 1.4.0 say which domain OpenVPN's certificate is for
    if (array_key_exists('cert_name', $body)) {
        $pdo->prepare('UPDATE ovpn_node SET cert_name = ? WHERE id = ?')
            ->execute([vpnDomainName((string) $body['cert_name']), $nodeId]);
    }

    // a session the agent stopped reporting (agent or OpenVPN restarted) is over
    $pdo->prepare('UPDATE ovpn_session SET closed = ? WHERE nodeid = ? AND closed = 0 AND seen < ?')
        ->execute([$now, $nodeId, $now - OVPN_STALE]);
    $pdo->prepare('DELETE FROM ovpn_session WHERE nodeid = ? AND closed > 0 AND closed < ?')
        ->execute([$nodeId, $now - 86400]);

    done(['kick' => $kick, 'interval' => OVPN_PUSH_INTERVAL, 'enabled' => (int) $node['enabled'] === 1,
        'cert_name' => ovpnCertWanted($node)]);
}

// --------------------------------------------------------- customer actions

function ovpnRequireUser(): array
{
    return vpnRequireUser();
}

function ovpnClientOptions(int $remoteCount, bool $retryDns, string $certName = '', int $pollTimeout = 10): array
{
    $lines = $remoteCount > 1 ? ['server-poll-timeout ' . $pollTimeout] : [];
    $lines = array_merge($lines, [
        'resolv-retry ' . ($retryDns ? '5' : 'infinite'),
        'nobind',
        'persist-key',
        'persist-tun',
        'remote-cert-tls server',
    ]);
    if ($certName !== '') {
        $lines[] = 'verify-x509-name ' . $certName . ' name';
    }

    return array_merge($lines, [
        // Embedded credentials avoid prompts for a stale password or client cert.
        'auth-retry nointeract',
        'setenv CLIENT_CERT 0',
        // Let OpenVPN negotiate the data cipher for client compatibility.
        'verb 3',
    ]);
}

function ovpnProfileText(array $node, string $login, string $password, string $mode, ?int $routeId = null): string
{
    $protocols = $mode === 'both' ? ovpnOffered($node) : [$mode];
    $remotes = ovpnProfileRemotes($node, $protocols, $routeId);
    $protos = array_values(array_unique(array_column($remotes, 2)));
    if ($protos === []) {
        fail('there are no available ports for this route');
    }
    $single = count($protos) === 1;
    $relay = $routeId > 0 ? (vpnNodeRelayRoutes($node)[$routeId - 1] ?? []) : [];
    $label = (string) $node['name'] . ($relay === [] ? '' : ' · ' . ($relay['name'] ?? $relay['host']));

    $lines = [
        '# ' . preg_replace('~[\r\n]+~', ' ', $label),
        '# OVPN_ACCESS_SERVER_USERNAME=' . $login,
        'client',
        'dev tun',
        'proto ' . ($protos[0] === 'tcp' ? 'tcp-client' : 'udp'),
    ];

    // one remote per port, tried in order: a blocked port falls through to the next
    foreach ($remotes as [$host, $port, $proto]) {
        $lines[] = 'remote ' . $host . ' ' . $port . ($single ? '' : ($proto === 'tcp' ? ' tcp-client' : ' udp'));
    }
    // destinations that leave directly, not through the tunnel (see "bypass" above)
    $bypass = ovpnBypassLines();
    if ($bypass !== []) {
        $lines[] = '# ' . count($bypass) . ' destinations bypass the VPN';
        $lines = array_merge($lines, $bypass);
    }

    $smart = $routeId === null && vpnNodeRelayRoutes($node, $protocols) !== [];
    $lines = array_merge($lines, ovpnClientOptions(
        count($remotes), count(array_unique(array_column($remotes, 0))) > 1, ovpnCertReady($node), $smart ? 5 : 10));

    // only for a file that is UDP alone; some clients refuse it next to TCP
    if ($protos === ['udp']) {
        $lines[] = 'explicit-exit-notify 1';
    }

    $lines[] = '<ca>';
    $lines[] = trim((string) $node['ca']);
    $lines[] = '</ca>';
    $lines[] = '<tls-crypt>';
    $lines[] = trim((string) $node['tls_crypt']);
    $lines[] = '</tls-crypt>';
    $lines[] = '<auth-user-pass>';
    $lines[] = $login;
    $lines[] = $password;
    $lines[] = '</auth-user-pass>';

    return implode("\n", $lines) . "\n";
}

/** OpenVPN 2.x can use a separate TLS control-channel key per connection. */
function ovpnAllProfileText(array $nodes, string $login, string $password): string
{
    $byPriority = [];
    $certificates = [];
    $seen = [];
    foreach ($nodes as $node) {
        $certificates[trim((string) $node['ca'])] = true;
        $key = trim((string) $node['tls_crypt']);
        foreach (ovpnProfileRemotes($node, ovpnOffered($node)) as $priority => [$host, $port, $proto]) {
            $remote = $host . ' ' . $port . ($proto === 'tcp' ? ' tcp-client' : ' udp');
            $identity = $remote . '|' . hash('sha256', $key);
            if (!isset($seen[$identity])) {
                $byPriority[$priority][] = "<connection>\nremote $remote\n<tls-crypt>\n$key\n</tls-crypt>\n</connection>";
                $seen[$identity] = true;
            }
        }
    }

    ksort($byPriority);
    $connections = array_slice(array_merge(...array_values($byPriority)), 0, OVPN_MAX_REMOTES);
    $lines = [
        '# DigitSell - OpenVPN 2.x',
        '# OVPN_ACCESS_SERVER_USERNAME=' . $login,
        'client',
        'dev tun',
    ];
    $lines = array_merge($lines, ovpnClientOptions(count($connections), true, '', 5), ovpnBypassLines(), $connections);
    $lines[] = "<ca>\n" . implode("\n", array_keys($certificates)) . "\n</ca>";
    $lines[] = "<auth-user-pass>\n$login\n$password\n</auth-user-pass>";

    return implode("\n", $lines) . "\n";
}

function ovpnAllProfile(array $user): void
{
    $staff = (int) ($user['role'] ?? 0) > 0;
    if (!$staff && !ovpnEnabled()) {
        fail('OpenVPN is unavailable for your account', 404);
    }
    $nodes = array_values(array_filter(
        db()->query('SELECT * FROM ovpn_node WHERE enabled = 1 ORDER BY sort, id')->fetchAll(),
        static function (array $node) use ($user, $staff): bool {
            return ovpnNodeUsable($node) && ($staff || vpnNodeServes($node, $user));
        }
    ));
    if ($nodes === []) {
        fail('there are no available OpenVPN servers for your account', 404);
    }
    if (count($nodes) > OVPN_MAX_REMOTES) {
        fail('too many servers for a single OpenVPN profile');
    }

    $userId = (int) $user['id'];
    $login = vpnLogin($userId);
    $password = ovpnPassword($userId, (string) ($user['uuid'] ?? ''));
    if (count($nodes) === 1) {
        $offered = ovpnOffered($nodes[0]);
        $profile = ovpnProfileText($nodes[0], $login, $password, count($offered) > 1 ? 'both' : $offered[0]);
    } else {
        $profile = ovpnAllProfileText($nodes, $login, $password);
    }

    header('Content-Type: application/x-openvpn-profile');
    header('Content-Disposition: attachment; filename="digitsell-openvpn-all.ovpn"');
    header('Cache-Control: no-store, private');
    echo $profile;
    exit;
}

function ovpnProfile(): void
{
    $user = ovpnRequireUser();
    if (($_GET['all'] ?? '') === '1') {
        ovpnAllProfile($user);
    }
    $node = ovpnNode((int) ($_GET['node'] ?? 0));

    // staff may fetch any ready server's file, to test it before switching OpenVPN on
    $staff = (int) ($user['role'] ?? 0) > 0;

    if ($node === null || !ovpnNodeUsable($node)
        || (!$staff && (!ovpnEnabled() || !vpnNodeServes($node, $user)))) {
        fail('this server is not available for your account');
    }

    // udp / tcp alone, or both in one file when the node offers both (the default)
    $route = $_GET['route'] ?? null;
    if ($route !== null && (!is_string($route) || !preg_match('~^(0|[1-9][0-9]*)$~', $route))) {
        fail('unknown relay route', 404);
    }
    $routeId = $route === null ? null : (int) $route;
    $offered = array_values(array_unique(array_column(ovpnProfileRemotes($node, ovpnOffered($node), $routeId), 2)));
    if ($offered === []) {
        fail('there are no available ports for this route', 404);
    }
    $modes = count($offered) > 1 ? array_merge($offered, ['both']) : $offered;
    $mode = strtolower((string) ($_GET['proto'] ?? ''));
    if (!in_array($mode, $modes, true)) {
        $mode = count($offered) > 1 ? 'both' : $offered[0];
    }

    $slug = strtolower(trim(preg_replace('~[^A-Za-z0-9]+~', '-', (string) $node['name']), '-'));
    $file = 'digitsell-' . ($slug !== '' ? $slug : 'server-' . (int) $node['id'])
        . ($routeId > 0 ? '-relay-' . $routeId : ($routeId === 0 ? '-primary' : ''))
        . ($mode === 'both' ? '' : '-' . $mode) . '.ovpn';

    header('Content-Type: application/x-openvpn-profile');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store, private');
    echo ovpnProfileText(
        $node,
        vpnLogin((int) $user['id']),
        ovpnPassword((int) $user['id'], (string) ($user['uuid'] ?? '')),
        $mode,
        $routeId
    );
    exit;
}

// ------------------------------------------------------------ admin actions

function ovpnAdminToken(): string
{
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }

    return (string) $_SESSION['patch_csrf'];
}

/** Per protocol the node runs: its own port, the redirect, the ports left alone, and the ports customers get. */
function ovpnListenView(array $node): array
{
    $view = [];
    foreach (ovpnListen($node) as $proto => $item) {
        $view[$proto] = $item + ['ports' => ovpnNodePorts($node, $proto)];
    }

    return $view;
}

function ovpnNodeView(array $node): array
{
    $offered = ovpnOffered($node);

    return [
        'id'            => (int) $node['id'],
        'name'          => (string) $node['name'],
        'groups'        => vpnGroups($node['allowed_groups']),
        'rate'          => (float) $node['rate'],
        'enabled'       => (int) $node['enabled'] === 1,
        'sort'          => (int) $node['sort'],
        'host'          => (string) $node['host'],
        'backend_ip'    => (string) ($node['backend_ip'] ?? ''),
        'backend_host'  => vpnNodeBackendHost($node),
        'client_host'   => vpnNodeHost($node),
        'host_override' => (string) $node['host_override'],
        'relay_routes'  => vpnNodeRelayRoutes($node),
        'port'          => (int) $node['port'],
        'proto'         => (string) $node['proto'],
        'public_ports'  => implode(', ', ovpnPortList($node['public_ports'] ?? '')),
        'public_ports_tcp' => implode(', ', ovpnPortList($node['public_ports_tcp'] ?? '')),
        'offer'         => (string) ($node['offer'] ?? ''),
        'offered'       => $offered,
        'relay_downloads' => (object) vpnNodeRelayRoutes($node, $offered),
        'listen'        => (object) ovpnListenView($node),
        'ready'         => ovpnNodeUsable($node),
        'live'          => ovpnNodeLive($node),
        'down_protos'   => ovpnNodeDownProtos($node),
        'heartbeat'     => (int) $node['heartbeat'],
        'online'        => ovpnNodeLive($node) ? (int) $node['online'] : 0,
        'version'       => (string) $node['agent_version'],
        'serverid'      => ovpnServerId((int) $node['id']),
        'cert'          => ovpnCertView($node),
    ];
}

/** The domain certificate for the admin: wanted, whether the server has it, and where the domain points. */
function ovpnCertView(array $node): ?array
{
    $wanted = ovpnCertWanted($node);
    if ($wanted === '') {
        return null;
    }

    return [
        'name'      => $wanted,
        'ready'     => ovpnCertReady($node) !== '',
        'has'       => (string) ($node['cert_name'] ?? ''),
        // agents before 1.4.0 cannot issue it
        'can'       => version_compare((string) $node['agent_version'], '1.4.0', '>='),
    ] + vpnNodeDnsView($node, $wanted);
}

function ovpnAdminBootstrap(): void
{
    $adminId = requireAdmin();

    // the admin's own login, to try a server before customers see it
    $me = vpnUser($adminId);
    $test = $me === null ? null : [
        'login' => vpnLogin($adminId),
        'pass'  => ovpnPassword($adminId, (string) ($me['uuid'] ?? '')),
    ];

    $nodes = [];
    foreach (db()->query('SELECT * FROM ovpn_node ORDER BY sort, id') as $row) {
        $nodes[] = ovpnNodeView($row);
    }

    $groups = [];
    try {
        $groups = db()->query('SELECT id, name FROM `group` ORDER BY id ASC')->fetchAll();
    } catch (Throwable $error) {
        $groups = [];
    }

    $today = strtotime('today');
    $usage = db()->prepare(
        'SELECT serverid, COALESCE(SUM(u + d), 0) AS bytes FROM trafficlog
          WHERE serverid > ? AND datetime >= ? GROUP BY serverid');
    $usage->execute([OVPN_SERVER_BASE, $today]);
    $todayBytes = [];
    foreach ($usage as $row) {
        $todayBytes[(int) $row['serverid']] = (float) $row['bytes'];
    }
    // one snapshot drives both the card's "active connections" figure and the
    // Live connections list, so the two always agree
    $sessions = ovpnLiveSessions();
    $onlineCounts = [];
    foreach ($sessions as $row) {
        $onlineCounts[$row['node']] = ($onlineCounts[$row['node']] ?? 0) + 1;
    }

    foreach ($nodes as &$node) {
        $node['today_bytes'] = $todayBytes[$node['serverid']] ?? 0.0;
        $node['online'] = $node['live'] ? ($onlineCounts[$node['id']] ?? 0) : 0;
    }
    unset($node);

    done([
        'token'   => ovpnAdminToken(),
        'enabled' => ovpnEnabled(),
        'notify'  => ovpnSetting('ovpn_notify', '1') === '1',
        'nodes'   => $nodes,
        'groups'  => $groups,
        'test'    => $test,
        // the same rows the online counts above were taken from
        'sessions' => $sessions,
        // when OvpnJob last ran; 0 means the scheduler never started it
        'job_last' => (int) ovpnSetting('ovpn_job_last', '0'),
        'now'      => time(),
        'bypass'   => vpnBypassView(),
        'repo'    => repo(),
        'branch'  => branch(),
    ]);
}

function ovpnAdminSave(): void
{
    requireAdmin();
    requireToken();

    putSetting('ovpn_enabled', !empty($_POST['enabled']) && $_POST['enabled'] !== '0' ? '1' : '0');

    // online / offline messages to the admin on Telegram (app/Jobs/OvpnJob.php)
    if (isset($_POST['notify'])) {
        putSetting('ovpn_notify', $_POST['notify'] !== '0' ? '1' : '0');
    }

    done(['enabled' => ovpnEnabled(), 'notify' => ovpnSetting('ovpn_notify', '1') === '1']);
}

function ovpnAdminNotifyTest(): void
{
    vpnNotifyTest('OpenVPN');
}

function ovpnAdminBypassSave(): void
{
    vpnBypassSave();
}

function ovpnAdminIranRefresh(): void
{
    vpnIranRefresh();
}

function ovpnNewKey(): string
{
    return vpnNewKey();
}

function ovpnAdminNodeSave(): void
{
    requireAdmin();
    requireToken();

    $id = (int) ($_POST['id'] ?? 0);
    $name = trim(preg_replace('~[\x00-\x1F\x7F]+~u', ' ', (string) ($_POST['name'] ?? '')));
    $name = function_exists('mb_substr') ? mb_substr($name, 0, 100) : substr($name, 0, 100);

    if ($name === '') {
        fail('give the server a name');
    }

    $rate = (float) str_replace(',', '.', (string) ($_POST['rate'] ?? '1'));
    if ($rate < 0 || $rate > 100) {
        fail('the multiplier must be between 0 and 100');
    }

    $current = $id > 0 ? ovpnNode($id) : [];
    if ($current === null) {
        fail('no such server');
    }
    $backendIp = vpnNodeBackendIpInput($_POST, $current);
    $host = vpnNodeClientHostInput($_POST, $current);
    $routes = json_decode(vpnNodeRelayRoutesInput($_POST, $current), true) ?: [];
    if ($id > 0) {
        $routes = ovpnPreserveUsageAliases($current, $name, $routes);
    }
    $relayRoutes = json_encode($routes, JSON_THROW_ON_ERROR);

    // customer ports per protocol: public_ports is UDP, public_ports_tcp is TCP
    $ports = [];
    foreach (['udp' => 'public_ports', 'tcp' => 'public_ports_tcp'] as $proto => $field) {
        $text = trim((string) ($_POST[$field] ?? $current[$field] ?? ''));
        $ports[$proto] = vpnSelectedPorts($text);
    }

    $offer = (string) ($_POST['offer'] ?? '');
    if (!in_array($offer, ['', 'udp', 'tcp', 'both'], true)) {
        fail('unknown protocol choice');
    }
    ovpnValidateRouteRates(array_replace($current, ['offer' => $offer]), $routes, $ports);

    $groups = implode(',', vpnGroups($_POST['groups'] ?? []));
    $enabled = !empty($_POST['enabled']) && $_POST['enabled'] !== '0' ? 1 : 0;
    $sort = (int) ($_POST['sort'] ?? 0);
    $now = time();

    if ($id > 0) {
        // what the server said about itself decides which protocols and ports can work
        $listen = ovpnListen($current);
        if ($listen !== []) {
            $wanted = $offer === 'both' ? ['udp', 'tcp'] : (in_array($offer, ['udp', 'tcp'], true) ? [$offer] : []);
            foreach ($wanted as $proto) {
                if (!isset($listen[$proto])) {
                    fail('this server does not run ' . strtoupper($proto) . ' - run the install command again with --proto both');
                }
            }

            foreach ($ports as $proto => $list) {
                if ($list === []) {
                    continue;
                }
                if (!isset($listen[$proto])) {
                    fail('this server does not run ' . strtoupper($proto) . ' - run the install command again with --proto both');
                }
                if ($host !== '' && $host !== ($backendIp ?: (string) $current['host'])) {
                    continue; // a public relay can map its ports to the backend listener
                }
                $own = (int) $listen[$proto]['port'];
                if (!$listen[$proto]['all_ports'] && $list !== [$own]) {
                    fail('this server only listens on ' . strtoupper($proto) . ' port ' . $own
                        . ' - run the install command again (latest version) to open every port');
                }
                $busy = array_values(array_intersect($list, $listen[$proto]['excluded']));
                if ($busy !== []) {
                    fail(strtoupper($proto) . ' port ' . implode(', ', $busy) . ' is used by another program on the server');
                }
            }
        }

        $save = db()->prepare('UPDATE ovpn_node SET name = ?, allowed_groups = ?, rate = ?, enabled = ?, sort = ?, host_override = ?,
                              backend_ip = ?, relay_routes = ?, public_ports = ?, public_ports_tcp = ?, offer = ?, updated = ?
                              WHERE id = ? AND BINARY name = ? AND BINARY relay_routes <=> ?');
        $save->execute([$name, $groups, $rate, $enabled, $sort, $host, $backendIp, $relayRoutes, implode(',', $ports['udp']),
            implode(',', $ports['tcp']), $offer, $now, $id, $current['name'], $current['relay_routes']]);
        if ($save->rowCount() === 0) {
            $latest = ovpnNode($id);
            if ($latest === null || $latest['name'] !== $name || $latest['relay_routes'] !== $relayRoutes) {
                fail('the server configuration changed; reload the page and try again', 409);
            }
        }

        done(['node' => ovpnNodeView(ovpnNode($id))]);
    }

    $key = ovpnNewKey();
    db()->prepare('INSERT INTO ovpn_node (name, keyhash, allowed_groups, rate, enabled, sort, host_override, backend_ip, public_ports,
                                          public_ports_tcp, offer, created, updated, relay_routes)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$name, hash('sha256', $key), $groups, $rate, $enabled, $sort, $host, $backendIp, implode(',', $ports['udp']),
            implode(',', $ports['tcp']), $offer, $now, $now, $relayRoutes]);
    $id = (int) db()->lastInsertId();

    // the key is shown this once; only its hash is kept
    done(['node' => ovpnNodeView(ovpnNode($id)), 'key' => $key]);
}

function ovpnAdminNodeKey(): void
{
    requireAdmin();
    requireToken();

    $id = (int) ($_POST['id'] ?? 0);
    if (ovpnNode($id) === null) {
        fail('no such server');
    }

    $key = ovpnNewKey();
    db()->prepare('UPDATE ovpn_node SET keyhash = ?, updated = ? WHERE id = ?')
        ->execute([hash('sha256', $key), time(), $id]);

    done(['id' => $id, 'key' => $key]);
}

function ovpnAdminNodeDelete(): void
{
    requireAdmin();
    requireToken();

    $id = (int) ($_POST['id'] ?? 0);
    if (ovpnNode($id) === null) {
        fail('no such server');
    }

    // trafficlog / traffic_daily keep the rows under the node's name
    db()->prepare('DELETE FROM ovpn_session WHERE nodeid = ?')->execute([$id]);
    db()->prepare('DELETE FROM ovpn_node WHERE id = ?')->execute([$id]);
    db()->prepare('DELETE FROM payg_rate WHERE serverid = ?')->execute([ovpnServerId($id)]);

    done(['id' => $id]);
}

/**
 * The sessions a node is holding right now: open sessions seen within
 * OVPN_STALE. The card's "active connections" count and the Live connections
 * list are both built from this one query, so the two can never disagree.
 */
function ovpnLiveSessions(int $nodeId = 0): array
{
    $sql = 'SELECT s.nodeid, s.userid, s.ip, s.vip, s.rx, s.tx, s.started, s.seen,
                   COALESCE(u.email, \'\') AS email, COALESCE(u.username, \'\') AS username
              FROM ovpn_session s LEFT JOIN user u ON u.id = s.userid
             WHERE s.closed = 0 AND s.seen >= ?';
    $params = [time() - OVPN_STALE];
    if ($nodeId > 0) {
        $sql .= ' AND s.nodeid = ?';
        $params[] = $nodeId;
    }
    $sql .= ' ORDER BY s.nodeid, s.started DESC LIMIT 500';

    try {
        $statement = db()->prepare($sql);
        $statement->execute($params);
    } catch (Throwable $error) {
        return [];
    }

    $rows = [];
    foreach ($statement as $row) {
        $rows[] = [
            'node'     => (int) $row['nodeid'],
            'userid'   => (int) $row['userid'],
            'email'    => htmlspecialchars((string) $row['email'], ENT_QUOTES, 'UTF-8'),
            'username' => htmlspecialchars((string) $row['username'], ENT_QUOTES, 'UTF-8'),
            'ip'       => (string) $row['ip'],
            'vip'      => (string) $row['vip'],
            'bytes'    => (float) $row['rx'] + (float) $row['tx'],
            'started'  => (int) $row['started'],
        ];
    }

    return $rows;
}

/** How many live sessions each node holds, keyed by node id. */
function ovpnLiveSessionCounts(): array
{
    $counts = [];
    foreach (ovpnLiveSessions() as $row) {
        $counts[$row['node']] = ($counts[$row['node']] ?? 0) + 1;
    }

    return $counts;
}

function ovpnAdminSessions(): void
{
    requireAdmin();

    done(['sessions' => ovpnLiveSessions()]);
}

function ovpnGemini(): void
{
    $node = ovpnRequireNode();
    $body = vpnJsonBody();
    require_once __DIR__ . '/Gemini.php';
    geminiVpnHeartbeat('ovpn', (int) $node['id'], $body);
}

// ---------------------------------------------------------------- dispatch

$ovpnAction = (string) ($_GET['do'] ?? '');
if (strpos($ovpnAction, 'ovpn.') !== 0) {
    return;
}

$ovpnNeedsPost = ['ovpn.hello', 'ovpn.auth', 'ovpn.push', 'ovpn.gemini', 'ovpn.save', 'ovpn.nodesave',
    'ovpn.nodekey', 'ovpn.nodedel', 'ovpn.notifytest', 'ovpn.bypasssave', 'ovpn.iranrefresh'];

if (in_array($ovpnAction, $ovpnNeedsPost, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('this action needs POST', 405);
}

switch ($ovpnAction) {
    case 'ovpn.hello':
        ovpnHello();
    case 'ovpn.auth':
        ovpnAuth();
    case 'ovpn.push':
        ovpnPush();
    case 'ovpn.gemini':
        ovpnGemini();
    case 'ovpn.profile':
        ovpnProfile();
    case 'ovpn.admin':
        ovpnAdminBootstrap();
    case 'ovpn.sessions':
        ovpnAdminSessions();
    case 'ovpn.save':
        ovpnAdminSave();
    case 'ovpn.nodesave':
        ovpnAdminNodeSave();
    case 'ovpn.nodekey':
        ovpnAdminNodeKey();
    case 'ovpn.nodedel':
        ovpnAdminNodeDelete();
    case 'ovpn.notifytest':
        ovpnAdminNotifyTest();
    case 'ovpn.bypasssave':
        ovpnAdminBypassSave();
    case 'ovpn.iranrefresh':
        ovpnAdminIranRefresh();
}

fail('unknown OpenVPN action');
