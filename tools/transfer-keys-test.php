<?php
// Isolated Linux test, no panel DB or live SSH server required.
define('ROOT', sys_get_temp_dir() . '/transfer-test-' . bin2hex(random_bytes(10)));
function fail(string $reason): void { throw new RuntimeException($reason); }
function verifyKey($pass): void { if (!$pass) fail('key storage test failed'); }
require __DIR__ . '/../patch/app/Patch/TransferKeys.php';
$base = ROOT . '/config/ssh-vault';
umask(0077);
mkdir($base . '/keys', 0700, true);
file_put_contents($base . '/master', random_bytes(32));
try {
    $a = new TransferKeys(17);
    $b = new TransferKeys(18);
    $secret = bin2hex(random_bytes(40));
    $item = $a->save('sample', 'ssh-ed25519 test', $secret);
    verifyKey($a->all() === [$item] && $b->all() === [] && !isset($item['secret']));
    verifyKey($a->save('duplicate', 'ssh-ed25519 test', $secret) === $item);
    $path = $base . '/keys/17-' . $item['id'];
    verifyKey(strpos(file_get_contents($path), $secret) === false);
    $host = ['keyId' => $item['id']];
    try { $b->useKey($host); fail('cross-admin access'); }
    catch (RuntimeException $e) { verifyKey($e->getMessage() === 'SSH key missing'); }
    $a->useKey($host);
    verifyKey($host['secret'] === $secret && $host['method'] === 'key');
    $a->remove($item['id']);
    verifyKey($a->all() === []);
    echo "Transfer key isolation and storage OK\n";
} finally {
    foreach (glob($base . '/keys/*') as $path) unlink($path);
    unlink($base . '/master');
    rmdir($base . '/keys');
    rmdir($base);
    rmdir(ROOT . '/config');
    rmdir(ROOT);
}
