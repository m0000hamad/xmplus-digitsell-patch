<?php
declare(strict_types=1);

use App\Patch\CouponGuard;
use App\Patch\CouponCampaigns;

require __DIR__.'/../patch/app/Patch/CouponGuard.php';
require __DIR__.'/../patch/app/Patch/CouponCampaigns.php';

function verifyGuard($ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$c=['enabled'=>true,'start'=>100,'end'=>200];
$e=['enabled'=>true,'notify'=>true,'referral'=>12.5];
verifyGuard(!CouponCampaigns::announcement($e,$c,99),'before');
verifyGuard(CouponCampaigns::announcement($e,$c,100)==='start','start');
$e+=['sent'=>100,'announced_rate'=>12.5,'announced_end'=>200];
verifyGuard(!CouponCampaigns::announcement($e,$c,199),'no duplicate');
verifyGuard(CouponCampaigns::announcement($e,$c,200)==='end','exclusive end');
$e['ended']=100;
verifyGuard(!CouponCampaigns::announcement($e,$c,201),'ended once');
$zero=['enabled'=>true,'notify'=>true,'referral'=>0,'sent'=>100,'announced_rate'=>0,'announced_end'=>200,'ended'=>null];
verifyGuard(CouponCampaigns::announcement($zero,$c,200)==='end','zero rate end');
$legacy=['enabled'=>true,'notify'=>true,'sent'=>100,'ended'=>null];
verifyGuard(!CouponCampaigns::announcement($legacy,$c,200),'legacy without announcement state');
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE user(id INTEGER PRIMARY KEY, role INT, telegram_id INT, reg_date TEXT);
INSERT INTO user VALUES(1,0,0,'2020'),(2,0,0,'2026'),(3,0,0,'2026'),(4,1,0,'2026');
CREATE TABLE coupon(id INT,code TEXT,start_date TEXT,expire_date TEXT,status INT);
INSERT INTO coupon VALUES(1,'gift','2020','2099',1),(2,'ordinary','2020','2099',1);
CREATE TABLE patch_coupon_rules(coupon_id INT,fresh INT);
INSERT INTO patch_coupon_rules VALUES(1,1);
CREATE TABLE orders(userid INT,status INT,packagetype INT);
CREATE TABLE patch_cg_browser(uid INT,digest TEXT,touched INT);
INSERT INTO patch_cg_browser VALUES(1,'same',strftime('%s','now'));
CREATE TABLE patch_cg_member(uid INTEGER PRIMARY KEY,family INT,stage INT DEFAULT 0,notice INT DEFAULT 0,seen INT DEFAULT 0);
CREATE TABLE patch_cg_case(id INTEGER PRIMARY KEY,uid INT,prior_uid INT,coupon_id INT,evidence TEXT,
 created INT,outcome TEXT DEFAULT 'pending',reviewer INT,decided INT,final_by INT,final_at INT);");
$g=new CouponGuard($db);
verifyGuard(!$g->check(2,'ordinary','same'),'ordinary unaffected');
verifyGuard(!$g->check(2,'gift','different'),'new');
verifyGuard($g->check(2,'gift','same') && $g->check(2,'gift','same'),'pending');
verifyGuard($db->query('SELECT COUNT(*) FROM patch_cg_case')->fetchColumn()==1,'dedup');
$g->decide(1,'warn',4);
verifyGuard($g->notice(1) && $g->notice(2),'both warned');
$g->check(2,'gift','same');
verifyGuard($db->query('SELECT COUNT(*) FROM patch_cg_case')->fetchColumn()==1,'no unseen escalation');
$g->acknowledge(2,1);
$db->exec('UPDATE patch_cg_member SET seen=seen-70 WHERE seen>0');
$g->check(3,'gift','same');
try { $g->decide(2,'ban',4); throw new Exception('early ban'); } catch (RuntimeException $ignored) {}
$g->decide(2,'hold',4);
verifyGuard($db->query('SELECT COUNT(*) FROM patch_cg_member WHERE stage=2')->fetchColumn()==3,'group held');
$g->decide(2,'ban',4);
verifyGuard($db->query('SELECT COUNT(*) FROM patch_cg_member WHERE stage=3')->fetchColumn()==3,'confirmed');
$g->decide(2,'pardon',4);
verifyGuard(!$g->notice(1) && !$g->check(3,'gift','same'),'pardon');
echo "Guard and announcement checks passed\n";
