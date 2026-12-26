<?php
/**
 * Regression fixture for the traffic-used-up reservation choice and manual
 * activation. Runs entirely in memory; no panel database is touched.
 */
namespace App\Http\Models {
    class Package {
        const RESERVE_MARKER = '"planreserve"';
        public static function jalaliText($stamp) { return date('Y-m-d', (int) $stamp); }
        public static function decodeReserveMeta($note) { return null; }
    }
    class Queue {
        public static $rows = [];
        public static function insert($row) { self::$rows[] = $row; }
    }
}
namespace Illuminate\Database\Capsule {
    class FakeQuery {
        private $table;
        private $wheres = [];
        private $joinedUser = false;
        public function __construct($table) { $this->table = $table; }
        public function where($column, $operator = null, $value = null) {
            if (func_num_args() === 2) { $value = $operator; $operator = '='; }
            $column = strpos($column, '.') !== false ? substr($column, strrpos($column, '.') + 1) : $column;
            $this->wheres[] = ['column', $column, $operator, $value];
            return $this;
        }
        public function whereIn($column, $values) {
            $column = strpos($column, '.') !== false ? substr($column, strrpos($column, '.') + 1) : $column;
            $this->wheres[] = ['in', $column, $values];
            return $this;
        }
        public function join($table, $first, $operator = null, $second = null) {
            if ($table === 'user') { $this->joinedUser = true; }
            return $this;
        }
        public function select() { return $this; }
        public function orderBy() { return $this; }
        public function limit() { return $this; }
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
            $rows = [];
            foreach (self::rows($this->table) as $row) {
                if (!$this->matches($row)) { continue; }
                $copy = clone $row;
                if ($this->table === 'plan_reserve' && $this->joinedUser) {
                    $user = null;
                    foreach (self::rows('user') as $candidate) {
                        if ((int) $candidate->id === (int) $row->userid) { $user = $candidate; break; }
                    }
                    if (!$user) { continue; }
                    $copy->user_expire = $user->expire_in;
                    $copy->user_transfer = $user->transfer_enable;
                    $copy->user_u = $user->u;
                    $copy->user_d = $user->d;
                    $copy->user_packageid = $user->packageid;
                }
                $rows[] = $copy;
            }
            return $rows;
        }
        public function first($columns = null) {
            foreach (self::rows($this->table) as $row) {
                if ($this->matches($row)) { return clone $row; }
            }
            return null;
        }
        public function exists() {
            foreach (self::rows($this->table) as $row) {
                if ($this->matches($row)) { return true; }
            }
            return false;
        }
        public function value($column) {
            $row = $this->first();
            return $row ? $row->$column : null;
        }
        public function insertOrIgnore($data) {
            if ($this->table === 'reserve_notice') {
                foreach (self::rows($this->table) as $row) {
                    if (($row->ref ?? null) === ($data['ref'] ?? null)) { return 0; }
                }
            }
            if (!isset(Manager::$store[$this->table])) { Manager::$store[$this->table] = []; }
            Manager::$store[$this->table][] = (object) $data;
            return 1;
        }
        private static function rows($table) { return Manager::$store[$table] ?? []; }
        private function matches($row) {
            foreach ($this->wheres as $where) {
                if ($where[0] === 'in') {
                    if (!in_array($row->{$where[1]} ?? null, $where[2], true)) { return false; }
                    continue;
                }
                $actual = $row->{$where[1]} ?? null;
                $expected = $where[3];
                if ($where[2] === '=' && (string) $actual !== (string) $expected) { return false; }
                if ($where[2] === '<' && !((string) $actual < (string) $expected)) { return false; }
                if ($where[2] === '>' && !((string) $actual > (string) $expected)) { return false; }
            }
            return true;
        }
    }
    class Manager {
        public static $store = [];
        public static function table($name) { return new FakeQuery($name); }
        public static function statement($sql) { return true; }
        public static function update($sql, $bindings = []) {
            if (stripos($sql, 'UPDATE user SET packageid') === 0) {
                $row = Manager::$store['user'][0];
                $row->packageid = $bindings[0];
                $row->plan = $bindings[1];
                $row->server_group = $bindings[2];
                $row->iplimit = $bindings[3];
                $row->speedlimit = $bindings[4];
                $row->transfer_enable = $bindings[5];
                $row->u = 0;
                $row->d = 0;
                $row->used = 0;
                $row->data_expire_cron = 0;
                $row->data_used_cron = 0;
                $row->expire_in = $bindings[6];
                return 1;
            }
            return 0;
        }
    }
}
namespace {
    require __DIR__ . '/../patch/app/Jobs/ReserveJob.php';

    function check($condition, $label) {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
        echo 'PASS: ' . $label . "\n";
    }

    function seed($reserveId, $userId, $expire, $transfer, $u, $d, $rowStatus = 1) {
        \Illuminate\Database\Capsule\Manager::$store = [
            'settings' => [(object) ['name' => 'telegram', 'value' => '0'],
                (object) ['name' => 'maildriver', 'value' => '0'],
                (object) ['name' => 'appName', 'value' => 'test']],
            'package' => [(object) ['id' => 3, 'name' => 'Plan 100']],
            'user' => [(object) ['id' => $userId, 'username' => 'u' . $userId,
                'email' => 'u@example.invalid', 'telegram_id' => 0,
                'packageid' => 3, 'plan' => 'month', 'server_group' => 21,
                'iplimit' => 1, 'speedlimit' => 1024, 'transfer_enable' => $transfer,
                'u' => $u, 'd' => $d, 'used' => $u + $d, 'expire_in' => $expire,
                'notification' => '{}']],
            'orders' => [(object) ['id' => 100 + $reserveId, 'userid' => $userId, 'status' => 1,
                'packageid' => 79, 'packagetype' => 1, 'plan' => 'month']],
            'plan_reserve' => [(object) ['id' => $reserveId, 'userid' => $userId,
                'orderid' => 100 + $reserveId, 'packageid' => 79, 'planid' => 3,
                'cycle' => 'month', 'days' => 30, 'mode' => 'after', 'activate_at' => 0,
                'amount' => 4257000, 'name' => 'Plan 100', 'bandwidth' => 100,
                'iplimit' => 1, 'speedlimit' => 1024, 'server_group' => 21,
                'status' => $rowStatus, 'activated_at' => 0]],
            'reserve_notice' => [],
            'queue_messages' => [],
        ];
    }

    function callActivateDue() {
        $job = new \App\Jobs\ReserveJob();
        $method = new ReflectionMethod($job, 'activateDue');
        $method->setAccessible(true);
        return $method->invoke($job);
    }

    $future = date('Y-m-d H:i:s', time() + 20 * 86400);
    $past = date('Y-m-d H:i:s', time() - 60);

    // Time left, traffic used up: do not start automatically; offer the choice once.
    seed(301, 7001, $future, 107374182400, 107374182400, 0);
    $started = callActivateDue();
    $store = \Illuminate\Database\Capsule\Manager::$store;
    check($started === 0, 'exhausted-traffic reservation is not auto-started while time remains');
    check((int) $store['plan_reserve'][0]->status === 1, 'reservation stays waiting for the buyer choice');
    check((int) $store['user'][0]->transfer_enable === 107374182400, 'current plan quota is untouched');
    check(count($store['reserve_notice']) === 1 && $store['reserve_notice'][0]->kind === 'choice'
        && $store['reserve_notice'][0]->ref === 'c:301', 'choice notice is stored once');
    callActivateDue();
    check(count(\Illuminate\Database\Capsule\Manager::$store['reserve_notice']) === 1, 'repeated runs do not duplicate the choice notice');

    // Time expired: still starts automatically.
    seed(302, 7002, $past, 107374182400, 107374182400, 0);
    $started = callActivateDue();
    $store = \Illuminate\Database\Capsule\Manager::$store;
    check($started === 1, 'expired-time reservation still starts automatically');
    check((int) $store['plan_reserve'][0]->status === 2, 'automatic start claims the reservation');
    check((int) $store['user'][0]->transfer_enable === 107374182400 && (int) $store['user'][0]->u === 0, 'automatic start provisions the plan');
    check($store['orders'][0]->packagetype === 2 && (int) $store['orders'][0]->packageid === 3, 'order becomes the subscription purchase');

    // Buyer chooses "activate now" while time remains.
    seed(303, 7003, $future, 107374182400, 107374182400, 0);
    callActivateDue();
    $started = (new \App\Jobs\ReserveJob())->activateNow(7003);
    $store = \Illuminate\Database\Capsule\Manager::$store;
    check($started === true, 'activateNow starts the waiting reservation');
    check((int) $store['plan_reserve'][0]->status === 2 && (int) $store['plan_reserve'][0]->activated_at > 0, 'activateNow claims the reservation');
    check((int) $store['user'][0]->u === 0 && (int) $store['user'][0]->d === 0 && (int) $store['user'][0]->transfer_enable === 107374182400, 'activateNow gives a fresh plan quota');
    $choiceNotice = null;
    foreach ($store['reserve_notice'] as $notice) {
        if ($notice->ref === 'c:303') { $choiceNotice = $notice; }
    }
    check($choiceNotice && (int) $choiceNotice->seen === 1, 'activateNow closes the old choice notice');
    check(count(array_filter($store['reserve_notice'], function ($n) { return $n->kind === 'started'; })) === 1, 'activateNow announces the started plan');

    // The dashboard card always offers manual activation, even while the
    // current plan still has traffic; the top-up shortcut stays choice-only.
    $card = file_get_contents(__DIR__ . '/../patch/view/user/dashboard/reservecard.tpl');
    check(preg_match('/<div class="sub-reserve-actions">\s*<button type="button" class="sub-reserve-activate"/', $card) === 1,
        'reservation card shows activate button outside the traffic-exhausted choice');
    check(preg_match('/sub-reserve-activate"[^>]*>.*?<\/button>\s*<button type="button" class="sub-reserve-cancel"/s', $card) === 1,
        'activate and cancel buttons share one RTL action row');
    check(strpos($card, ".sub-reserve-activate { color: #fff; background: #059669; }") !== false
        && strpos($card, ".sub-reserve-cancel { color: #fff; background: #dc2626; }") !== false,
        'activate button is green and cancel button is red');
}
