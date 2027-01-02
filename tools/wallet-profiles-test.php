<?php
/** Offline database test for a first charge, a purchase and both plan end conditions. */
namespace Illuminate\Database\Capsule {
    final class Manager {
        public static $db;
        public static function table($table) { return new Query($table); }
        public static function statement($sql, $args) { self::$db->prepare($sql)->execute($args); }
    }
    class Query {
        private $table, $args = [], $conditions = [];
        public function __construct($table) { $this->table = $table; }
        public function where($field, $op, $value = null) {
            if (func_num_args() === 2) { $value = $op; $op = '='; }
            $this->conditions[] = "$field $op ?";
            $this->args[] = $value;
            return $this;
        }
        private function sql($prefix, $values = []) {
            $q = Manager::$db->prepare($prefix . ' WHERE ' . implode(' AND ', $this->conditions));
            $q->execute(array_merge($values, $this->args));
            return $q;
        }
        public function exists() { return (bool) $this->sql("SELECT 1 FROM $this->table")->fetchColumn(); }
        public function update($data) {
            $set = implode(',', array_map(static function ($key) {return "$key=?";}, array_keys($data)));
            $this->sql("UPDATE $this->table SET $set", array_values($data));
        }
    }
}
namespace {
use Illuminate\Database\Capsule\Manager as DB;
require __DIR__.'/../patch/app/Jobs/PaygJob.php';
function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
$db = DB::$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE user(id INTEGER, server_group INTEGER, status INTEGER, expire_in TEXT,
    transfer_enable INTEGER, u INTEGER, d INTEGER, iplimit INTEGER);
CREATE TABLE payg_wallet(userid INTEGER, mode TEXT, since INTEGER, auto INTEGER, balance INTEGER, last_used INTEGER, updated INTEGER);
CREATE TABLE orders(userid INTEGER, status INTEGER, packagetype INTEGER, pay_date INTEGER, expire INTEGER);
INSERT INTO user VALUES(1,0,1,'2000-01-01',0,0,0,0);
INSERT INTO payg_wallet VALUES(1,'plan',0,1,100,0,0);");
$profiles = [['enabled'=>true,'servers'=>[11],'groups'=>[2]],['enabled'=>true,'servers'=>[12],'groups'=>[3]]];
$job = new App\Jobs\PaygJob();
foreach (['settings'=>['sub_profiles'=>json_encode($profiles),'payg_default_price'=>100], 'servers'=>[], 'pendingNotices'=>[]] as $field=>$value) {
    $prop = new ReflectionProperty($job, $field);
    $prop->setAccessible(true);
    $prop->setValue($job, $value);
}
function tick() {
    global $db,$job;
    $row = $db->query('SELECT w.*, u.*, u.u AS used_up, u.d AS used_down, EXISTS(SELECT 1 FROM orders) AS had_plan
        FROM user u JOIN payg_wallet w ON w.userid=u.id')->fetchObject();
    $step = new ReflectionMethod($job,'step');
    $step->setAccessible(true);
    $step->invoke($job,$row);
}
function links() {
    global $db,$profiles;
    $user = WalletProfiles::account($db,1,0,true);
    $result = [];
    foreach (['1','2','3'] as $slot) $result[] = SubscriptionProfiles::resolve($profiles,$slot,$user,['enabled'=>true])['servers'] ?? [];
    return $result;
}
function feed($group,$selected) {
    global $db;
    $builder = new class {
        public $sql = '';
        function where($fn) { $fn($this); $this->sql = '(' . $this->sql . ')'; }
        function whereIn($field,$groups) { $this->sql = $field.' IN ('.implode(',', $groups).')'; return $this; }
        function whereRaw($sql) { $this->sql .= ' AND '.$sql; }
        function orWhereRaw($sql) { $this->sql .= ' OR '.$sql; }
    };
    WalletProfiles::feed($builder,[$group],$selected);
    return (bool) $db->query("SELECT id FROM user WHERE status=1 AND transfer_enable>u+d AND ($builder->sql)")->fetchColumn();
}
$all = [[11],[12],[11,12]];
$plan = [[11],[],[11]];
tick();
check(links()===$all && feed(99,true) && !feed(0,false), 'first funded user without group gets all enabled profiles and selected nodes only');
check($db->query('SELECT transfer_enable FROM user')->fetchColumn()==1073741824, 'headroom follows configured price');
$profiles[1]['enabled']=false;
check(links()===$plan, 'disabled source removed from combined');
$profiles[1]['enabled']=true;
$now=time();
$db->exec("UPDATE user SET server_group=2, transfer_enable=9999, expire_in='".date('Y-m-d H:i:s',$now+100)."';
INSERT INTO orders VALUES(1,1,2,$now,$now+100);");
check(links()===$plan && feed(2,true) && !feed(3,true), 'paid order immediately restores package-only access before cron');
check(!$db->query('SELECT 1 FROM payg_wallet w WHERE '.WalletProfiles::PERIOD)->fetchColumn(), 'paid order excluded from wallet billing');
tick();
tick();
check(links()===$plan && $db->query('SELECT transfer_enable FROM user')->fetchColumn()==9999, 'last minutes of paid plan retain package quota');
$db->exec("UPDATE orders SET pay_date=pay_date-3600, expire=expire-3600; UPDATE user SET expire_in='2000-01-01'");
tick();
check(links()===$all && feed(3,true), 'expiry restores both sources');
$db->exec("UPDATE payg_wallet SET mode='plan'; UPDATE user SET transfer_enable=u+d");
tick();
check(links()===$all, 'exhausted data restores wallet despite future expiry');
check($db->query('SELECT server_group FROM user')->fetchColumn()==2 && $db->query('SELECT balance FROM payg_wallet')->fetchColumn()==100, 'no persistent group changes or activation fees');
$db->exec("UPDATE payg_wallet SET auto=0");
check(links()===[[],[],[]] && !feed(2,true), 'manual opt-out blocks wallet');
$db->exec("UPDATE payg_wallet SET auto=1,balance=0");
tick();
check(links()===[[],[],[]] && !feed(2,true), 'empty wallet has no access');
$db->exec("UPDATE payg_wallet SET balance=100");
tick();
check(links()===$all,'recharge reactivates empty wallet');
$db->exec("UPDATE user SET status=0");
check(links()===[[],[],[]] && !feed(2,true),'disabled user remains blocked');
}
