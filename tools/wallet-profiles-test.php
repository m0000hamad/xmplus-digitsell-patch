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
        public function pluck($value,$key) {
            $rows = $this->sql("SELECT $key,$value FROM $this->table")->fetchAll(\PDO::FETCH_KEY_PAIR);
            return new class($rows) {
                private $rows;
                public function __construct($rows) { $this->rows=$rows; }
                public function all() { return $this->rows; }
            };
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
CREATE TABLE settings(name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE servers(id INTEGER,server_group TEXT,status INTEGER,relay_type INTEGER,relayid INTEGER);
INSERT INTO servers VALUES(11,'2,5',1,0,0),(12,'3',1,0,0),(13,'3',0,0,0),(14,'4',1,0,0);
CREATE TABLE orders(userid INTEGER, status INTEGER, packagetype INTEGER, pay_date INTEGER, expire INTEGER);
INSERT INTO user VALUES(1,0,1,'2000-01-01',0,0,0,0);
INSERT INTO payg_wallet VALUES(1,'plan',0,1,100,0,0);");
$profiles = [['enabled'=>true,'servers'=>[11],'groups'=>[2]],['enabled'=>true,'servers'=>[12],'groups'=>[3]]];
$config = new class {
    public function get($key) {
        $q = DB::$db->prepare('SELECT value FROM settings WHERE name=?');
        $q->execute([$key]);
        return $q->fetchColumn();
    }
};
function settingFixture($key,$value) {
    global $db;
    $db->prepare('INSERT OR REPLACE INTO settings VALUES(?,?)')->execute([$key,$value]);
}
settingFixture('payg_group','3');
settingFixture('payg_allowed_groups','[2,3]');
settingFixture('sub_profiles',json_encode($profiles));
settingFixture('payg_enabled','1');
$job = new App\Jobs\PaygJob();
foreach (['servers'=>[], 'pendingNotices'=>[]] as $field=>$value) {
    $prop = new ReflectionProperty($job, $field);
    $prop->setAccessible(true);
    $prop->setValue($job, $value);
}
function tick() {
    global $db,$job;
    $prop = new ReflectionProperty($job,'settings');
    $prop->setAccessible(true);
    $prop->setValue($job,['payg_default_price'=>100]+$db->query('SELECT name,value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR));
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
function feed($group,$node) {
    global $db,$config;
    $builder = new class {
        public $sql = '';
        function where($fn) { $fn($this); $this->sql = '(' . $this->sql . ')'; }
        function whereIn($field,$groups) { $this->sql = $field.' IN ('.implode(',', $groups).')'; return $this; }
        function whereRaw($sql) { $this->sql .= ' AND '.$sql; }
        function orWhereRaw($sql) { $this->sql .= ' OR '.$sql; }
    };
    $server=$db->query('SELECT * FROM servers WHERE id='.(int)$node)->fetchObject();
    WalletProfiles::feed($builder,[$group],WalletProfiles::node($config,$server));
    return (bool) $db->query("SELECT id FROM user WHERE status=1 AND transfer_enable>u+d AND ($builder->sql)")->fetchColumn();
}
$all = [[11],[12],[11,12]];
$plan = [[11],[],[11]];
tick();
$second=[[],[12],[12]];
check(links()===$second && feed(3,12) && !feed(2,11) && !feed(0,14), 'first charge uses only default group');
settingFixture('payg_group','0');
check(links()===[[],[],[]] && !feed(3,12), 'zero default disables first-time use');
tick();
settingFixture('payg_group','2');
settingFixture('payg_allowed_groups','[3]');
tick();
check(links()===$plan && feed(2,11) && !feed(3,12), 'independent default takes effect without recharging');
check($db->query('SELECT transfer_enable FROM user')->fetchColumn()==1073741824, 'headroom follows configured price');
$profiles[0]['enabled']=false;
check(links()===[[],[],[]], 'disabled source removed from combined');
$profiles[0]['enabled']=true;
$now=time();
$db->exec("UPDATE user SET server_group=2, transfer_enable=9999, expire_in='".date('Y-m-d H:i:s',$now+100)."';
INSERT INTO orders VALUES(1,1,2,$now,$now+100);");
check(links()===$plan && feed(2,11) && !feed(3,12), 'paid order immediately restores package-only access before cron');
check(!$db->query('SELECT 1 FROM payg_wallet w WHERE '.WalletProfiles::PERIOD)->fetchColumn(), 'paid order excluded from wallet billing');
tick();
tick();
check(links()===$plan && $db->query('SELECT transfer_enable FROM user')->fetchColumn()==9999, 'last minutes of paid plan retain package quota');
$db->exec("UPDATE orders SET pay_date=pay_date-3600, expire=expire-3600; UPDATE user SET expire_in='2000-01-01'");
tick();
check(links()===$second && feed(3,12) && !feed(2,11), 'expiry replaces previous package group with the selected group');
settingFixture('payg_allowed_groups','[2,3]');
check(links()===$all && feed(2,11) && feed(3,12) && !feed(4,14), 'multi-select grants both sources and no unchecked server');
settingFixture('payg_allowed_groups','[]');
check(links()===$all && feed(2,11) && feed(3,12), 'empty list allows all configured groups');
settingFixture('payg_allowed_groups','[4]');
check(links()===[[],[],[]] && !feed(2,11) && !feed(3,12), 'unmatched groups fail closed even before cron');
tick();
settingFixture('payg_allowed_groups','[2,3]');
tick();
check(links()===$all, 're-selecting a valid group restores access without a new charge');
check(WalletProfiles::selections([['enabled'=>true,'groups'=>[2,3],'servers'=>[11,12,13]]],[3],[11=>'2',12=>'3,4'])===[[12]],'group matches link and server on the same slot');
$db->exec("UPDATE payg_wallet SET mode='plan'; UPDATE user SET transfer_enable=u+d");
tick();
check(links()===$all, 'exhausted data restores wallet despite future expiry');
check($db->query('SELECT server_group FROM user')->fetchColumn()==2 && $db->query('SELECT balance FROM payg_wallet')->fetchColumn()==100, 'no persistent group changes or activation fees');
$db->exec("UPDATE payg_wallet SET auto=0");
check(links()===[[],[],[]] && !feed(2,11), 'manual opt-out blocks wallet');
$db->exec("UPDATE payg_wallet SET auto=1,balance=0");
tick();
check(links()===[[],[],[]] && !feed(2,11), 'empty wallet has no access');
$db->exec("UPDATE payg_wallet SET balance=100");
tick();
check(links()===$all,'recharge reactivates empty wallet');
$db->exec("UPDATE user SET status=0");
check(links()===[[],[],[]] && !feed(2,11),'disabled user remains blocked');
}
