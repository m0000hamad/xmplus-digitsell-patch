<?php
/**
 * Regression fixture for the ReserveJob / UserJob expiry race and the repair
 * migration. Everything runs in memory; no panel database is touched.
 */
namespace App\Library\Localization {
    class Localization { public function get($key) { return $key; } }
}
namespace App\Helpers {
    class Helpers { public function trafficConvert($bytes) { return (string) (int) $bytes; } }
}
namespace App\Http\Models {
    class Queue {
        public static $rows = [];
        public static function insert($row) { self::$rows[] = $row; }
    }
    class User { public static function getTableName() { return 'user'; } }
    class Order { public static function getTableName() { return 'orders'; } }
    class Currency { public static function getTableName() { return 'currency'; } }
}
namespace App\Provider {
    class ConfigProvider {
        public function get($name) {
            return $GLOBALS['raceSettings'][$name] ?? null;
        }
    }
}
namespace App\Patch {
    class EmailAction { public static function fields($url, $label) { return []; } }
}
namespace Illuminate\Database\Capsule {
    class FakeQuery {
        private $table;
        private $wheres = [];
        public function __construct($table) { $this->table = $table; }
        public function where($column, $operator = null, $value = null) {
            if (func_num_args() === 2) { $value = $operator; $operator = '='; }
            $this->wheres[] = ['column', $column, $operator, $value];
            return $this;
        }
        public function whereRaw($sql) {
            $this->wheres[] = ['raw', $sql];
            return $this;
        }
        public function update($data) {
            $count = 0;
            foreach (self::rows($this->table) as $index => $row) {
                if (!$this->matches($row)) { continue; }
                foreach ($data as $column => $value) {
                    Manager::$store[$this->table][$index]->$column = $value;
                }
                $count++;
            }
            return $count;
        }
        public function get() {
            if ($this->table === 'user' && Manager::$onUsersLoaded !== null) {
                $hook = Manager::$onUsersLoaded;
                Manager::$onUsersLoaded = null;
                $hook();
            }
            $rows = [];
            foreach (self::rows($this->table) as $row) {
                if ($this->matches($row)) { $rows[] = clone $row; }
            }
            return $rows;
        }
        public function first($columns = null) {
            foreach (self::rows($this->table) as $row) {
                if ($this->matches($row)) { return clone $row; }
            }
            return null;
        }
        public function updateOrInsert($keys, $values) {
            if (!isset(Manager::$store[$this->table])) { Manager::$store[$this->table] = []; }
            Manager::$store[$this->table][] = (object) array_merge($keys, $values);
            return true;
        }
        private static function rows($table) {
            return Manager::$store[$table] ?? [];
        }
        private function matches($row) {
            foreach ($this->wheres as $where) {
                if ($where[0] === 'raw') {
                    if ($where[1] === 'transfer_enable <= u + d' && !($row->transfer_enable <= $row->u + $row->d)) { return false; }
                    if ($where[1] === 'transfer_enable > u + d' && !($row->transfer_enable > $row->u + $row->d)) { return false; }
                    continue;
                }
                $actual = $row->{$where[1]} ?? null;
                $expected = $where[3];
                if ($where[2] === '=' && $actual != $expected && !($actual === null && $expected === null)) { return false; }
                if ($where[2] === '<' && !($actual !== null && strtotime((string) $actual) !== false && $actual < $expected && $actual !== '' && $actual !== null && strtotime((string) $actual) < strtotime((string) $expected))) { return false; }
                if ($where[2] === '>' && !($actual !== null && strtotime((string) $actual) !== false && $actual !== '' && strtotime((string) $actual) > strtotime((string) $expected))) { return false; }
            }
            return true;
        }
    }
    class Manager {
        public static $store = [];
        public static $onUsersLoaded = null;
        public static function table($name) { return new FakeQuery($name); }
    }
}
namespace {
    require __DIR__ . '/../patch/app/Jobs/UserJob.php';

    function check($condition, $label) {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
        echo 'PASS: ' . $label . "\n";
    }

    $GLOBALS['raceSettings'] = [
        'default_currency' => 'IRR',
        'enablenotifications' => '0',
        'maildriver' => '0',
        'appName' => 'test',
    ];

    $expired = (object) [
        'id' => 3175, 'username' => '005410', 'email' => 'user@example.invalid', 'telegram_id' => 0,
        'currency' => 'IRR', 'money' => 0, 'packageid' => 0, 'plan' => null,
        'transfer_enable' => 214748364, 'u' => 100, 'd' => 200, 'used' => 300, 'total_data_used' => 300,
        'expire_in' => '2026-12-08 23:35:45', 'data_expire_cron' => 0, 'data_used_cron' => 0,
        'notification' => '{}', 'status' => 1,
    ];

    // Race: UserJob reads the expired row, ReserveJob starts the new plan in
    // the same minute, then UserJob's stale loop reaches the account.
    \Illuminate\Database\Capsule\Manager::$store = ['user' => [$expired], 'orders' => []];
    \Illuminate\Database\Capsule\Manager::$onUsersLoaded = function () {
        $row = \Illuminate\Database\Capsule\Manager::$store['user'][0];
        $row->packageid = 3;
        $row->plan = 'month';
        $row->transfer_enable = 107374182400;
        $row->u = 0;
        $row->d = 0;
        $row->used = 0;
        $row->total_data_used = 0;
        $row->expire_in = '2027-01-07 23:36:07';
        $row->data_expire_cron = 0;
        $row->data_used_cron = 0;
    };
    (new \App\Jobs\UserJob)->dispatch();
    $row = \Illuminate\Database\Capsule\Manager::$store['user'][0];
    check($row->transfer_enable === 107374182400, 'stale expiry wipe cannot clear the freshly activated reservation quota');
    check($row->expire_in === '2027-01-07 23:36:07', 'new plan expiry survives the race');
    check(empty(\Illuminate\Database\Capsule\Manager::$store['timeplan_snapshot'] ?? []), 'no expiry snapshot is written for the skipped wipe');
    check((int) $row->data_used_cron === 0, 'fresh quota keeps data-used notification state clear');

    // Normal expiry still wipes and snapshots the old values.
    $expired->id = 42;
    $expired->expire_in = '2020-01-01 00:00:00';
    $expired->transfer_enable = 1234;
    $expired->packageid = 7;
    \Illuminate\Database\Capsule\Manager::$store = ['user' => [$expired], 'orders' => []];
    (new \App\Jobs\UserJob)->dispatch();
    $row = \Illuminate\Database\Capsule\Manager::$store['user'][0];
    check((int) $row->transfer_enable === 0 && (int) $row->u === 0 && (int) $row->d === 0, 'expired account is still wiped');
    check((int) $row->data_expire_cron === 1, 'expired account is flagged');
    check(count(\Illuminate\Database\Capsule\Manager::$store['timeplan_snapshot'] ?? []) === 1, 'expiry snapshot still records the old traffic');

    // Repair migration restores only the active reservation row wiped by the race.
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('CREATE TABLE user (id INTEGER PRIMARY KEY, packageid INTEGER, transfer_enable INTEGER, u INTEGER, d INTEGER, expire_in TEXT, data_used_cron INTEGER)');
    $db->exec('CREATE TABLE plan_reserve (id INTEGER PRIMARY KEY, userid INTEGER, planid INTEGER, bandwidth INTEGER, status INTEGER, expire_after TEXT)');
    $db->exec("INSERT INTO user VALUES (1, 3, 0, 916589567, 0, '2027-01-07 23:36:07', 1)");
    $db->exec("INSERT INTO user VALUES (2, 3, 0, 0, 0, '2027-01-08 00:00:00', 1)");
    $db->exec("INSERT INTO user VALUES (3, 3, 107374182400, 1, 1, '2027-01-07 23:36:07', 0)");
    $db->exec("INSERT INTO plan_reserve VALUES (1, 1, 3, 100, 2, '2027-01-07 23:36:07')");
    $db->exec("INSERT INTO plan_reserve VALUES (2, 2, 3, 100, 2, '2027-01-07 23:36:07')");
    $migration = require __DIR__ . '/../migrations/046_repair_reserve_quota.php';
    $migration($db);
    $fixed = $db->query('SELECT * FROM user WHERE id=1')->fetch();
    check((int) $fixed['transfer_enable'] === 107374182400, 'repair migration restores the reserved bandwidth');
    check((int) $fixed['u'] === 916589567 && (int) $fixed['data_used_cron'] === 0, 'repair keeps counted usage and clears the used flag');
    check((int) $db->query('SELECT transfer_enable FROM user WHERE id=2')->fetchColumn() === 0, 'repair ignores rows whose expiry does not match');
    check((int) $db->query('SELECT transfer_enable FROM user WHERE id=3')->fetchColumn() === 107374182400, 'repair leaves non-zero quotas alone');
}
