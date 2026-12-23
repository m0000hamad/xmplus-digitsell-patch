<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || getenv('GITHUB_ACTIONS')!=='true') exit(2);
$db=new PDO('mysql:host=127.0.0.1;dbname=digitsell_fixture','root','root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("SET time_zone='+03:30';
CREATE TABLE settings(name VARCHAR(64) PRIMARY KEY,value TEXT) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
INSERT INTO settings VALUES('patch_version','1.41.9');
CREATE TABLE coupon(id BIGINT PRIMARY KEY,code VARCHAR(64),status INT,start_date DATETIME,expire_date DATETIME) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO coupon VALUES(1,'welcome',1,'2026-12-01','2026-12-20'),(2,'public',1,'2026-12-01','2026-12-20');
CREATE TABLE patch_coupon_rules(coupon_id BIGINT PRIMARY KEY,fresh INT,unique_ip INT) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO patch_coupon_rules VALUES(1,1,0);
CREATE TABLE user(id BIGINT PRIMARY KEY,role INT,reg_date DATETIME,ref_by BIGINT) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
INSERT INTO user VALUES(1,0,'2026-11-01',0),(2,0,'2026-12-01',1),(3,0,'2026-12-01',1),(4,0,'2026-12-01',1),(5,0,'2026-12-01',1);
CREATE TABLE orders(id BIGINT PRIMARY KEY,userid BIGINT,coupon VARCHAR(64),status INT,packagetype INT,pay_date BIGINT,discount INT,total_amount INT,gateway_fee INT) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
INSERT INTO orders VALUES(9,4,'',0,2,0,0,10,0);");
foreach (['043_coupon_guard','044_campaign_referral'] as $file) (require __DIR__.'/../migrations/'.$file.'.php')($db);
try { $db->exec('UPDATE orders SET status=-2 WHERE id=9'); throw new Exception('mixed collation not reproduced'); }
catch (PDOException $e) { if (strpos($e->getMessage(),'1267')===false) throw $e; }
(require __DIR__.'/../migrations/045_order_trigger_collation.php')($db);
(require __DIR__.'/../migrations/047_referral_public_discount.php')($db);
(require __DIR__.'/../migrations/048_coupon_audience.php')($db);
if ($db->query("SHOW COLUMNS FROM patch_coupon_rules LIKE 'audience'")->fetchColumn() === false) throw new Exception('audience column');
$db->exec("UPDATE orders SET status=-2 WHERE id=9; DELETE FROM orders WHERE id=9");
$db->exec("INSERT INTO patch_referral_period(coupon_id,starts,ends,bps) VALUES(1,1,9999999999,1250),(2,1,9999999999,7000);
INSERT INTO orders VALUES(1,2,'welcome',0,2,0,20,84,4);
UPDATE orders SET status=1,pay_date=UNIX_TIMESTAMP('2026-12-01') WHERE id=1;
UPDATE orders SET status=1 WHERE id=1;
INSERT INTO orders VALUES(2,3,'welcome',1,2,UNIX_TIMESTAMP('2026-12-20'),20,84,4);
INSERT INTO orders VALUES(3,4,'welcome',1,2,UNIX_TIMESTAMP('2026-12-19 23:59:59'),20,84,4);
INSERT INTO orders VALUES(5,5,'public',1,2,UNIX_TIMESTAMP('2026-12-19 12:00:00'),30,100,0);");
if ($db->query('SELECT GROUP_CONCAT(orderid ORDER BY orderid) FROM patch_referral_payment')->fetchColumn()!=='1,3,5'
    || (float)$db->query('SELECT SUM(amount) FROM patch_referral_payment WHERE orderid IN (1,3)')->fetchColumn()!==20.0
    || (float)$db->query('SELECT amount FROM patch_referral_payment WHERE orderid=5')->fetchColumn()!==0.7) throw new Exception('payment boundary');
try { $db->exec("INSERT INTO orders VALUES(4,2,'welcome',0,2,0,20,84,4)"); throw new Exception('duplicate'); }
catch(PDOException $e) { if ($e->getCode()!=='45000') throw $e; }
echo "MySQL checks passed\n";
