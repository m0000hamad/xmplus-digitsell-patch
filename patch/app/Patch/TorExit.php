<?php
/**
 * Exit location per Xray server: which country a server's customers appear
 * to come from.
 *
 * Included by public/xmplus-patch.php, in its global scope, before the blanket
 * requireAdmin(): torexit.sync is called by the Xray nodes, not by a browser.
 * Borrows db(), fail(), done(), setting(), requireAdmin() and requireToken().
 * Every path ends in done() or fail().
 *
 * Nothing here reaches out to a server. The Xray agent on each node
 * (node/xray/xray-agent.py, 1.2.0 and later) asks every minute: it reports
 * its state and gets back the country the admin picked for each of its nodes.
 * The agent installs tor-geo (github.com/m0000hamad/tor-multi-location) when
 * it is first needed, starts a Tor client for that country, and switches the
 * node's traffic to it once that client works. So the panel needs no SSH
 * access and holds no server password.
 *
 *   node, header X-Panel-Key = the panel's API key (the ApiKey in agent.json):
 *     torexit.sync    report in, wanted exits out (POST, JSON)
 *   admin, panel session (+ patch_csrf token for writes):
 *     torexit.admin   every server with its report and choice (GET)
 *     torexit.save    pick an exit for one server (POST)
 *     torexit.rotate  ask for a new exit IP on a server that leaves through Tor (POST)
 */

declare(strict_types=1);

/* a node not heard from for this long is shown as not reporting */
const TOREXIT_STALE = 300;
/* one node's report is a few KB; anything far bigger is not from our agent */
const TOREXIT_REPORT_MAX = 65536;

function torexitToken(): string
{
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }

    return (string) $_SESSION['patch_csrf'];
}

require_once __DIR__ . '/NodeKey.php';
require_once __DIR__ . '/Warp.php';
require_once __DIR__ . '/Adguard.php';
require_once __DIR__ . '/Gemini.php';

function torexitServerIds(): array
{
    $ids = [];
    foreach (db()->query('SELECT id FROM servers') as $row) {
        $ids[(int) $row['id']] = true;
    }

    return $ids;
}

function torexitCountry($value): string
{
    $value = strtolower(trim((string) $value));

    return preg_match('~^[a-z]{2}$~', $value) ? $value : '';
}

// ------------------------------------------------------------------- node

function torexitSync(): void
{
    patchRequireNodeKey();

    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body) || !is_array($body['nodes'] ?? null)) {
        fail('the body must be {"nodes": {"<server id>": {...}}}');
    }

    $known = torexitServerIds();
    $now = time();
    $save = db()->prepare(
        'INSERT INTO torexit_node (server_id, report_json, seen_at) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE report_json = VALUES(report_json), seen_at = VALUES(seen_at)');

    require_once __DIR__ . '/NativeIPv6.php';
    $ipv6 = new stdClass();
    $ids = [];
    foreach ($body['nodes'] as $id => $report) {
        $id = (int) $id;
        if ($id <= 0 || !isset($known[$id]) || !is_array($report)) {
            continue;
        }
        $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > TOREXIT_REPORT_MAX) {
            continue;
        }
        $ids[] = $id;
        // A second host must not alternate the Gemini relay advertised to other
        // servers. Continue sending the desired configuration to both agents.
        require_once __DIR__ . '/NodeTransition.php';
        try { $transition = transitionPair(db(),'xray',$id); }
        catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; $transition=null; }
        if ($transition && transitionSide($transition)==='new') {
            $watch=json_decode($transition['state'],true);
            if (empty($watch['approved']) || $now-($watch['old']['at']??0)<90) continue;
        }
        $save->execute([$id, $json, $now]);
        if (!$transition && isset($report['ipv6'])) {
            $ipv6->{(string)$id} = native6Sync('xray-'.$id, $report['ipv6']);
        }
        if (is_array($report['adguard'] ?? null)) {
            $ag = $report['adguard'];
            putSetting('adguard_report_' . $id, json_encode([
                'state' => substr((string) ($ag['state'] ?? ''), 0, 32),
                'error' => substr((string) ($ag['error'] ?? ''), 0, 300),
                'enabled' => !empty($ag['enabled']), 'seen_at' => $now,
            ]));
        }
        if (is_array($report['warp'] ?? null)) {
            $warp = $report['warp'];
            putSetting('warp_report_' . $id, json_encode([
                'state' => substr((string) ($warp['state'] ?? ''), 0, 32),
                'error' => substr((string) ($warp['error'] ?? ''), 0, 300),
                'ip' => filter_var($warp['ip'] ?? '', FILTER_VALIDATE_IP) ?: '',
                'enabled' => !empty($warp['enabled']), 'seen_at' => $now,
            ]));
        }
    }

    // only servers an admin has decided for; the agent keeps its own
    // agent.json setting for every server left out of the answer
    $wanted = new stdClass();
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = db()->prepare("SELECT server_id, want, rotate_at FROM torexit_node WHERE managed = 1 AND server_id IN ($marks)");
        $rows->execute($ids);
        foreach ($rows as $row) {
            $wanted->{(string) $row['server_id']} = [
                'want'      => torexitCountry($row['want']),
                'rotate_at' => (int) $row['rotate_at'],
            ];
        }
    }

    $warpWanted = new stdClass();
    foreach ($ids as $id) $warpWanted->{(string) $id} = warpEnabled($id);
    $adguardWanted = new stdClass();
    foreach ($ids as $id) $adguardWanted->{(string) $id} = adguardEnabled($id);
    [$geminiWanted, $geminiRoutes] = geminiSyncRoutes($ids);
    done(['ipv6' => $ipv6, 'nodes' => $wanted, 'warp' => $warpWanted, 'adguard' => $adguardWanted,
        'gemini' => $geminiWanted, 'geminiRoutes' => $geminiRoutes, 'now' => $now]);
}

// ------------------------------------------------------------------ admin

function torexitAdmin(): void
{
    requireAdmin();

    $rows = [];
    foreach (db()->query('SELECT * FROM torexit_node') as $row) {
        $rows[(int) $row['server_id']] = $row;
    }

    $now = time();
    $servers = [];
    foreach (db()->query('SELECT * FROM servers ORDER BY id ASC') as $server) {
        $id = (int) $server['id'];
        $row = $rows[$id] ?? null;
        $report = null;
        if ($row !== null && (string) $row['report_json'] !== '') {
            $decoded = json_decode((string) $row['report_json'], true);
            $report = is_array($decoded) ? $decoded : null;
        }
        $seen = $row === null ? 0 : (int) $row['seen_at'];

        $servers[] = [
            'id'       => $id,
            'name'     => (string) ($server['name'] ?? ('#' . $id)),
            'type'     => strtolower((string) ($server['type'] ?? '')),
            'managed'  => $row !== null && (int) $row['managed'] === 1,
            'want'     => $row === null ? '' : torexitCountry($row['want']),
            'want_at'  => $row === null ? 0 : (int) $row['want_at'],
            'rotate_at' => $row === null ? 0 : (int) $row['rotate_at'],
            'seen_at'  => $seen,
            'live'     => $seen > 0 && $now - $seen <= TOREXIT_STALE,
            'report'   => $report,
        ];
    }

    done(['token' => torexitToken(), 'servers' => $servers, 'now' => $now]);
}

function torexitSave(): void
{
    requireAdmin();
    requireToken();

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0 || !isset(torexitServerIds()[$id])) {
        fail('unknown server');
    }

    // 'agent' = hand the choice back to agent.json, 'direct' = no exit proxy
    $choice = strtolower(trim((string) ($_POST['want'] ?? '')));
    if ($choice === 'agent') {
        $managed = 0;
        $want = '';
    } elseif ($choice === 'direct') {
        $managed = 1;
        $want = '';
    } else {
        $want = torexitCountry($choice);
        if ($want === '') {
            fail('pick a country, "direct" or "agent"');
        }
        $managed = 1;
    }

    db()->prepare(
        'INSERT INTO torexit_node (server_id, managed, want, want_at) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE managed = VALUES(managed), want = VALUES(want), want_at = VALUES(want_at)')
        ->execute([$id, $managed, $want, time()]);

    done(['id' => $id, 'managed' => $managed === 1, 'want' => $want]);
}

function torexitRotate(): void
{
    requireAdmin();
    requireToken();

    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0 || !isset(torexitServerIds()[$id])) {
        fail('unknown server');
    }

    $row = db()->prepare('SELECT managed, want, rotate_at FROM torexit_node WHERE server_id = ?');
    $row->execute([$id]);
    $row = $row->fetch();
    if (!$row || (int) $row['managed'] !== 1 || torexitCountry($row['want']) === '') {
        fail('pick a country for this server first');
    }

    $now = time();
    if ($now - (int) $row['rotate_at'] < 60) {
        fail('a new IP was asked for a moment ago');
    }

    db()->prepare('UPDATE torexit_node SET rotate_at = ? WHERE server_id = ?')->execute([$now, $id]);

    done(['id' => $id, 'rotate_at' => $now]);
}

// --------------------------------------------------------------- dispatch

$torexitAction = (string) ($_GET['do'] ?? '');

if (in_array($torexitAction, ['torexit.sync', 'torexit.save', 'torexit.rotate'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('this action needs POST', 405);
}

switch ($torexitAction) {
    case 'torexit.sync':
        torexitSync();
    case 'torexit.admin':
        torexitAdmin();
    case 'torexit.save':
        torexitSave();
    case 'torexit.rotate':
        torexitRotate();
}

fail('unknown exit location action');
