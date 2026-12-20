<?php
declare(strict_types=1);
require __DIR__.'/online-snapshot-test.php';
require_once __DIR__.'/../patch/app/Patch/NodeTransition.php';
$db->exec("CREATE TABLE node_transition(protocol TEXT,node_id INTEGER,source_ip TEXT,target_ip TEXT,group_id TEXT,state TEXT);
 INSERT INTO node_transition VALUES ('xray',58,'192.0.2.1','192.0.2.2','demo','{}'), ('openvpn',9,'192.0.2.1','192.0.2.2','demo','{}');");
$_SERVER['REMOTE_ADDR']='192.0.2.1';
nodeOnlineSnapshot($db,58,[$online[0]],2000,[$profiles[0]],true);
$_SERVER['REMOTE_ADDR']='192.0.2.2';
nodeOnlineSnapshot($db,58,[$online[2]],2005,[$profiles[3]],true);
onlineCheck((int)$db->query('SELECT COUNT(*) FROM online_ip WHERE serverid=58')->fetchColumn()===2,'overlap membership lost');
onlineCheck(array_map('intval',$db->query('SELECT profile1,profile2 FROM node_profile_online WHERE serverid=58')->fetch(PDO::FETCH_NUM))===[1,1],'profile lost');
nodeOnlineSnapshot($db,58,[],2006,[],true);
onlineCheck((int)$db->query('SELECT COUNT(*) FROM online_ip WHERE serverid=58')->fetchColumn()===1,'empty destination cleared source');
nodeOnlineSnapshot($db,58,[],2100,[],true);
onlineCheck((int)$db->query('SELECT COUNT(*) FROM online_ip WHERE serverid=58')->fetchColumn()===0,'stale source retained');
$body=['sessions'=>[['sid'=>'m-demo']]];
transitionOpenVpn($db,9,2200,$body,1,['tcp'=>1,'udp'=>1]);
$_SERVER['REMOTE_ADDR']='192.0.2.1';
onlineCheck(transitionOpenVpn($db,9,2201,$body,1,['tcp'=>1,'udp'=>1])===2,'missing sessions');
foreach (['xray','openvpn'] as $protocol) {
    $s=['boot'=>100,'confirmed'=>150,'quiet'=>200,'ttl'=>300];
    foreach (['old','new'] as $role) $s[$role]=['healthy'=>true,'count'=>0,'at'=>90000,'since'=>100,'used'=>500];
    onlineCheck(transitionReady($s,$protocol,90000),'valid shutdown refused');
    foreach (['busy','stale','unknown','unused','ttl','outage','early','unconfirmed','boot'] as $reason) {
        $x=$s;
        switch ($reason) {
            case 'busy': $x['old']['count']=1; break;
            case 'stale': $x['old']['at']=89000; break;
            case 'unknown': $x['unknown']=80000; break;
            case 'unused': $x['new']['used']=0; break;
            case 'ttl': $x['ttl']=90000; break;
            case 'outage': $x['new']['healthy']=false; break;
            case 'early': $x['quiet']=89800; break;
            case 'unconfirmed': unset($x['confirmed']); break;
            case 'boot': unset($x['boot']); break;
        }
        onlineCheck(!transitionReady($x,$protocol,90000),'unsafe approval '.$reason);
    }
    $boundary=$s;
    $boundary['quiet']=89700;
    onlineCheck(transitionReady($boundary,$protocol,90000),'five-minute boundary refused');
    $boundary['quiet']++;
    onlineCheck(!transitionReady($boundary,$protocol,90000),'early approval');
    transitionSample($s,'old',$protocol,90010,1,true,true);
    transitionSample($s,'old',$protocol,90020,0,true,false);
    onlineCheck(!transitionReady($s,$protocol,90020),'reconnection did not reset clock');
}
echo "PASS simultaneous reporters, profiles, expired data and shutdown interlocks\n";
