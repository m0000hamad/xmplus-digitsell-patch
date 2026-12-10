<?php
declare(strict_types=1);

use App\Patch\Tehran;
use App\Patch\TehranHost;

define('INVOICE_TEST', true);
require __DIR__ . '/../patch/app/Patch/Invoice.php';
require __DIR__ . '/../patch/app/Patch/TehranHost.php';

function same($actual, $expected): void {
    if ($actual !== $expected) throw new RuntimeException(var_export([$actual, $expected], true));
}
date_default_timezone_set('America/Toronto');
$_ENV['timeZone'] = 'UTC';
Tehran::apply();
same($_ENV['timeZone'], 'Asia/Tehran');
same(date_default_timezone_get(), 'Asia/Tehran');
$stamp = strtotime('2026-03-20T20:30:00Z');
same(Tehran::display($stamp - 1, 'precise'), '۲۹ اسفند ۱۴۰۴ ساعت ۲۳:۵۹:۵۹');
same(Tehran::display($stamp), '۱ فروردین ۱۴۰۵ ساعت ۰۰:۰۰');
same(Tehran::display('2025-03-20', 'short'), '۱۴۰۳/۱۲/۳۰');
same(Tehran::display('2026-02-29'), '—');
same(Tehran::display(0), '—');
same(Tehran::paymentTime('bank note'), 'bank note');
same(Tehran::paymentTime('2026-12-10 07:33:44'), '۱۹ آذر ۱۴۰۵ ساعت ۰۷:۳۳:۴۴');
[$since, $months] = Tehran::yearUsage([
    '2025-04-20'=>['u'=>150,'d'=>100], '2025-04-21'=>['u'=>2,'d'=>1],
    '2026-03-20'=>['u'=>4,'d'=>8], '2026-03-21'=>['u'=>1,'d'=>1],
], $stamp);
same($since, '2025-04-21');
same(count($months), 12);
same($months['اردیبهشت ۱۴۰۴']['u'], 2);
same($months['اسفند ۱۴۰۴']['d'], 8);
same($months['فروردین ۱۴۰۵']['d'], 1);
if (!TehranHost::current()) {
    same(TehranHost::report('120:verified', 170), 'verified');
    same(TehranHost::report('120:verified', 301), 'unknown');
}
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
    return $pdo;
}
Tehran::database(db());
db()->exec("CREATE TABLE user (id INT, username TEXT);
    CREATE TABLE patch_invoice (id INT,userid INT,orderid INT,created INT,canceled INT,request_key TEXT);
    CREATE TABLE orders(id INT,status INT,order_id INT,pay_date INT,total_amount INT);
    INSERT INTO user VALUES (1,'sample'), (2,'other');
    INSERT INTO orders VALUES(7,1,987,$stamp,500),(8,0,988,0,100);
    INSERT INTO patch_invoice VALUES(1,1,7,$stamp-1,0,'key'), (2,1,8,$stamp,0,'key'), (3,2,NULL,$stamp,1,'key');");
$rows = invoiceRows(1,false);
same(count($rows),2);
same($rows[0]['paid_text'],'');
same($rows[1]['issued_text'],'۲۹ اسفند ۱۴۰۴ ساعت ۲۳:۵۹:۵۹');
same($rows[1]['paid_text'],'۱ فروردین ۱۴۰۵ ساعت ۰۰:۰۰:۰۰');
same($rows[1]['payable'],500);
same(isset($rows[1]['request_key']),false);
same(invoiceRows(0,true)[0]['status'],'canceled');
same((int) db()->query('SELECT pay_date FROM orders WHERE id=7')->fetchColumn(), $stamp);
echo "PASS Tehran restore, Nowruz, leap day, usage months and admin/customer invoices\n";
