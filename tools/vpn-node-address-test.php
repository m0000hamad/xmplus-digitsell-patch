<?php
declare(strict_types=1);

/** Run with php tools/vpn-node-address-test.php (PDO SQLite and Sodium). */

function db(): PDO
{
    static $db = null;
    if ($db === null) {
        $db = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE wg_credential (userid INTEGER, device_id INTEGER, pubkey TEXT,
            nodeid INTEGER, address TEXT, updated INTEGER, PRIMARY KEY (userid, device_id))');
    }
    return $db;
}

function setting(string $name, ?string $fallback = null): ?string
{
    return $name === 'wg_secret' ? str_repeat('k', 32) : $fallback;
}

function fail(string $message, int $status = 400): void
{
    throw new InvalidArgumentException($message, $status);
}

function check($actual, $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

function rejects(callable $validate, string $message): void
{
    try {
        $validate();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException($message);
}

$_GET = [];
$patch = __DIR__ . '/../patch/app/Patch/';
try {
    require $patch . 'Ovpn.php';
} catch (InvalidArgumentException $error) {
    check($error->getMessage(), 'unknown OpenVPN action', 'expected fall-through from endpoint dispatch');
}
require $patch . 'Wg.php';

$user = ['id' => 42, 'uuid' => 'vpn-node-address-fixture'];
$publicKey = sodium_bin2base64(
    sodium_crypto_box_publickey_from_secretkey(
        sodium_base642bin(wgPrivateKey($user['id'], $user['uuid']), SODIUM_BASE64_VARIANT_ORIGINAL)
    ),
    SODIUM_BASE64_VARIANT_ORIGINAL
);
db()->prepare('INSERT INTO wg_credential VALUES (?, 1, ?, 7, ?, 0)')
    ->execute([$user['id'], $publicKey, '10.7.0.2']);

$node = [
    'id' => 7,
    'name' => 'Address fixture',
    'host' => '192.0.2.10',
    'port' => 1194,
    'proto' => 'udp',
    'ca' => 'fixture-ca',
    'tls_crypt' => 'fixture-key',
    'cert_name' => '',
    'heartbeat' => time(),
    'listen_port' => 51820,
    'pubkey' => $publicKey,
    'mtu' => 1420,
];

$scenarios = [
    'customer domain' => ['198.51.100.10', 'vpn.example.com', 'vpn.example.com'],
    'configured backend IP' => ['198.51.100.10', '', '198.51.100.10'],
    'configured backend IPv6' => ['2001:db8::10', '', '2001:db8::10'],
    'old numeric customer override' => ['', '203.0.113.10', '203.0.113.10'],
    'old domain customer override' => ['', 'legacy.example.com', 'legacy.example.com'],
    'agent-reported fallback' => ['', '', '192.0.2.10'],
];

foreach ($scenarios as $label => [$backend, $override, $expectedHost]) {
    $current = $node + ['backend_ip' => $backend, 'host_override' => $override];
    check(vpnNodeBackendHost($current), $backend === '' ? $node['host'] : $backend, $label . ' backend address');
    check(vpnNodeHost($current), $expectedHost, $label . ' customer address');

    $ovpn = ovpnProfileText($current, 'u42', 'fixture-password', 'udp');
    check((bool) preg_match('/^remote (.+) 1194$/m', $ovpn, $remote), true, $label . ' OpenVPN remote');
    check($remote[1], $expectedHost, $label . ' OpenVPN download address');
    check(str_contains($ovpn, "\nremote-cert-tls server\n"), true, $label . ' server certificate check');
    check(str_contains($ovpn, "\nverify-x509-name "), false, $label . ' unconfirmed certificate name');

    $wg = wgProfileText($current, $user);
    check((bool) preg_match('/^Endpoint = (.+):51820$/m', $wg, $endpoint), true, $label . ' WireGuard endpoint');
    $expectedEndpoint = str_contains($expectedHost, ':') ? '[' . $expectedHost . ']' : $expectedHost;
    check($endpoint[1], $expectedEndpoint, $label . ' WireGuard download address');
}

check(vpnNodeHost($node), $node['host'], 'legacy record without new fields');

$saved = ['backend_ip' => '2001:db8::10', 'host_override' => '203.0.113.10'];
check(vpnNodeBackendIpInput([], $saved), '2001:db8::10', 'omitted backend IP preserves the saved value');
check(vpnNodeBackendIpInput(['backend_ip' => ' 198.51.100.10 '], $saved), '198.51.100.10', 'IPv4 backend input');
check(vpnNodeBackendIpInput(['backend_ip' => ''], $saved), '', 'backend IP can be cleared');
rejects(static function (): void {
    vpnNodeBackendIpInput(['backend_ip' => 'vpn.example.com']);
}, 'backend field accepts literal IP addresses only');

check(vpnNodeClientHostInput([], $saved), '203.0.113.10', 'omitted domain preserves a legacy IP override');
check(vpnNodeClientHostInput(['host_override' => '203.0.113.10'], $saved), '203.0.113.10', 'legacy IP survives editing');
check(vpnNodeClientHostInput(['host_override' => ' VPN.Example.COM '], $saved), 'vpn.example.com', 'domain normalization');
check(vpnNodeClientHostInput(['host_override' => ''], $saved), '', 'customer override can be cleared');
rejects(static function (): void {
    vpnNodeClientHostInput(['host_override' => '203.0.113.10']);
}, 'new customer override requires a DNS name');

$named = array_replace($node, [
    'backend_ip' => '198.51.100.10',
    'host_override' => 'vpn.example.com',
    'cert_name' => 'vpn.example.com',
]);
$namedProfile = ovpnProfileText($named, 'u42', 'fixture-password', 'udp');
check(str_contains($namedProfile, "\nverify-x509-name vpn.example.com name\n"), true, 'reported certificate name');
$named['host_override'] = 'moved.example.com';
$movedProfile = ovpnProfileText($named, 'u42', 'fixture-password', 'udp');
check(str_contains($movedProfile, "\nremote moved.example.com 1194\n"), true, 'new customer domain');
check(str_contains($movedProfile, "\nverify-x509-name "), false, 'old certificate name omitted after a domain change');

echo "VPN node addresses and downloaded profiles passed\n";
