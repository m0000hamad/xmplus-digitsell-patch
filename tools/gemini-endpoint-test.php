<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->sqliteCreateFunction('CONCAT', static function ($a, $b) { return $a . $b; }, 2);
$pdo->exec('CREATE TABLE servers (id INTEGER PRIMARY KEY, name TEXT); INSERT INTO servers VALUES (58, "S2"), (59, "S3");
    CREATE TABLE torexit_node (server_id INTEGER PRIMARY KEY, report_json TEXT, seen_at INTEGER);
    CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT)');

class GeminiTestResult extends RuntimeException
{
    public $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }
}

function db(): PDO { return $GLOBALS['pdo']; }
function done(array $data): void { throw new GeminiTestResult(['ok' => true] + $data); }
function fail(string $error): void { throw new GeminiTestResult(['ok' => false, 'error' => $error]); }
function requireAdmin(): void { if (!$GLOBALS['admin']) fail('not admin'); }
function requireToken(): void { if (($_POST['token'] ?? '') !== ($_SESSION['patch_csrf'] ?? null)) fail('invalid CSRF'); }
function putSetting(string $name, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO settings VALUES (?, ?)')->execute([$name, $value]);
}
function callGemini($action, array $post = []): array
{
    $_POST = $post;
    try { $action(); } catch (GeminiTestResult $result) { return $result->data; }
    throw new RuntimeException('No result');
}
function expect(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo 'PASS ' . $message . PHP_EOL;
}
function reportGemini(int $id, array $report, int $age = 0): void
{
    $report['relay_tokens'] = $report['relay_tokens'] ?? true;
    db()->prepare('INSERT OR REPLACE INTO torexit_node VALUES (?, ?, ?)')
        ->execute([$id, json_encode(['gemini' => $report]), time() - $age]);
}

require dirname(__DIR__) . '/patch/app/Patch/Gemini.php';
$admin = true;
$_SESSION = [];
$endpoint = ['address' => '8.8.8.8', 'port' => 443, 'serverName' => 'example.test', 'network' => 'ws', 'path' => '/test'];
reportGemini(58, ['active' => false, 'relay' => true, 'endpoint' => $endpoint]);
reportGemini(59, ['active' => true, 'relay' => true]);
putSetting('gemini_ipv4_59', '1');
$get = callGemini('geminiAdmin');
$save = ['id' => '59', 'target' => '58', 'enabled' => '1', 'token' => $get['token']];
expect($get['servers'][1]['state'] === 'active' && $get['servers'][1]['target'] === 0, 'legacy direct setting');
expect(!callGemini('geminiSave', ['target' => '59'] + $save)['ok'], 'cannot relay to the source');
expect(!callGemini('geminiSave', ['token' => 'bad'] + $save)['ok'], 'write requires the CSRF token');
expect(callGemini('geminiSave', $save)['target'] === 58, 'save a relay for S3 through S2');
[$legacy, $routes] = geminiSyncRoutes([59]);
expect($legacy->{'59'} === false && $routes->{'59'}['peer'] === null, 'source waits for acknowledgement, older agent cannot use direct');
[$unused, $routes] = geminiSyncRoutes([58]);
$key = $routes->{'58'}['clients']->{'59'};
expect(strlen($key) === 36 && $routes->{'58'}['peer'] === null, 'egress receives only the dedicated client');
reportGemini(58, ['active' => false, 'relay' => true, 'endpoint' => $endpoint, 'accepted' => ['59' => hash('sha256', $key)]]);
[$unused, $routes] = geminiSyncRoutes([59]);
expect($routes->{'59'}['peer']['key'] === $key && !(array) $routes->{'59'}['clients'], 'source receives the peer only after egress acknowledges it');
reportGemini(59, ['active' => true, 'relay' => true, 'target' => 58]);
$get = callGemini('geminiAdmin');
expect($get['servers'][1]['state'] === 'active' && strpos(json_encode($get), $key) === false, 'admin sees the active exit without credentials');
reportGemini(58, ['relay' => true, 'endpoint' => $endpoint, 'accepted' => ['59' => hash('sha256', $key)]], 301);
expect(callGemini('geminiAdmin')['servers'][1]['state'] === 'pending', 'stale egress is not reported active');
expect(callGemini('geminiSave', ['enabled' => '0'] + $save)['ok'], 'disable the relay');
[$unused, $routes] = geminiSyncRoutes([58]);
expect(!(array) $routes->{'58'}['clients'], 'disabling revokes the relay client');

// OpenVPN and WireGuard servers are listed next to the Xray ones; they use
// their own IPv4 exit or relay through an Xray server with the o<id>/w<id> token.
$now = time();
$pdo->exec("CREATE TABLE ovpn_node (id INTEGER PRIMARY KEY, name TEXT, heartbeat INTEGER);
    INSERT INTO ovpn_node VALUES (5, 'Germany', $now), (9, 'Usa', $now);
    CREATE TABLE wg_node (id INTEGER PRIMARY KEY, name TEXT, heartbeat INTEGER);
    INSERT INTO wg_node VALUES (7, 'Germany', $now)");
$get = callGemini('geminiAdmin');
$byKey = [];
foreach ($get['servers'] as $index => $row) $byKey[$row['key']] = $index + 1;
expect(isset($byKey['ovpn-5'], $byKey['ovpn-9'], $byKey['wg-7']), 'VPN servers are listed in the Gemini card');
expect($get['servers'][$byKey['ovpn-5'] - 1]['state'] === 'upgrade'
    && $get['servers'][$byKey['ovpn-5'] - 1]['kind'] === 'ovpn'
    && $get['servers'][$byKey['wg-7'] - 1]['kind'] === 'wg', 'VPN rows identify their service and wait for the new agent');
$heartbeat = callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => false, 'relay' => false, 'target' => 0]); });
expect($heartbeat['ok'] && $heartbeat['gemini']['enabled'] === false
    && in_array('gemini.google.com', $heartbeat['gemini']['domains'], true), 'VPN heartbeat reports state and reads the switch');
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['ovpn-5'] - 1]['state'] === 'off', 'VPN row turns off after the agent reports');
$heartbeat = callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => false, 'relay' => true, 'target' => 0]); });
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['ovpn-5'] - 1]['capable'] === true, 'updated OpenVPN agent can choose an exit server');
$vpnSave = ['id' => 'ovpn-5', 'target' => '0', 'enabled' => '1', 'token' => $get['token']];
expect(!callGemini('geminiSave', ['target' => '7'] + $vpnSave)['ok'], 'VPN servers only use Xray servers as exits');
expect(callGemini('geminiSave', $vpnSave)['ok'], 'enable Gemini IPv4 on an OpenVPN server');
$heartbeat = callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => false, 'relay' => true, 'target' => 0]); });
expect($heartbeat['gemini']['enabled'] === true && $heartbeat['gemini']['direct'] === true
    && $heartbeat['gemini']['peer'] === null, 'OpenVPN agent receives the direct switch');
expect(callGemini('geminiAdmin')['servers'][$byKey['ovpn-5'] - 1]['state'] === 'pending', 'OpenVPN row is pending until applied');
callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => true, 'relay' => true, 'target' => 0]); });
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['ovpn-5'] - 1]['state'] === 'active', 'OpenVPN row reports active');

// Relay OpenVPN Germany through the USA Xray server.
reportGemini(58, ['active' => false, 'relay' => true, 'endpoint' => $endpoint]);
$relaySave = ['id' => 'ovpn-5', 'target' => '58', 'enabled' => '1', 'token' => $get['token']];
expect(callGemini('geminiSave', $relaySave)['target'] === 58, 'save a relay for an OpenVPN server through an Xray exit');
$key = geminiPreference(geminiSetting('gemini_ipv4_ovpn_5'))['key'];
expect(strlen($key) === 36, 'VPN relay gets its own dedicated credential');
[$unused, $routes] = geminiSyncRoutes([58]);
expect($routes->{'58'}['clients']->{'o5'} === $key, 'Xray exit receives the OpenVPN relay client as o5');
$heartbeat = callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => false, 'relay' => true, 'target' => 0]); });
expect($heartbeat['gemini']['target'] === 58 && $heartbeat['gemini']['peer'] === null, 'VPN relay waits for the exit acknowledgement');
reportGemini(58, ['active' => false, 'relay' => true, 'endpoint' => $endpoint, 'accepted' => ['o5' => hash('sha256', $key)]]);
$heartbeat = callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => false, 'relay' => true, 'target' => 0]); });
expect($heartbeat['gemini']['peer']['key'] === $key && $heartbeat['gemini']['peer']['address'] === '8.8.8.8',
    'OpenVPN agent receives the Xray exit peer only after acknowledgement');
expect(callGemini('geminiAdmin')['servers'][$byKey['ovpn-5'] - 1]['state'] === 'pending', 'VPN relay row is pending until the agent applies it');
callGemini(function () { geminiVpnHeartbeat('ovpn', 5, ['active' => true, 'relay' => true, 'target' => 58]); });
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['ovpn-5'] - 1]['state'] === 'active', 'VPN relay row reports active');

expect(callGemini('geminiSave', ['id' => 'wg-7', 'target' => '0', 'enabled' => '1', 'token' => $get['token']])['ok'],
    'enable Gemini IPv4 on a WireGuard server');
expect(callGemini(function () { geminiVpnHeartbeat('wg', 7, ['active' => false, 'relay' => true, 'target' => 0]); })['gemini']['enabled'] === true,
    'WireGuard agent receives the enabled switch');
callGemini(function () { geminiVpnHeartbeat('wg', 7, ['active' => true, 'relay' => true, 'target' => 0]); });
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['wg-7'] - 1]['state'] === 'active', 'WireGuard row reports active');

expect(callGemini('geminiSave', ['id' => 'ovpn-5', 'target' => '58', 'enabled' => '0', 'token' => $get['token']])['ok'],
    'disable the OpenVPN relay');
[$unused, $routes] = geminiSyncRoutes([58]);
expect(!isset($routes->{'58'}['clients']->{'o5'}), 'disabling the OpenVPN relay revokes its Xray client');
reportGemini(58, ['active' => false, 'relay' => true, 'endpoint' => $endpoint]);
db()->prepare('UPDATE ovpn_node SET heartbeat = ? WHERE id = 5')->execute([$now - 400]);
$get = callGemini('geminiAdmin');
expect($get['servers'][$byKey['ovpn-5'] - 1]['state'] === 'offline', 'stale VPN node is reported offline');
