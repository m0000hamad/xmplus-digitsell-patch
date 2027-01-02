<?php
require __DIR__ . '/../patch/app/Patch/ServerProfileCards.php';
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); echo "PASS $message\n"; }
$cards = [['id'=>11,'name'=>'Native <name>','server'=>'Vless','online'=>1,'info'=>'DE',
    'link'=>'vless://fixture@native.invalid:443?security=tls&sni=tls.invalid&type=ws&path=%2Fsocket#Native'],
    ['id'=>12,'name'=>'Unmapped','link'=>'trojan://fixture@other.invalid:443#Other']];
$a = ['enabled'=>true,'groups'=>[2],'servers'=>[11,99]];
$settings = ['sub_profiles'=>json_encode([$a,$a]),
    'server_profile_billing_11'=>'{"enabled":true,"ports":{"1":2052,"2":2053}}',
    'server_profile_domains_11'=>'{"1":"first.invalid","2":"second.invalid"}',
    'server_profile_names_11'=>'{"1":"First <name>","2":"Second"}'];
$rows = ServerProfileCards::expand($cards, $settings, ['server_group'=>2]);
check(count($rows) === 2, 'only selected servers appear');
check($rows[0]['link'] === 'vless://fixture@first.invalid:2052?security=tls&sni=tls.invalid&type=ws&path=%2Fsocket#' . rawurlencode('Native <name>'), 'first card preserves native credentials and transport');
check($rows[1]['link'] === 'vless://fixture@second.invalid:2053?security=tls&sni=tls.invalid&type=ws&path=%2Fsocket#Native%20%3Cname%3E', 'second card keeps the native label and its own endpoint');
check(array_column($rows, 'id') === [11,11] && $rows[1]['online'] === 1, 'metadata retained and unchecked server excluded');
check(ServerProfileCards::expand($cards,$settings,['server_group'=>4]) === [], 'other group gets no cards');
$settings['sub_profiles'] = json_encode([$a, ['enabled'=>false]+$a]);
check(count(ServerProfileCards::expand($cards,$settings,['server_group'=>2])) === 1, 'disabled second profile excluded');
$settings['sub_profiles'] = json_encode([['enabled'=>false]+$a,$a]);
check(strpos(ServerProfileCards::expand($cards,$settings,['server_group'=>2])[0]['link'],'second.invalid:2053') !== false, 'source slot preserved when first profile is disabled');
$settings['server_profile_billing_11'] = '{"enabled":false}';
$single = ServerProfileCards::expand($cards,$settings,['server_group'=>2]);
check(count($single)===1 && strpos($single[0]['link'],'second.invalid:443?')!==false,'domain override works without split billing');
check(ServerProfileCards::expand($cards,[],['server_group'=>2])===$cards,'unconfigured site retains native list');
$settings['sub_profiles']=json_encode([$a, ['enabled'=>true,'groups'=>[3],'servers'=>[12]]]);
check(array_column(ServerProfileCards::expand($cards,$settings,['wallet'=>true,'server_group'=>0,'wallet_slots'=>[[11],[12]]]),'id')===[11,12],'wallet sees selected servers across groups');
check(array_column(ServerProfileCards::expand($cards,$settings,['wallet'=>true,'wallet_slots'=>[1=>[12]]]),'id')===[12],'wallet permission for source two cannot expose source one');
check(array_column(ServerProfileCards::expand($cards,$settings,['server_group'=>3]),'id')===[12],'package returns to its own group');
check(ServerProfileCards::expand($cards,$settings,['blocked'=>true])===[],'inactive wallet receives no native fallback');
$settings['sub_profiles']=json_encode([$a,$a]);
unset($settings['server_profile_domains_11']);
check(count(ServerProfileCards::expand($cards,$settings,['wallet'=>true,'wallet_slots'=>[[11],[11]]]))===1,'identical source configs collapse');
$settings['server_profile_billing_11']='{"enabled":true,"ports":{"1":0,"2":70000}}';
check(!ServerProfileCards::expand($cards,$settings,['wallet'=>true,'wallet_slots'=>[[11],[11]]]),'invalid selected ports never expose a native port');
$vmess = ['add'=>'native.invalid','port'=>'443','ps'=>'Native','id'=>'fixture','net'=>'ws','host'=>'ws.invalid','path'=>'/socket','tls'=>'tls','sni'=>'tls.invalid'];
$link = ServerProfileCards::link('vmess://'.base64_encode(json_encode($vmess)), 'second.invalid',2053,'Second');
$actual = json_decode(base64_decode(substr($link,8)),true);
check($actual === array_replace($vmess,['add'=>'second.invalid','port'=>2053,'ps'=>'Second']), 'VMess JSON updates endpoint and label only');
foreach (['trojan://fixture@[2001:db8::1]:443?security=tls&sni=native.invalid#Old',
          'ss://'.base64_encode('aes-256-gcm:fixture').'@native.invalid:443/?plugin=obfs-local%3Bobfs%3Dhttp#Old'] as $link) {
    $updated = ServerProfileCards::link($link,'2001:db8::2',2053,'New');
    check(strpos($updated,'@[2001:db8::2]:2053') !== false && substr($updated,-4) === '#New', 'URI endpoint supports IPv6 and new label');
    check(strpos($updated,substr($link,strpos($link,'?'),strpos($link,'#')-strpos($link,'?'))) !== false, 'native TLS/plugin query retained');
}
$legacy = 'ss://'.base64_encode('aes-256-gcm:fixture@native.invalid:443').'#Old';
$updated = ServerProfileCards::link($legacy,'second.invalid',2053,'New');
check(base64_decode(explode('#',substr($updated,5))[0]) === 'aes-256-gcm:fixture@second.invalid:2053', 'legacy Shadowsocks retains credentials');
check(ServerProfileCards::link('unknown://native.invalid:443','',2053,'New') === null, 'unknown formats are not mislabeled as a new config');

// Optional local Smarty installation: render the real page with layout includes stubbed.
if (isset($argv[1])) {
    require $argv[1];
    $smarty = new Smarty;
    $smarty->setTemplateDir(__DIR__.'/../patch/view');
    $compile = sys_get_temp_dir() . '/digitsell-cards-smarty-' . getmypid();
    mkdir($compile);
    $smarty->setCompileDir($compile);
    $smarty->assign('user', new class($rows) {
        private $rows;
        public function __construct($rows) { $this->rows = $rows; }
        public function serverProfileCards($servers) { return $this->rows; }
    });
    $smarty->assign('servers', $cards);
    $smarty->assign('translate', new class { public function get($key) { return $key; } });
    $template = file_get_contents(__DIR__ . '/../patch/view/user/server/server.tpl');
    $template = preg_replace('~\{include file=\x27user/layout/(header|footer)\.tpl\x27\}~', '', $template);
    $html = $smarty->fetch('string:' . $template);
    check(substr_count($html, 'srv-qr-open"') === 2, 'real Smarty page renders one QR action for each expanded card');
    check(strpos($html, 'Native &lt;name&gt; (2052)') !== false && strpos($html,'Native <name>') === false, 'profile card names are escaped');
    foreach ([$rows[0]['link'],$rows[1]['link']] as $link) {
        check(substr_count($html, htmlspecialchars($link, ENT_QUOTES, 'UTF-8')) === 2, 'QR and copy buttons use the same independent config');
    }
    foreach (glob($compile . '/*') as $file) unlink($file);
    rmdir($compile);
}
