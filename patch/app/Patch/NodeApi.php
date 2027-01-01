<?php
/**
 * What a node server's installer may ask the panel before it is set up.
 *
 * Included by public/xmplus-patch.php, in its global scope, before the blanket
 * requireAdmin(): the caller is node/xray/install.sh on a server, not a
 * browser. Borrows db(), fail() and done(). Every path ends in done() or fail().
 *
 *   node, header X-Panel-Key = the panel's API key:
 *     node.list   every server of the panel: id, name, type, whether it is
 *                 switched on, and the addresses (domain / IP) it is entered
 *                 with, so the installer can show the list and tell which
 *                 servers point at the machine it runs on (POST)
 *
 * The servers table belongs to the encoded panel and its column names are not
 * documented, so addresses are taken from columns whose name says address
 * (ip / host / domain / address / server), and only values that look like a
 * host name or an IP address leave: a key or a password never matches.
 */

declare(strict_types=1);

require_once __DIR__ . '/NodeKey.php';

function nodeApiLooksLikeHost(string $value): bool
{
    $value = trim($value);
    if ($value === '' || strlen($value) > 253) {
        return false;
    }
    if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
        return true;
    }

    return (bool) preg_match('~^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$~i', $value);
}

function nodeApiAddresses(array $row): array
{
    $found = [];
    foreach ($row as $column => $value) {
        $column = strtolower((string) $column);
        if (!preg_match('~(ip|host|domain|address|addr|server)~', $column)
            || preg_match('~(key|pass|secret|token|cert|private|path|group|id$|limit|port)~', $column)
            || !is_scalar($value)) {
            continue;
        }
        // a cell may hold several, comma or space separated
        foreach (preg_split('~[\s,;]+~', (string) $value) ?: [] as $part) {
            $part = strtolower(trim($part));
            if (nodeApiLooksLikeHost($part)) {
                $found[$part] = true;
            }
        }
    }

    return array_keys($found);
}

function nodeApiList(): void
{
    patchRequireNodeKey();

    $servers = [];
    foreach (db()->query('SELECT * FROM servers ORDER BY id ASC') as $row) {
        $enabled = null;
        foreach (['enable', 'enabled', 'status'] as $column) {
            if (array_key_exists($column, $row) && is_numeric($row[$column])) {
                $enabled = (int) $row[$column] === 1;
                break;
            }
        }
        $servers[] = [
            'id'        => (int) $row['id'],
            'name'      => (string) ($row['name'] ?? ''),
            'type'      => strtolower((string) ($row['type'] ?? '')),
            'enabled'   => $enabled,
            'addresses' => nodeApiAddresses($row),
        ];
    }

    done(['servers' => $servers]);
}

// --------------------------------------------------------------- dispatch

$nodeApiAction = (string) ($_GET['do'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('this action needs POST', 405);
}

switch ($nodeApiAction) {
    case 'node.profileconfig':
    case 'node.profiletraffic':
        patchRequireNodeKey();
        require_once __DIR__ . '/ProfileBilling.php';
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body)) fail('Invalid profile request');
        if ($nodeApiAction === 'node.profiletraffic') {
            try { done(ProfileBilling::charge(db(), $body)); }
            catch (InvalidArgumentException $error) { fail($error->getMessage()); }
            catch (Throwable $error) { fail('Traffic batch not accepted; retry required'); }
        }
        $node = filter_var($body['node_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $q = db()->prepare('SELECT id FROM servers WHERE id=?'); $q->execute([$node]);
        if (!$node || !$q->fetchColumn()) fail('Unknown node');
        if (($body['capability'] ?? '') !== 'profile-billing-v1') fail('Unsupported profile agent');
        $reserved = array_values(array_unique(array_filter(array_map('intval', (array) ($body['reserved_ports'] ?? [])), static function ($port) { return $port > 0 && $port <= 65535; })));
        putSetting('profile_agent_' . $node, json_encode(['at' => time(), 'capability' => 'profile-billing-v1', 'reserved_ports' => $reserved,
            'port_speed' => !empty($body['port_speed']), 'speed_error' => !empty($body['speed_error'])]));
        done(['billing' => ProfileBilling::read((string) setting('server_profile_billing_' . $node, '{}'))]);
    case 'node.online':
        patchRequireNodeKey();
        require_once __DIR__ . '/NodeTransition.php';
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($body) || !isset($body['node_id'], $body['data'])
            || !is_scalar($body['node_id']) || !ctype_digit((string) $body['node_id'])
            || !is_array($body['data'])) {
            fail('invalid online snapshot');
        }
        require_once __DIR__ . '/NodeOnline.php';
        if ((isset($body['profiles']) && !is_array($body['profiles']))
            || (isset($body['profiles_active']) && !is_bool($body['profiles_active']))) fail('invalid profile snapshot');
        try {
            $count = nodeOnlineSnapshot(db(), (int) $body['node_id'], $body['data'], time(), $body['profiles'] ?? null, $body['profiles_active'] ?? false);
        } catch (InvalidArgumentException $error) {
            fail($error->getMessage());
        }
        done(['online_ips' => $count]);
    case 'node.list':
        nodeApiList();
}

fail('unknown node action');
