<?php
declare(strict_types=1);

function geminiDomains(): array
{
    return [
        'gemini.google.com', 'antigravity.google', 'generativelanguage.googleapis.com',
        'aicode.googleapis.com', 'cloudcode-pa.googleapis.com', 'daily-cloudcode-pa.googleapis.com',
        'businessaicode.googleapis.com', 'aiplatform.googleapis.com', 'oauth2.googleapis.com',
    ];
}

function geminiPreference(?string $value): array
{
    $route = json_decode((string) $value, true);
    if (is_array($route)) {
        return ['enabled' => ($route['enabled'] ?? false) === true, 'target' => (int) ($route['target'] ?? 0),
            'key' => (string) ($route['key'] ?? '')];
    }
    return ['enabled' => $value === '1', 'target' => 0, 'key' => ''];
}

function geminiSetting(string $name): ?string
{
    $statement = db()->prepare('SELECT value FROM settings WHERE name = ? LIMIT 1');
    $statement->execute([$name]);
    $row = $statement->fetch();
    return $row === false ? null : (string) $row['value'];
}

function geminiVpnRows(string $kind): array
{
    $table = $kind === 'ovpn' ? 'ovpn_node' : ($kind === 'wg' ? 'wg_node' : '');
    if ($table === '') return [];
    try {
        $rows = db()->query("SELECT id, name, heartbeat FROM $table ORDER BY id")->fetchAll();
    } catch (Throwable $error) {
        return [];
    }
    $nodes = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $key = $kind . '-' . $id;
        $report = json_decode((string) geminiSetting('gemini_report_' . $kind . '_' . $id), true);
        if (!is_array($report) || time() - (int) ($report['at'] ?? 0) > 300) {
            $report = [];
        }
        $preference = geminiPreference(geminiSetting('gemini_ipv4_' . $kind . '_' . $id));
        // OpenVPN and WireGuard tunnels carry IPv4 only: these nodes use their
        // own IPv4 exit and never take part in the Xray relay handshake.
        $preference['target'] = 0;
        $preference['key'] = '';
        $nodes[$key] = [
            'kind' => $kind, 'id' => $id, 'name' => (string) $row['name'],
            'preference' => $preference,
            'live' => time() - (int) $row['heartbeat'] < 300,
            'report' => $report,
        ];
    }
    return $nodes;
}

function geminiNodes(): array
{
    $nodes = [];
    $rows = db()->query("SELECT s.id, s.name, n.report_json, n.seen_at, x.value AS preference
        FROM servers s LEFT JOIN torexit_node n ON n.server_id = s.id
        LEFT JOIN settings x ON x.name = CONCAT('gemini_ipv4_', s.id) ORDER BY s.id");
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $report = json_decode((string) $row['report_json'], true);
        $nodes['xray-' . $id] = [
            'kind' => 'xray', 'id' => $id, 'name' => $row['name'],
            'preference' => geminiPreference($row['preference']),
            'live' => time() - (int) $row['seen_at'] < 300,
            'report' => is_array($report['gemini'] ?? null) ? $report['gemini'] : [],
        ];
    }
    foreach (geminiVpnRows('ovpn') as $key => $node) {
        $nodes[$key] = $node;
    }
    foreach (geminiVpnRows('wg') as $key => $node) {
        $nodes[$key] = $node;
    }
    return $nodes;
}

function geminiEndpoint(array $node): ?array
{
    $endpoint = $node['report']['endpoint'] ?? null;
    if (!$node['live'] || !is_array($endpoint)) return null;
    $address = filter_var($endpoint['address'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    $port = filter_var($endpoint['port'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $serverName = (string) ($endpoint['serverName'] ?? '');
    $network = $endpoint['network'] ?? '';
    $path = (string) ($endpoint['path'] ?? '/');
    $host = (string) ($endpoint['host'] ?? '');
    $flow = $endpoint['flow'] ?? '';
    if (!$address || !$port || !preg_match('/^[a-z0-9][a-z0-9.-]{1,251}[a-z0-9]$/iD', $serverName)
        || !in_array($network, ['ws', 'raw'], true) || !in_array($flow, ['', 'xtls-rprx-vision'], true)
        || !preg_match('~^/[^\x00-\x20]{0,511}$~D', $path) || !preg_match('/^[a-z0-9.:-]{0,253}$/iD', $host)) {
        return null;
    }
    return compact('address', 'port', 'serverName', 'network', 'path', 'host', 'flow');
}

function geminiSyncRoutes(array $ids): array
{
    $enabled = new stdClass();
    $routes = new stdClass();
    if (!$ids) return [$enabled, $routes];
    $nodes = geminiNodes();
    foreach ($ids as $id) {
        $id = (int) $id;
        $node = $nodes['xray-' . $id] ?? null;
        $preference = $node['preference'] ?? geminiPreference(null);
        $target = $preference['enabled'] ? $preference['target'] : 0;
        // An older agent supports local IPv4 only.
        $enabled->{(string) $id} = $preference['enabled'] && !$target;
        $routes->{(string) $id} = ['enabled' => $preference['enabled'], 'target' => $target,
            'peer' => null, 'clients' => new stdClass()];
        if ($target && isset($nodes['xray-' . $target]) && $preference['key'] !== '') {
            $routes->{(string) $id}['peer'] = geminiReadyPeer($id, $preference['key'], $nodes['xray-' . $target]);
        }
    }
    foreach ($nodes as $node) {
        if (($node['kind'] ?? '') !== 'xray') continue;
        $source = (int) $node['id'];
        $pref = $node['preference'];
        if ($pref['enabled'] && $pref['target'] && $pref['key'] !== ''
            && isset($routes->{(string) $pref['target']})) {
            $routes->{(string) $pref['target']}['clients']->{(string) $source} = $pref['key'];
        }
    }
    return [$enabled, $routes];
}

function geminiReadyPeer(int $source, string $key, array $node): ?array
{
    $peer = geminiEndpoint($node);
    $accepted = $node['report']['accepted'][(string) $source] ?? '';
    return $peer && $key !== '' && $accepted === hash('sha256', $key) ? $peer + ['key' => $key] : null;
}

function geminiAdmin(): void
{
    requireAdmin();
    $servers = [];
    $nodes = geminiNodes();
    foreach ($nodes as $key => $row) {
        $kind = (string) $row['kind'];
        $id = (int) $row['id'];
        $enabled = $row['preference']['enabled'];
        $target = $kind === 'xray' ? $row['preference']['target'] : 0;
        $active = $row['report']['active'] ?? null;
        $capable = ($row['report']['relay'] ?? false) === true;
        if (!$row['live']) {
            $state = 'offline';
        } elseif (!is_bool($active) || ($target && !$capable)) {
            $state = 'upgrade';
        } elseif ($kind === 'xray') {
            $reportedTarget = (int) ($row['report']['target'] ?? 0);
            $targetNode = $target ? ($nodes['xray-' . $target] ?? null) : null;
            $ready = !$target || ($targetNode !== null && geminiReadyPeer($id, $row['preference']['key'], $targetNode));
            $state = $enabled ? ($active && $ready && $target === $reportedTarget ? 'active' : 'pending')
                : ($active ? 'pending' : 'off');
        } else {
            $state = $enabled ? ($active ? 'active' : 'pending') : ($active ? 'pending' : 'off');
        }
        $service = $kind === 'xray' ? 'Xray' : ($kind === 'ovpn' ? 'OpenVPN' : 'WireGuard');
        $label = $row['name'] . ' #' . $id . ($kind === 'xray' ? '' : ' · ' . $service);
        $servers[] = ['key' => $key, 'kind' => $kind, 'id' => $id, 'name' => $row['name'],
            'label' => $label, 'service' => $service, 'enabled' => $enabled, 'state' => $state,
            'target' => $target, 'capable' => $capable,
            'egress' => $kind === 'xray' && geminiEndpoint($row) !== null];
    }
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }
    done(['servers' => $servers, 'token' => $_SESSION['patch_csrf']]);
}

function geminiSave(): void
{
    requireAdmin();
    requireToken();
    $rawKey = (string) ($_POST['id'] ?? '');
    if (preg_match('~^(xray|ovpn|wg)-([1-9][0-9]{0,9})$~D', $rawKey, $match)) {
        $kind = $match[1];
        $id = (int) $match[2];
    } else {
        $id = filter_var($rawKey, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $kind = $id ? 'xray' : '';
    }
    $enabled = $_POST['enabled'] ?? '';
    if (!in_array($enabled, ['0', '1'], true)) {
        fail('invalid enabled value');
    }
    $nodes = geminiNodes();
    $key = $kind . '-' . $id;
    if (!$kind || !$id || !isset($nodes[$key])) {
        fail('unknown server');
    }
    $enabled = $enabled === '1';
    if ($kind !== 'xray') {
        $target = filter_var($_POST['target'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($target === false || $target !== 0) {
            fail('VPN servers use their own IPv4 exit; relay is only available for Xray servers');
        }
        putSetting('gemini_ipv4_' . $kind . '_' . $id, $enabled ? '1' : '0');
        done(['id' => $key, 'enabled' => $enabled, 'target' => 0]);
    }
    $previous = $nodes[$key]['preference'];
    $target = filter_var($_POST['target'] ?? $previous['target'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($target === false || $target === $id || ($target && !isset($nodes['xray-' . $target]))) {
        fail('invalid Gemini exit');
    }
    if ($target && $enabled && (($nodes[$key]['report']['relay'] ?? false) !== true
        || ((!$previous['enabled'] || $previous['target'] !== $target)
            && !geminiEndpoint($nodes['xray-' . $target])))) {
        fail('Gemini relay requires compatible agents and an available exit');
    }
    $relayKey = '';
    if ($target && $enabled) {
        $relayKey = $target === $previous['target'] ? $previous['key'] : '';
        if ($relayKey === '') {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $relayKey = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
        }
    }
    putSetting('gemini_ipv4_' . $id,
        $target ? json_encode(['enabled' => $enabled, 'target' => $target, 'key' => $relayKey]) : ($enabled ? '1' : '0'));
    done(['id' => $key, 'enabled' => $enabled, 'target' => $target]);
}

/** OpenVPN/WireGuard node heartbeat: stores what the agent has applied and
 * answers whether Gemini IPv4 filtering should be on. */
function geminiVpnHeartbeat(string $kind, int $nodeId, array $body): void
{
    if (!in_array($kind, ['ovpn', 'wg'], true)) {
        fail('invalid VPN server kind');
    }
    $active = ($body['active'] ?? false) === true;
    $relay = ($body['relay'] ?? false) === true;
    $name = 'gemini_report_' . $kind . '_' . $nodeId;
    $current = json_decode((string) geminiSetting($name), true);
    if (!is_array($current) || ($current['active'] ?? null) !== $active
        || ($current['relay'] ?? null) !== $relay || time() - (int) ($current['at'] ?? 0) > 120) {
        putSetting($name, json_encode([
            'active' => $active,
            'relay' => $relay,
            'target' => 0,
            'at' => time(),
        ]));
    }
    $preference = geminiPreference(geminiSetting('gemini_ipv4_' . $kind . '_' . $nodeId));
    done(['gemini' => [
        'enabled' => $preference['enabled'] && $preference['target'] === 0 && $preference['key'] === '',
        'domains' => geminiDomains(),
    ]]);
}
