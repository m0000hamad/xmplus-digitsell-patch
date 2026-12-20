<?php
declare(strict_types=1);

namespace App\Patch;

use PDO;
use RuntimeException;

final class CouponGuard
{
    public const WARNING = "اولین و آخرین اخطار دیجیتسل\nتلاش برای استفاده از تخفیف کاربران جدید با حساب دیگر تأیید شد. این بار از تخلف شما گذشتیم. تخفیف اعمال نشد و وضعیت اشتراک شما تغییری نکرد. در صورت تکرار و تأیید نهایی مدیر، همه اشتراک‌های مرتبط شما برای همیشه مسدود می‌شوند. برای اعتراض با پشتیبانی دیجیتسل تماس بگیرید.";
    public const HOLD = "دیجیتسل | اشتراک‌های مرتبط به دلیل تکرار تخلف تا بررسی نهایی مدیر تعلیق شده‌اند. برای اعتراض با پشتیبانی تماس بگیرید.";
    public const BAN = "دیجیتسل | مسدودی دائمی اشتراک‌های مرتبط پس از بررسی مدیر تأیید شد. برای اعتراض با پشتیبانی تماس بگیرید.";
    private PDO $db;

    public function __construct(PDO $db) { $this->db = $db; }

    private function query(string $sql, array $args = [])
    {
        $q = $this->db->prepare($sql);
        $q->execute($args);
        return $q;
    }

    public function remember(int $uid, string $digest): void
    {
        $this->query('INSERT INTO patch_cg_browser(digest,uid,touched) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE touched=VALUES(touched)', [$digest,$uid,time()]);
        if (random_int(1,100) === 1) {
            $this->query('DELETE FROM patch_cg_browser WHERE touched<? LIMIT 500',[time()-15552000]);
        }
    }

    public function notice(int $uid): ?array
    {
        $m = $this->query('SELECT * FROM patch_cg_member WHERE uid=?',[$uid])->fetch();
        if (!$m || !$m['stage'] || $m['seen']) return null;
        return ['id'=>(int)$m['notice'],'message'=>[1=>self::WARNING,2=>self::HOLD,3=>self::BAN][$m['stage']]];
    }

    public function acknowledge(int $uid, int $id): void
    {
        $this->query('UPDATE patch_cg_member SET seen=? WHERE uid=? AND notice=? AND seen=0 AND stage>0',
            [time(),$uid,$id]);
    }

    // Only explicit checkout requests may open cases. Passive campaign previews never do.
    public function check(int $uid, string $code, string $digest, bool $explicit=true): bool
    {
        $coupon = $this->query('SELECT c.id FROM coupon c JOIN patch_coupon_rules r ON r.coupon_id=c.id
            WHERE c.code=? AND c.status=1 AND r.fresh=1 AND c.start_date<=CURRENT_TIMESTAMP AND c.expire_date>CURRENT_TIMESTAMP LIMIT 1',[$code])->fetchColumn();
        if (!$coupon) return false;
        $this->db->beginTransaction();
        try {
            $deny = $this->inspect($uid,(int)$coupon,$digest,$explicit);
            $this->db->commit();
            return $deny;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function lock(): string
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
    }

    private function inspect(int $uid, int $coupon, string $digest, bool $explicit): bool
    {
        $user = $this->query('SELECT id,telegram_id,reg_date FROM user WHERE role=0 AND id=?'.$this->lock(),[$uid])->fetch();
        if (!$user) return true;
        if ($this->query("SELECT id FROM patch_cg_case WHERE uid=? AND outcome='pending'",[$uid])->fetchColumn()) return true;
        $member = $this->query('SELECT * FROM patch_cg_member WHERE uid=?',[$uid])->fetch();
        if ($member && $member['stage']>=2) return true;
        $prior = 0;
        $evidence = 'browser';
        if ($member && $member['stage']==1) {
            if (!$this->query('SELECT 1 FROM patch_cg_member WHERE family=? AND seen>0 AND seen<?',[$member['family'],time()-60])->fetchColumn()) return true;
            $prior = $member['family'];
            $evidence = 'linked';
        } else {
            if ((int)$user['telegram_id']>0) {
                $prior = $this->query('SELECT id FROM user WHERE role=0 AND id<? AND telegram_id=? ORDER BY id LIMIT 1',
                    [$uid,$user['telegram_id']])->fetchColumn();
                if ($prior) $evidence = 'telegram';
            }
            if (!$prior) {
                $prior = $this->query('SELECT b.uid FROM patch_cg_browser b JOIN user u ON u.id=b.uid
                    WHERE b.digest=? AND b.uid<? AND b.touched>? AND u.role=0 ORDER BY b.uid LIMIT 1',
                    [$digest,$uid,time()-15552000])->fetchColumn();
            }
        }
        if ($prior) {
            if (!$member && $this->query("SELECT 1 FROM patch_cg_case WHERE uid=? AND prior_uid=? AND outcome IN ('dismissed','pardoned')",
                [$uid,$prior])->fetchColumn()) return $this->paid($uid);
            if (!$explicit) return true;
            $this->query('INSERT INTO patch_cg_case(uid,prior_uid,coupon_id,evidence,created) VALUES(?,?,?,?,?)',
                [$uid,$prior,$coupon,$evidence,time()]);
            return true;
        }
        return $this->paid($uid);
    }

    private function paid(int $uid): bool
    {
        return (bool)$this->query('SELECT 1 FROM orders WHERE userid=? AND status=1 AND packagetype=2 LIMIT 1',[$uid])->fetchColumn();
    }

    public function decide(int $id, string $action, int $admin): array
    {
        $this->db->beginTransaction();
        try {
            $case = $this->query('SELECT * FROM patch_cg_case WHERE id=?'.$this->lock(),[$id])->fetch();
            if (!$case) throw new RuntimeException('Missing case');
            $uid = (int)$case['uid'];
            $prior = (int)$case['prior_uid'];
            $ids = array_unique([$uid,$prior]);
            sort($ids);
            foreach ($ids as $key) {
                if (!$this->query('SELECT id FROM user WHERE id=? AND role=0'.$this->lock(),[$key])->fetchColumn()) {
                    throw new RuntimeException('Invalid customer');
                }
            }
            $family = (int)$this->query('SELECT family FROM patch_cg_member WHERE uid=?',[$prior])->fetchColumn() ?: $prior;
            $members = $this->query('SELECT m.*,u.role FROM patch_cg_member m LEFT JOIN user u ON u.id=m.uid
                WHERE m.family=? OR m.uid=? ORDER BY m.uid'.$this->lock(),[$family,$uid])->fetchAll();
            $stage = 0;
            $seen = false;
            $notice = 0;
            foreach ($members as $m) {
                if ($m['family']!=$family || $m['role']===null || $m['role']!=0) throw new RuntimeException('Conflicting accounts');
                $stage = (int)$m['stage'];
                $notice = (int)$m['notice'];
                if ($m['seen'] && $m['seen']+60 < $case['created']) $seen = true;
            }
            $now = time();
            $send = false;
            if ($case['outcome']==='pending' && $action==='dismiss') {
                $this->query("UPDATE patch_cg_case SET outcome='dismissed',reviewer=?,decided=? WHERE id=?",[$admin,$now,$id]);
            } elseif ($case['outcome']==='pending' && in_array($action,['warn','hold'],true)) {
                if ($stage>=2 || ($action==='hold')!==($stage===1 && $seen)) throw new RuntimeException('Refresh review');
                foreach ($ids as $key) {
                    if (!in_array($key,array_column($members,'uid'))) {
                        $this->query('INSERT INTO patch_cg_member(uid,family) VALUES(?,?)',[$key,$family]);
                    }
                }
                $stage = $action==='hold' ? 2 : 1;
                $this->query('UPDATE patch_cg_member SET stage=?,notice=?,seen=0 WHERE family=?',[$stage,$id,$family]);
                $this->query('UPDATE patch_cg_case SET outcome=?,reviewer=?,decided=? WHERE id=?',[$action,$admin,$now,$id]);
                $send = true;
            } elseif ($notice===$id && $action==='ban' && $case['outcome']==='hold' && $stage===2) {
                $this->query('UPDATE patch_cg_member SET stage=3,seen=0 WHERE family=?',[$family]);
                $this->query("UPDATE patch_cg_case SET outcome='ban',final_by=?,final_at=? WHERE id=?",[$admin,$now,$id]);
                $send = true;
            } elseif ($notice===$id && $action==='pardon' && $stage>0) {
                $this->query('DELETE FROM patch_cg_member WHERE family=?',[$family]);
                $this->query("UPDATE patch_cg_case SET outcome='pardoned',final_by=?,final_at=? WHERE id=?",[$admin,$now,$id]);
            } else {
                throw new RuntimeException('Stale decision');
            }
            $chats = $send ? $this->query('SELECT DISTINCT u.telegram_id FROM patch_cg_member m JOIN user u ON u.id=m.uid
                WHERE m.family=? AND u.role=0 AND u.telegram_id>0',[$family])->fetchAll(PDO::FETCH_COLUMN) : [];
            $this->db->commit();
            return $chats;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
