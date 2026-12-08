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
function callGemini(string $action, array $post = []): array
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
