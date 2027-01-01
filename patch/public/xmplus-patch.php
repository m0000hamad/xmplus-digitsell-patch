<?php
/**
 * In-panel updater for the Digitsell XMPlus patch.
 *
 * The panel's controllers and routes are ionCube encoded, so no route can be
 * added to the application itself. nginx passes any .php under public/ to
 * php-fpm, so this file is the endpoint: it answers directly, outside Slim.
 *
 * Every request must come from a logged-in admin and carry the CSRF token that
 * the settings page put in the session. Files are only ever written to paths
 * that the release manifest names, each one checked against its SHA-256 and
 * confined to the four directories the patch owns.
 */

declare(strict_types=1);

// the answer is JSON; a stray warning printed ahead of it would make the page
// unable to parse the response, so warnings go to the log only
ini_set('display_errors', '0');
error_reporting(E_ALL);

const PATCH_ENDPOINT_VERSION = '1.6.0';

/** Where releases come from. Overridable by the `patch_repo` setting. */
const DEFAULT_REPO = 'm0000hamad/xmplus-digitsell-patch';
const DEFAULT_BRANCH = 'main';

/** Only these prefixes may be written. Anything else in a manifest is refused. */
const ALLOWED_PREFIXES = ['app/', 'bin/', 'localization/', 'view/', 'public/xmplus-patch.php', 'public/assets/'];

const ROOT = __DIR__ . '/..';
require_once ROOT . '/app/Patch/Tehran.php';
\App\Patch\Tehran::apply();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// ---------------------------------------------------------------- plumbing

/**
 * nginx here is configured with `error_page 404 /404.html; error_page 502 ...`,
 * and those pages do not exist, so it hands such responses to index.php and the
 * caller gets the panel's HTML 404 instead of this JSON. Failures therefore
 * answer 200 and carry the outcome in the body; only 403 and 405, which nginx
 * passes through untouched, are used as real status codes.
 */
function fail(string $message, int $status = 200): void
{
    http_response_code(in_array($status, [403, 405], true) ? $status : 200);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function done(array $payload): void
{
    echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = ROOT . '/config/config.php';
    if (!is_file($config)) {
        fail('config/config.php not found');
    }

    require $config;
    \App\Patch\Tehran::apply();
    if (!isset($DB) || !is_array($DB)) {
        fail('database configuration not readable');
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',
        $DB['db_host'] ?? 'localhost', $DB['db_database'] ?? '');

    if (!empty($DB['db_socket'])) {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4',
            $DB['db_socket'], $DB['db_database'] ?? '');
    }

    try {
        $pdo = new PDO($dsn, $DB['db_username'] ?? '', $DB['db_password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        \App\Patch\Tehran::database($pdo);
    } catch (Throwable $error) {
        fail('cannot reach the database');
    }

    return $pdo;
}

function setting(string $name, ?string $fallback = null): ?string
{
    $statement = db()->prepare('SELECT value FROM settings WHERE name = ? LIMIT 1');
    $statement->execute([$name]);
    $row = $statement->fetch();

    return $row === false ? $fallback : (string) $row['value'];
}

function putSetting(string $name, string $value): void
{
    $exists = db()->prepare('SELECT 1 FROM settings WHERE name = ? LIMIT 1');
    $exists->execute([$name]);

    if ($exists->fetch() === false) {
        db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
        return;
    }

    db()->prepare('UPDATE settings SET value = ? WHERE name = ?')->execute([$value, $name]);
}

// -------------------------------------------------------------------- auth

/**
 * The panel does not use PHP's default session cookie name: its middleware
 * renames the session to `xmplus`, so a plain session_start() here opened an
 * empty session and every request looked logged out. Pick the name from the
 * cookies the browser actually sent.
 */
function startPanelSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    foreach (['xmplus', session_name()] as $name) {
        if (isset($_COOKIE[$name])) {
            session_name($name);
            break;
        }
    }

    session_start();
}

function requireAdmin(): int
{
    startPanelSession();

    $login = $_SESSION['login_session'] ?? null;
    if (!is_array($login) || empty($login['uid']) || empty($login['is_admin'])) {
        fail('admin session required', 403);
    }

    if (!empty($login['expire']) && (int) $login['expire'] < time()) {
        fail('session expired', 403);
    }

    // the session claim is only believed if the account still says so
    $statement = db()->prepare('SELECT role FROM user WHERE id = ? LIMIT 1');
    $statement->execute([(int) $login['uid']]);
    $row = $statement->fetch();

    if ($row === false || (int) $row['role'] <= 0) {
        fail('this account is not an administrator', 403);
    }

    return (int) $login['uid'];
}

function requireToken(): void
{
    $sent = $_POST['token'] ?? ($_SERVER['HTTP_X_PATCH_TOKEN'] ?? '');
    $held = $_SESSION['patch_csrf'] ?? '';

    if ($held === '' || !is_string($sent) || !hash_equals($held, $sent)) {
        fail('bad or missing token', 403);
    }
}

// ------------------------------------------------------------------ github

function repo(): string
{
    $configured = trim((string) setting('patch_repo', ''));
    $repo = $configured !== '' ? $configured : DEFAULT_REPO;

    if (!preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~', $repo)) {
        fail('the configured repository name is not valid');
    }

    return $repo;
}

function branch(): string
{
    $configured = trim((string) setting('patch_branch', ''));
    $branch = $configured !== '' ? $configured : DEFAULT_BRANCH;

    if (!preg_match('~^[A-Za-z0-9_./-]{1,80}$~', $branch)) {
        fail('the configured branch name is not valid');
    }

    return $branch;
}

function fetch(string $url, ?string $saveTo = null)
{
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'xmplus-digitsell-patch/' . PATCH_ENDPOINT_VERSION,
        CURLOPT_HTTPHEADER => ['Cache-Control: no-cache', 'Pragma: no-cache'],
    ]);

    $file = null;
    if ($saveTo === null) {
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    } else {
        $file = fopen($saveTo, 'wb');
        if ($file === false) {
            fail('cannot write to ' . $saveTo);
        }
        curl_setopt($handle, CURLOPT_FILE, $file);
    }

    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);

    if ($file !== null) {
        fclose($file);
    }

    if ($body === false && $saveTo === null) {
        fail('download failed: ' . $error);
    }
    if ($status !== 200) {
        fail('GitHub answered ' . $status . ' for ' . $url);
    }

    return $saveTo === null ? $body : true;
}

/**
 * The commit the branch currently points at.
 *
 * Branch-named URLs are served from caches that move at different speeds:
 * raw.githubusercontent handed back an old manifest while codeload already
 * served the new archive, and the version guard â€” correctly â€” refused the pair.
 * A commit SHA is immutable, so the manifest and the archive read at one SHA
 * always belong together.
 */
function headCommit(): string
{
    $url = sprintf('https://api.github.com/repos/%s/commits/%s', repo(), branch());
    $decoded = json_decode((string) fetch($url), true);

    if (!is_array($decoded) || empty($decoded['sha']) || !preg_match('~^[0-9a-f]{40}$~', $decoded['sha'])) {
        fail('could not read the current commit from GitHub');
    }

    return (string) $decoded['sha'];
}

function remoteManifest(string $commit): array
{
    $url = sprintf('https://raw.githubusercontent.com/%s/%s/manifest.json', repo(), $commit);
    $decoded = json_decode((string) fetch($url), true);

    if (!is_array($decoded) || empty($decoded['version']) || !is_array($decoded['files'] ?? null)) {
        fail('the release manifest is malformed');
    }

    return $decoded;
}

// ------------------------------------------------------------------ paths

function safeDestination(string $relative): string
{
    $relative = str_replace('\\', '/', trim($relative));

    if ($relative === '' || strpos($relative, '..') !== false || $relative[0] === '/') {
        fail('the manifest names an unsafe path: ' . $relative);
    }

    $allowed = false;
    foreach (ALLOWED_PREFIXES as $prefix) {
        if (strpos($relative, $prefix) === 0) {
            $allowed = true;
            break;
        }
    }

    if (!$allowed) {
        fail('the manifest names a path outside the patch: ' . $relative);
    }

    return ROOT . '/' . $relative;
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        if (is_file($path)) {
            unlink($path);
        }
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($path);
}

/**
 * Ownership is taken from the application directory, not from a file inside it:
 * on this install public/index.php is root-owned while every directory belongs
 * to the web user, so copying a file's ownership handed files to root and the
 * next update could no longer write them.
 */
function ownLikeTheApp(string $path, int $mode = 0644): void
{
    $reference = ROOT;
    if (!is_dir($reference)) {
        return;
    }

    $owner = fileowner($reference);
    $group = filegroup($reference);

    if ($owner !== false) {
        @chown($path, $owner);
    }
    if ($group !== false) {
        @chgrp($path, $group);
    }
    @chmod($path, $mode);
}

// ------------------------------------------------------------- migrations

function appliedMigrations(): array
{
    $raw = (string) setting('patch_migrations', '');
    return $raw === '' ? [] : array_filter(explode(',', $raw));
}

function runMigrations(string $source, array $manifest): array
{
    $applied = appliedMigrations();
    $ran = [];

    foreach ($manifest['migrations'] ?? [] as $name) {
        if (in_array($name, $applied, true)) {
            continue;
        }

        $file = $source . '/migrations/' . basename((string) $name);
        if (!is_file($file)) {
            continue;
        }

        $migration = require $file;
        if (!is_callable($migration)) {
            continue;
        }

        $migration(db());

        $applied[] = $name;
        $ran[] = $name;
    }

    putSetting('patch_migrations', implode(',', array_unique($applied)));

    return $ran;
}

function clearCompiledTemplates(): void
{
    $compile = ROOT . '/storage/smarty/compile';
    if (!is_dir($compile)) {
        return;
    }

    foreach (glob($compile . '/*') ?: [] as $item) {
        removeTree($item);
    }
}

// --------------------------------------------------------------- the verbs

$action = $_GET['do'] ?? 'status';

if (strpos($action, 'couponrules.') === 0) {
    require ROOT . '/app/Patch/CouponRulesEndpoint.php';
    exit;
}

if (strpos($action, 'couponcampaign.') === 0) {
    require ROOT . '/app/Patch/CouponCampaignEndpoint.php';
    exit;
}

if (strpos($action, 'userbalances.') === 0) {
    require ROOT . '/app/Patch/AdminUserBalancesEndpoint.php';
    exit;
}

if (strpos($action, 'funds.') === 0) {
    require ROOT . '/app/Patch/CheckoutFundsEndpoint.php';
    exit;
}

if (strpos($action, 'invoice.') === 0) {
    require ROOT . '/app/Patch/Invoice.php';
    fail('unknown invoice action');
}

// Subscription link with the plan and wallet status on top, for the client
// apps. No session: the token in the link is the credential, as on /link/.
if (strpos($action, 'subprofiles.') === 0) {
    require ROOT . '/app/Patch/SubscriptionProfilesEndpoint.php';
    exit;
}

if ($action === 'sub') {
    require ROOT . '/app/Patch/SubInfo.php';
    exit;
}

// Time plans live in their own file and answer ordinary users as well as
// admins, so they are dispatched before the blanket admin check below.
if (strpos($action, 'timeplan.') === 0) {
    require ROOT . '/app/Patch/TimePlan.php';
    fail('unknown time plan action');
}

// The dashboard asking whether a Telegram gift has arrived - ordinary users too.
if (strpos($action, 'tggift.') === 0) {
    require ROOT . '/app/Patch/TgGift.php';
    fail('unknown gift action');
}

// The pay-as-you-go wallet and the commission wallet: the customer half
// answers ordinary users, the admin half checks for itself.
if (strpos($action, 'payg.') === 0 || strpos($action, 'commission.') === 0) {
    require ROOT . '/app/Patch/Payg.php';
    fail('unknown wallet action');
}

// OpenVPN servers on the same subscription: the nodes authenticate with their
// own key, customers download profiles, the admin half checks for itself.
if ($action === 'migration.check') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('POST required', 405);
    require_once ROOT . '/app/Patch/NodeTransition.php';
    $probe = json_decode((string)file_get_contents('php://input'),true);
    $kind = $probe['kind'] ?? '';
    $id = (int)($probe['id'] ?? 0);
    if ($kind === 'xray') {
        require_once ROOT . '/app/Patch/NodeKey.php';
        patchRequireNodeKey();
    } elseif ($kind === 'openvpn') {
        $st=db()->prepare('SELECT keyhash FROM ovpn_node WHERE id=?');
        $st->execute([$id]);
        if (!hash_equals((string)$st->fetchColumn(),hash('sha256',(string)($_SERVER['HTTP_X_OVPN_KEY']??'')))) fail('wrong key',403);
    } else fail('unknown kind');
    $pdo=db();
    $pdo->beginTransaction();
    $pair=transitionPair($pdo,$kind,$id,true);
    if (!$pair || transitionSide($pair)!=='new' || $pair['target_ip']!==($probe['address']??'')) fail('unregistered target',403);
    $members=$pdo->prepare('SELECT protocol,node_id FROM node_transition WHERE group_id=?');
    $members->execute([$pair['group_id']]);
    $expected=[];
    foreach ($members->fetchAll(PDO::FETCH_ASSOC) as $member) $expected[]=$member['protocol'].':'.$member['node_id'];
    $provided=$probe['members']??[];
    if (!is_array($provided)) fail('bad inventory');
    sort($expected);
    sort($provided);
    if ($expected!==$provided) fail('different inventory');
    $state=json_decode($pair['state'],true);
    if (empty($state['old']['healthy']) || time()-$state['old']['at']>transitionAge($kind)) fail('source reports stale');
    if (($probe['healthy']??false)===true) {
        $state['boot']=time();
        transitionSave($pdo,$pair,$state);
    }
    $pdo->commit();
    done(['group'=>$pair['group_id']]);
}
if (strpos($action, 'ovpn.') === 0) {
    require ROOT . '/app/Patch/Ovpn.php';
    fail('unknown OpenVPN action');
}

// WireGuard servers on the same subscription, the same way round.
if (strpos($action, 'wg.') === 0) {
    require ROOT . '/app/Patch/Wg.php';
    fail('unknown WireGuard action');
}

// Exit location per Xray server: the nodes' agents report in with the panel's
// API key, the admin half checks for itself.
if (strpos($action, 'adguard.') === 0) {
    require ROOT . '/app/Patch/Adguard.php';
    fail('unknown AdGuard action');
}

if (strpos($action, 'gemini.') === 0) {
    require_once ROOT . '/app/Patch/Gemini.php';
    if ($action === 'gemini.admin' && $_SERVER['REQUEST_METHOD'] === 'GET') geminiAdmin();
    if ($action === 'gemini.save' && $_SERVER['REQUEST_METHOD'] === 'POST') geminiSave();
    fail('invalid Gemini action or method', 405);
}

if (strpos($action, 'warp.') === 0) {
    require ROOT . '/app/Patch/Warp.php';
    fail('unknown WARP action');
}

if (strpos($action, 'torexit.') === 0) {
    require ROOT . '/app/Patch/TorExit.php';
    fail('unknown exit location action');
}

// A node server's installer listing the panel's servers, with the API key.
if (strpos($action, 'node.') === 0) {
    require ROOT . '/app/Patch/NodeApi.php';
    fail('unknown node action');
}

// Reserved plans: the buying half answers ordinary users, the admin half checks
// for itself (app/Patch/Reserve.php).
if (strpos($action, 'ticket.') === 0) {
    require ROOT . '/app/Patch/Tickets.php';
    fail('unknown ticket action');
}

if (strpos($action, 'reserve.') === 0) {
    require ROOT . '/app/Patch/Reserve.php';
    fail('unknown reservation action');
}

// Card-to-card payments: the checkout half answers ordinary users, the admin
// half checks for itself, and the Telegram approve/reject links carry their own
// one-time token (app/Patch/Card2Card.php).
if (strpos($action, 'c2c.') === 0) {
    require ROOT . '/app/Patch/Card2Card.php';
    fail('unknown card-to-card action');
}

$patchAdminId = requireAdmin();
if ($action === 'ipv6.admin') {
    require_once ROOT . '/app/Patch/NativeIPv6.php';
    native6Admin();
}

if ($action === 'migration.notices') {
    session_write_close();
    require_once ROOT . '/app/Patch/TransitionNotice.php';
    done(['notices'=>transitionNotices(db(), time())]);
}

if ($action === 'migration.token') {
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }
    done(['token' => $_SESSION['patch_csrf']]);
}

if ($action === 'migration.run') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('POST required', 405);
    requireToken();
    session_write_close();
    $migration = json_decode((string)($_POST['request'] ?? ''), true);
    if (in_array($migration['action'] ?? '', ['watch','progress','confirmRoutes','endWatch','endDeletedWatch'],true)) {
        require_once ROOT . '/app/Patch/TransitionAdmin.php';
        transitionAdmin($migration);
        exit;
    }
    require ROOT . '/app/Patch/NodeTransfer.php';
    exit;
}

// Read-only reports for admin pages; each file ends in done() or fail().
if (strpos($action, 'servers.') === 0) {
    require ROOT . '/app/Patch/ServerUsage.php';
    fail('unknown servers action');
}

if (strpos($action, 'dashboard.') === 0) {
    require ROOT . '/app/Patch/Dashboard.php';
    fail('unknown dashboard action');
}

// Promotions on subscription plans, saved from the plan form.
if (strpos($action, 'promo.') === 0) {
    require ROOT . '/app/Patch/Promo.php';
    fail('unknown promotion action');
}

if ($action === 'status') {
    require_once ROOT . '/app/Patch/TehranHost.php';
    $commit = headCommit();
    $manifest = remoteManifest($commit);
    $installed = (string) setting('patch_version', '');

    // the write actions need this back; a cross-site page cannot read it,
    // because reading this response requires being on the panel's own origin
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }

    done([
        'token' => $_SESSION['patch_csrf'],
        'installed' => $installed,
        'tehran' => \App\Patch\Tehran::display(time(), 'precise'),
        'host_zone' => \App\Patch\TehranHost::report((string) setting('patch_tehran_check', ''), time()),
        'latest' => (string) $manifest['version'],
        'files' => count($manifest['files']),
        'notes' => (string) ($manifest['notes'] ?? ''),
        'released' => (string) ($manifest['released'] ?? ''),
        'repo' => repo(),
        'branch' => branch(),
        'commit' => substr($commit, 0, 7),
        'uptodate' => $installed === (string) $manifest['version'],
        'endpoint' => PATCH_ENDPOINT_VERSION,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('this action needs POST', 405);
}

requireToken();

if ($action === 'apply') {
    $commit = headCommit();
    $manifest = remoteManifest($commit);
    $stamp = date('Ymd-His');

    $work = ROOT . '/storage/patch';
    if (!is_dir($work) && !mkdir($work, 0755, true) && !is_dir($work)) {
        fail('cannot create storage/patch');
    }

    ownLikeTheApp($work, 0755);

    if (!is_writable($work)) {
        fail('storage/patch is not writable by the web user â€” run: '
            . 'chown -R <web user> ' . $work);
    }

    $archive = $work . '/release-' . $stamp . '.zip';
    fetch(sprintf('https://codeload.github.com/%s/zip/%s', repo(), $commit), $archive);

    $unpacked = $work . '/unpacked-' . $stamp;
    $zip = new ZipArchive();

    if ($zip->open($archive) !== true) {
        @unlink($archive);
        fail('the downloaded release is not a readable zip');
    }

    $zip->extractTo($unpacked);
    $zip->close();
    @unlink($archive);

    // GitHub wraps everything in <repo>-<commit>/
    $inner = glob($unpacked . '/*', GLOB_ONLYDIR);
    $source = ($inner && count($inner) === 1) ? $inner[0] : $unpacked;

    // the manifest that travelled with the files is the one that counts
    $shipped = json_decode((string) @file_get_contents($source . '/manifest.json'), true);
    if (!is_array($shipped) || ($shipped['version'] ?? null) !== $manifest['version']) {
        $found = is_array($shipped) ? (string) ($shipped['version'] ?? '?') : 'unreadable';
        removeTree($unpacked);
        fail(sprintf(
            'the archive holds version %s but the manifest advertised %s â€” '
            . 'if you have just pushed, wait a minute for GitHub to catch up',
            $found, (string) $manifest['version']));
    }

    // ---- verify before touching anything -------------------------------
    $planned = [];
    foreach ($shipped['files'] as $relative => $expected) {
        $from = $source . '/patch/' . $relative;

        if (!is_file($from)) {
            removeTree($unpacked);
            fail('the release is missing ' . $relative);
        }

        $actual = hash_file('sha256', $from);
        if (!is_string($expected) || !hash_equals(strtolower($expected), (string) $actual)) {
            removeTree($unpacked);
            fail('checksum mismatch on ' . $relative);
        }

        $planned[$relative] = ['from' => $from, 'to' => safeDestination($relative)];
    }

    // An upstream archive must preserve installed invoice support. Refuse it
    // before replacing any file, otherwise its visible form loses its API.
    if (is_file(ROOT . '/app/Patch/Invoice.php')) {
        $invoiceDispatcher = (string) @file_get_contents($source . '/patch/public/xmplus-patch.php');
        $invoiceMenu = (string) @file_get_contents($source . '/patch/view/user/layout/usermenu.tpl');
        if (strpos($invoiceDispatcher, '/app/Patch/Invoice.php') === false
            || !is_file($source . '/patch/view/common/invoices.tpl')
            || strpos($invoiceMenu, 'invoicenotice.tpl') === false) {
            removeTree($unpacked);
            fail('این بسته به‌روزرسانی پشتیبانی فاکتور را ندارد؛ برای جلوگیری از حذف قابلیت، نصب متوقف شد.');
        }
    }

    // Preserve installed checkout funding before file replacement.
    if (is_file(ROOT . '/app/Patch/CheckoutFunds.php')) {
        $fundsDispatcher = (string) @file_get_contents($source . '/patch/public/xmplus-patch.php');
        $fundsScheduler = (string) @file_get_contents($source . '/patch/app/Console/Commands/TaskCommand.php');
        if (strpos($fundsDispatcher, '/app/Patch/CheckoutFundsEndpoint.php') === false
            || strpos($fundsScheduler, 'CheckoutFundsJob') === false
            || !is_file($source . '/patch/view/user/pay/funds.tpl')
            || !is_file($source . '/patch/bin/checkout-funds.php')) {
            removeTree($unpacked);
            fail('این بسته پشتیبانی پرداخت از کیف پول و برگشت اعتبار را ندارد؛ نصب متوقف شد.');
        }
    }

    // Preserve independent administrative balance edits.
    if (is_file(ROOT . '/app/Patch/AdminUserBalances.php')) {
        $balanceDispatcher = (string) @file_get_contents($source . '/patch/public/xmplus-patch.php');
        $balanceEditor = (string) @file_get_contents($source . '/patch/view/admin/users/edit.tpl');
        if (strpos($balanceDispatcher, '/app/Patch/AdminUserBalancesEndpoint.php') === false
            || strpos($balanceEditor, 'userbalances.save') === false
            || !is_file($source . '/patch/app/Patch/AdminUserBalances.php')
            || !is_file($source . '/patch/view/admin/users/balances.tpl')) {
            removeTree($unpacked);
            fail('این بسته فرم مستقل کیف پول و پورسانت را ندارد؛ نصب متوقف شد.');
        }
    }

    // ---- keep what is there now ----------------------------------------
    $backup = $work . '/backup-' . $stamp;
    $changed = 0;
    $kept = 0;

    foreach ($planned as $relative => $move) {
        if (is_file($move['to']) && hash_file('sha256', $move['to']) === hash_file('sha256', $move['from'])) {
            $kept++;
            continue;
        }

        if (is_file($move['to'])) {
            $target = $backup . '/' . $relative;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            copy($move['to'], $target);
        }

        if (!is_dir(dirname($move['to']))) {
            mkdir(dirname($move['to']), 0755, true);
        }

        if (!copy($move['from'], $move['to'])) {
            fail('could not write ' . $relative . ' â€” check ownership');
        }

        ownLikeTheApp($move['to']);
        $changed++;
    }

    $ran = runMigrations($source, $shipped);

    clearCompiledTemplates();
    putSetting('patch_version_before', (string) setting('patch_version', ''));
    putSetting('patch_version', (string) $shipped['version']);
    putSetting('patch_applied_at', date('Y-m-d H:i:s'));

    if (is_dir($backup)) {
        putSetting('patch_last_backup', 'backup-' . $stamp);
    }

    removeTree($unpacked);

    done([
        'version' => (string) $shipped['version'],
        'commit' => substr($commit, 0, 7),
        'updated' => $changed,
        'unchanged' => $kept,
        'migrations' => $ran,
        'backup' => is_dir($backup) ? 'backup-' . $stamp : null,
    ]);
}

if ($action === 'rollback') {
    $name = (string) setting('patch_last_backup', '');
    $backup = ROOT . '/storage/patch/' . basename($name);

    if ($name === '' || !is_dir($backup)) {
        fail('there is no backup to go back to');
    }

    $restored = 0;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($backup, FilesystemIterator::SKIP_DOTS));

    foreach ($items as $item) {
        if ($item->isDir()) {
            continue;
        }

        $relative = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen($backup))), '/');
        $to = safeDestination($relative);

        if (copy($item->getPathname(), $to)) {
            ownLikeTheApp($to);
            $restored++;
        }
    }

    clearCompiledTemplates();
    putSetting('patch_version', (string) setting('patch_version_before', ''));

    done(['restored' => $restored, 'from' => $name]);
}

fail('unknown action');
