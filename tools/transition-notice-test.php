<?php
declare(strict_types=1);
require __DIR__.'/node-transition-test.php';
require_once __DIR__.'/../patch/app/Patch/TransitionNotice.php';
$now=50000;
$db->exec("CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT)");
$db->exec("INSERT INTO settings VALUES ('transition_notice_test','50100')");
onlineCheck(transitionNotices($db,$now)[0]['key']==='test-50100','missing test notice');
onlineCheck(transitionNotices($db,50100)===[],'test notice should expire');
$db->exec("DELETE FROM settings");
$s=['boot'=>1000,'confirmed'=>2000,'quiet'=>41000,'ttl'=>300,'approved'=>$now,
    'old'=>['count'=>0,'at'=>$now,'since'=>100,'healthy'=>true],
    'new'=>['count'=>2,'at'=>$now,'since'=>500,'healthy'=>true,'used'=>45000]];
$put=$db->prepare('UPDATE node_transition SET state=? WHERE protocol=?');
foreach (['xray','openvpn'] as $protocol) $put->execute([json_encode($s),$protocol]);
$group=static function()use($db){return transitionNoticeGroups($db)['demo'];};
onlineCheck(count(transitionNotices($db,$now))===1,'group must produce one notice');
foreach(['unconfirmed','busy','stale','no approval','dns wait','never tested'] as $why){
    $x=$s;
    if($why==='unconfirmed')unset($x['confirmed']);
    if($why==='busy')$x['old']['count']=1;
    if($why==='stale')$x['new']['at']-=200;
    if($why==='no approval')unset($x['approved']);
    if($why==='dns wait')$x['quiet']=$now-299;
    if($why==='never tested')$x['new']['used']=0;
    $put->execute([json_encode($x),'openvpn']);
    onlineCheck(!transitionNotices($db,$now),'invalid shutdown message '.$why);
    transitionDeliver($db,$group(),$now,static function(){throw new Exception('premature send');});
}
$put->execute([json_encode($s),'openvpn']);
$calls=0;
$mock=static function($pdo,$text)use(&$calls){
    onlineCheck(strpos($text,'192.0.2.1')!==false && strpos($text,'192.0.2.2')!==false && strpos($text,'Xray')!==false && strpos($text,'OpenVPN')!==false,'ambiguous message');
    return ++$calls>1;
};
onlineCheck(!transitionDeliver($db,$group(),$now,$mock),'failed Telegram attempt marked successful');
onlineCheck(transitionDeliver($db,$group(),$now,$mock),'retry failed');
transitionDeliver($db,$group(),$now,$mock);
onlineCheck($calls===2 && count(transitionNotices($db,$now))===1,'duplicate sent or web notice lost');
$s['old']['count']=1;
$put->execute([json_encode($s),'xray']);
onlineCheck(transitionNotices($db,$now)===[],'retained unsafe banner');
echo "PASS group notification, early blocks, retry, deduplication and web withdrawal\n";
