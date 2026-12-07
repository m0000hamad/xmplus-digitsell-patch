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
check(vpnNodeClientHostInput(['host_override' => '203.0.113.10']), '203.0.113.10', 'customer override can be a relay IP');
rejects(static function (): void {
    vpnNodeClientHostInput(['host_override' => 'https://vpn.example.com:443']);
}, 'customer override rejects a URL or embedded port');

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

$relayJson = vpnNodeRelayRoutesInput(['relay_routes' => json_encode([
    ['host' => ' Relay-One.Example.Com ', 'udp' => '2083, 1195, 2083', 'tcp' => '8443'],
    ['host' => 'relay-two.example.com', 'tcp' => '9443'],
    ['host' => 'relay-auto.example.com'],
])]);
$relayed = array_replace($named, [
    'host_override' => 'vpn.example.com',
    'listen_json' => '{"udp":{"port":1194},"tcp":{"port":443}}',
    'relay_routes' => $relayJson,
]);
check(vpnNodeRelayRoutes($relayed)[0], ['host' => 'relay-one.example.com', 'udp' => '2083, 1195', 'tcp' => '8443'],
    'relay normalization and ordered port deduplication');
check(vpnNodeRelayRoutesInput([], $relayed), $relayJson, 'omitted relay routes preserve existing configuration');
check(vpnNodeRelayRoutesInput(['relay_routes' => '[]'], $relayed), '[]', 'route list can be cleared');
check(array_keys(vpnNodeRelayRoutes($relayed, ['udp'])), [0, 2], 'unavailable relay protocols preserve route IDs');
rejects(static function (): void {
    vpnNodeRelayRoutesInput(['relay_routes' => '[{"host":"https://example.com","udp":"443"}]']);
}, 'relay domain must be a DNS name');
rejects(static function (): void {
    vpnNodeRelayRoutesInput(['relay_routes' => '[{"host":"relay.example.com","udp":"65536"}]']);
}, 'relay cannot use out-of-range ports');
rejects(static function (): void {
    vpnNodeRelayRoutesInput(['relay_routes' => '[{"host":"relay.example.com","tcp":"443"}]'], [], true);
}, 'WireGuard route rejects TCP');
check(vpnSelectedPorts('۴۴۳، 25000 - 25002, 443, 65535'), [443, 25000, 25001, 25002, 65535],
    'ordered ranges, Persian digits, duplicates and valid maximum');
rejects(static function (): void {
    vpnSelectedPorts('1-65535');
}, 'port ranges are bounded before expansion');
rejects(static function (): void {
    vpnSelectedPorts('2001-2000');
}, 'descending ranges are rejected');
rejects(static function (): void {
    vpnNodeRelayRoutesInput(['relay_routes' => '[{"host":"relay.example.com","udp":"off","tcp":"off"}]']);
}, 'an OpenVPN relay must offer a protocol');
$namedRelay = array_replace($relayed, ['relay_routes' => vpnNodeRelayRoutesInput(['relay_routes' => json_encode([
    ['host' => 'named.example.com', 'name' => "مسیر اول\n", 'udp' => 'auto', 'tcp' => '25000-25001'],
])])]);
check(ovpnProfileRemotes($namedRelay, ['udp', 'tcp'], 1), [
    ['named.example.com', 1194, 'udp'], ['named.example.com', 25000, 'tcp'], ['named.example.com', 25001, 'tcp'],
], 'auto UDP and custom TCP may coexist independently');
check(str_starts_with(ovpnProfileText($namedRelay, 'u42', 'fixture-password', 'both', 1), '# Address fixture · مسیر اول'),
    true, 'OpenVPN downloads show the route name');
$pricedJson = vpnNodeRelayRoutesInput(['relay_routes' => json_encode([
    ['host' => 'priced.example.com', 'name' => 'Tunnel two', 'udp' => '900', 'tcp' => '8443', 'rate' => '۲٫۵'],
])]);
$pricedNode = array_replace($relayed, [
    'relay_routes' => $pricedJson, 'route_tracking' => 1,
    'listen_json' => '{"udp":{"port":1194,"all_ports":true,"auto":[900,1194]},"tcp":{"port":443,"all_ports":true,"auto":[8443,443]}}',
]);
$pricedRoutes = vpnNodeRelayRoutes($pricedNode);
ovpnValidateRouteRates($pricedNode, $pricedRoutes, ['udp' => [], 'tcp' => []]);
check(vpnRelayIngressRoutes($pricedRoutes)['tcp'][8443], ['index' => 0, 'rate' => 2.5, 'name' => 'Tunnel two'],
    'rate selection is based on the observed backend protocol and port');
check(ovpnNodePorts($pricedNode, 'tcp'), [443], 'automatic primary excludes a priced port');
check(ovpnProfileRemotes($pricedNode, ['udp', 'tcp'], 1), [
    ['priced.example.com', 900, 'udp'], ['priced.example.com', 8443, 'tcp'],
], 'the priced relay keeps its own ports');
$observation = ovpnObservedRoutes(array_replace($pricedNode, ['rate' => 1.0]));
check($observation['tcp'][8443], ['name' => 'Tunnel two', 'rate' => 2.5, 'id' => 1], 'priced route identifies its download and multiplier');
check($observation['tcp'][443], ['name' => '', 'rate' => 1.0, 'id' => 0], 'primary route shows its own ingress');
$routesWithSharedPorts = ovpnObservedRoutes(array_replace($relayed, ['rate' => 1.0]));
check($routesWithSharedPorts['tcp'][443], null, 'two downloads sharing an ingress cannot both be marked connected');
check($routesWithSharedPorts['tcp'][9443]['name'], 'relay-two.example.com', 'a uniquely selected unpriced route still gets a usage label');
check(ovpnUsageName('Backend', 'Tunnel two'), 'OpenVPN · Backend · Tunnel two', 'usage writer and dashboard use the same name');
$renamed = array_replace($pricedRoutes[0], ['name' => 'New tunnel']);
$renamedRoutes = ovpnPreserveUsageAliases($pricedNode, $pricedNode['name'], [$renamed]);
$oldLabel = ovpnUsageName($pricedNode['name'], 'Tunnel two');
$newLabel = ovpnUsageName($pricedNode['name'], 'New tunnel');
check($renamedRoutes[0]['usage_aliases'], [$oldLabel], 'a rename remembers its historical traffic label');
$renamedNode = array_replace($pricedNode, ['relay_routes' => json_encode($renamedRoutes)]);
check(ovpnPreserveUsageAliases($renamedNode, $pricedNode['name'], [$pricedRoutes[0]])[0]['usage_aliases'],
    [$newLabel], 'restoring an earlier name keeps the intervening traffic label');
check(ovpnPreserveUsageAliases($pricedNode, $pricedNode['name'], [array_replace($renamed, ['udp' => '901'])])[0],
    array_replace($renamed, ['udp' => '901']), 'a different endpoint does not claim another route’s traffic');
check(ovpnUsageAliasMap([['log_name' => $newLabel, 'usage_aliases' => [$oldLabel]]]),
    [$oldLabel => $newLabel], 'historical rows merge into the current route name');
check(ovpnUsageAliasMap([['log_name' => $newLabel, 'usage_aliases' => [$oldLabel]], ['log_name' => $oldLabel]]),
    [], 'an active label cannot be taken by another route');
rejects(static function () use ($pricedNode, $pricedRoutes): void {
    ovpnValidateRouteRates($pricedNode, $pricedRoutes, ['udp' => [], 'tcp' => [8443]]);
}, 'manual main ports cannot overlap a priced relay');
rejects(static function () use ($pricedNode, $pricedRoutes): void {
    ovpnValidateRouteRates(array_replace($pricedNode, ['route_tracking' => 0]), $pricedRoutes, ['udp' => [], 'tcp' => []]);
}, 'the agent must support observed ingress before pricing');
rejects(static function () use ($pricedNode, $pricedRoutes): void {
    $duplicate = array_replace($pricedRoutes[0], ['host' => 'another.example.com', 'rate' => 3]);
    ovpnValidateRouteRates($pricedNode, [$pricedRoutes[0], $duplicate], ['udp' => [], 'tcp' => []]);
}, 'two priced relays cannot share the same ingress');
rejects(static function (): void {
    vpnNodeRelayRoutesInput(['relay_routes' => '[{"host":"wg.example.com","udp":"900","rate":"2"}]'], [], true);
}, 'WireGuard rate is not enabled without ingress-separated peer counters');

$automaticProfile = ovpnProfileText($relayed, 'u42', 'fixture-password', 'both');
preg_match_all('/^remote (.+)$/m', $automaticProfile, $remotes);
check($remotes[1], [
    'vpn.example.com 1194 udp', 'vpn.example.com 443 tcp-client',
    'relay-one.example.com 2083 udp', 'relay-one.example.com 8443 tcp-client',
    'relay-two.example.com 9443 tcp-client', 'relay-auto.example.com 1194 udp', 'relay-auto.example.com 443 tcp-client',
    'relay-one.example.com 1195 udp',
], 'automatic OpenVPN fallback uses the main address and all compatible relays in order');
check(str_contains($automaticProfile, "\nresolv-retry 5\n"), true, 'DNS failure can advance to another host');
check(str_contains($automaticProfile, "\nserver-poll-timeout 5\n"), true, 'smart profiles advance before the client overall timeout');
$extraPorts = array_replace($pricedNode, ['public_ports' => '1194,2053,2083', 'public_ports_tcp' => '443,2053,2087']);
check(ovpnProfileRemotes($extraPorts, ['udp', 'tcp']), [
    ['vpn.example.com', 1194, 'udp'], ['vpn.example.com', 443, 'tcp'],
    ['priced.example.com', 900, 'udp'], ['priced.example.com', 8443, 'tcp'],
    ['vpn.example.com', 2053, 'udp'], ['vpn.example.com', 2053, 'tcp'],
    ['vpn.example.com', 2083, 'udp'], ['vpn.example.com', 2087, 'tcp'],
], 'both preferred relay transports precede backup direct ports');
$primaryOnly = ovpnProfileText($relayed, 'u42', 'fixture-password', 'both', 0);
preg_match_all('/^remote (.+)$/m', $primaryOnly, $remotes);
check($remotes[1], ['vpn.example.com 1194 udp', 'vpn.example.com 443 tcp-client'], 'explicit main profile excludes the relay routes');
check(str_contains($primaryOnly, "\nserver-poll-timeout 10\n"), true, 'direct download keeps its previous per-port timeout');
$routeProfile = ovpnProfileText($relayed, 'u42', 'fixture-password', 'both', 2);
preg_match_all('/^remote (.+)$/m', $routeProfile, $remotes);
check($remotes[1], ['relay-two.example.com 9443'], 'explicit OpenVPN download stays on the selected relay');
check(str_contains($routeProfile, "\nproto tcp-client\n"), true, 'explicit TCP profile uses the client protocol');
check(str_contains($routeProfile, "\nverify-x509-name vpn.example.com name\n"), true, 'all relays verify the same backend certificate');
check(ovpnCertWanted(array_replace($relayed, ['host_override' => '', 'cert_name' => ''])), 'relay-one.example.com',
    'first relay seeds certificate when the main endpoint is an IP');
check(ovpnCertWanted(array_replace($relayed, ['host_override' => ''])), 'vpn.example.com',
    'adding or editing relays keeps the installed certificate when there is no primary domain');
$manyRoutes = array_map(static function (int $index): array {
    return ['host' => 'relay-' . $index . '.example.com', 'udp' => '1,2,3,4,5,6,7,8', 'tcp' => '9,10,11,12,13,14,15,16'];
}, range(1, VPN_RELAY_MAX_ROUTES));
$manyRemotes = ovpnProfileRemotes(array_replace($relayed, ['relay_routes' => json_encode($manyRoutes)]), ['udp', 'tcp']);
check(count($manyRemotes), OVPN_MAX_REMOTES, 'automatic profile honors the older OpenVPN remote limit');
check(in_array(['relay-8.example.com', 9, 'tcp'], $manyRemotes, true), true, 'the last relay keeps a preferred port');
$secondBackend = array_replace($node, ['host' => '203.0.113.254', 'ca' => 'second-ca', 'tls_crypt' => 'second-key']);
$allProfile = ovpnAllProfileText([$relayed, $secondBackend], 'u42', 'fixture-password');
check(str_contains($allProfile, "\nserver-poll-timeout 5\n"), true, 'all-server profile also uses quick fallback');
check(str_contains($allProfile, "<ca>\nfixture-ca\nsecond-ca\n</ca>"), true, 'all backend CAs are kept');
check(str_contains($allProfile, "remote 203.0.113.254 1194 udp\n<tls-crypt>\nsecond-key"), true,
    'the second server uses its own TLS control-channel key');
check(str_contains($allProfile, "remote relay-two.example.com 9443 tcp-client\n<tls-crypt>\nfixture-key"), true,
    'a relay uses its backend TLS key');
check(strpos($allProfile, 'remote 203.0.113.254') < strpos($allProfile, 'remote relay-one.example.com'), true,
    'all nodes are tried before extra routes on the first node');

$wgRelays = array_replace($node, ['relay_routes' => vpnNodeRelayRoutesInput(['relay_routes' => json_encode([
    ['host' => 'wg-relay.example.com', 'udp' => '443'],
    ['host' => 'wg-relay.example.com', 'udp' => '2083'],
    ['host' => 'wg-default.example.com'],
])], [], true)]);
check(wgNodeEndpoint($wgRelays), '192.0.2.10:51820', 'WireGuard keeps the primary endpoint by default');
check(wgNodeEndpoint($wgRelays, 1), 'wg-relay.example.com:443', 'first WireGuard relay port');
check(wgNodeEndpoint($wgRelays, 2), 'wg-relay.example.com:2083', 'second WireGuard port on the same relay');
check(wgNodeEndpoint($wgRelays, 3), 'wg-default.example.com:51820', 'blank WireGuard port inherits backend port');
$primaryWg = wgProfileText($wgRelays, $user);
$relayWg = wgProfileText($wgRelays, $user, 1, 2);
preg_match_all('/^(?:PrivateKey|Address|PublicKey|PresharedKey) = .+$/m', $primaryWg, $primaryIdentity);
preg_match_all('/^(?:PrivateKey|Address|PublicKey|PresharedKey) = .+$/m', $relayWg, $relayIdentity);
check(count($relayIdentity[0]), 4, 'relay WireGuard identity fields');
check($relayIdentity[0], $primaryIdentity[0], 'relay WireGuard download shares the same device, address and keys');
check(str_contains($relayWg, "\nEndpoint = wg-relay.example.com:2083\n"), true, 'explicit WireGuard relay download');

$multiWg = array_replace($node, ['public_ports' => '25010, 25011', 'relay_routes' => vpnNodeRelayRoutesInput([
    'relay_routes' => '[{"host":"names.example.com","name":"مسیر مستقل","udp":"25020-25022"},{"host":"auto.example.com","udp":"auto"}]',
], [], true)]);
check(wgNodeEndpoint($multiWg), '192.0.2.10:25010', 'WireGuard uses the first configured main port');
check(wgNodeEndpoint($multiWg, 0, 25011), '192.0.2.10:25011', 'main WireGuard port can be selected individually');
check(wgNodeEndpoint($multiWg, 1, 25022), 'names.example.com:25022', 'one relay offers several WireGuard ports');
check(wgNodeEndpoint($multiWg, 2), 'auto.example.com:51820', 'automatic relay uses backend listener');
check(str_starts_with(wgProfileText($multiWg, $user, 1, 1, 25021), '# Address fixture · مسیر مستقل'),
    true, 'WireGuard downloads show the route name');
check(array_column(vpnWireGuardAlternatives(vpnWireGuardRoutes($multiWg)), 'port'), [25011, 25020, 25021, 25022, 51820],
    'every WireGuard port has a download');
rejects(static function () use ($multiWg): void {
    wgNodeEndpoint($multiWg, 1, 25011);
}, 'a port configured for a different route cannot be chosen');

echo "VPN node addresses, relay routes and downloaded profiles passed\n";
