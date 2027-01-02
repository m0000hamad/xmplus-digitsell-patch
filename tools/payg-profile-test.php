<?php
$db = new PDO('sqlite::memory:');
function db() { global $db; return $db; }
function setting($key, $fallback) {
    return ['server_profile_billing_25'=>'{"enabled":true,"ports":{"1":443,"2":8443},"rates":{"1":1,"2":4}}',
        'server_profile_names_25'=>'{"1":"Direct","2":"Tunnel"}', 'payg_default_price'=>'340000'][$key] ?? $fallback;
}
function fail($message) { throw new Exception($message); }
try { require __DIR__.'/../patch/app/Patch/Payg.php'; }
catch (Exception $e) { if ($e->getMessage() !== 'unknown wallet action') throw $e; }
$db->exec("CREATE TABLE servers(id,name,status,alive,heartbeat,sort);
INSERT INTO servers VALUES(25,'S4',1,1,0,1),(58,'S2',1,1,0,2);
CREATE TABLE payg_rate(serverid,price);
INSERT INTO payg_rate VALUES(25,200000);
CREATE TABLE trafficlog(userid,serverid,payg_profile,u,d,datetime INTEGER);
INSERT INTO trafficlog VALUES(1,25,1,100,150,5),(1,25,2,400,600,5);
CREATE TABLE orders(userid,status,packagetype,pay_date);
CREATE TABLE payg_wallet(userid,mode,since);
INSERT INTO payg_wallet VALUES(1,'balance',0)");
foreach ([null,0,600000] as $price) {
    if ($price !== null) $db->exec("DELETE FROM payg_rate WHERE serverid=1000025; INSERT INTO payg_rate VALUES(1000025,$price)");
    $list = paygServers();
    if (array_column($list,'id') !== [25,1000025,58] || $list[1]['price'] != ($price ?? 200000)
        || $list[1]['custom'] !== ($price !== null) || $list[0]['price'] != 200000
        || strpos($list[1]['name'],'Tunnel') === false) throw new Exception('profile rate mismatch');
}
require_once __DIR__.'/../patch/app/Patch/WalletProfiles.php';
$q=$db->prepare(WalletProfiles::usageSql());
$q->execute([0,10]);
if (array_column($q->fetchAll(),'bytes','billing_id') != [25=>250,1000025=>1000]) throw new Exception('usage mismatch');
$db->exec("INSERT INTO orders VALUES(1,1,2,4)");
$q->execute([0,10]);
if ($q->fetchAll()) throw new Exception('paid subscription usage reached wallet');
echo "PASS profile rates and usage\n";
