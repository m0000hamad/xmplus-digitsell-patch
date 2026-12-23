<?php
declare(strict_types=1);

use App\Patch\CouponCampaigns;
use App\Patch\CouponEligibility;

define('INVOICE_CORE_ONLY', true);
require_once ROOT . '/app/Patch/Invoice.php';
require_once ROOT . '/app/Patch/CouponCampaigns.php';
require_once ROOT . '/app/Patch/CouponEligibility.php';

try {
    if ($action === 'couponcampaign.active') {
        $uid = invoiceSession();
        $now = time();
        $entries = CouponCampaigns::read(setting(CouponCampaigns::SETTING));
        if (setting('allow_coupon_use') !== '1' || !$entries) {
            done(['user' => $uid, 'now' => $now, 'offers' => []]);
        }

        invoiceBootstrap();
        $eligibility = new CouponEligibility(db());
        $hasPurchase = null;
        $purchased = static function () use (&$hasPurchase, $uid): bool {
            if ($hasPurchase === null) {
                $q = db()->prepare('SELECT EXISTS(SELECT 1 FROM orders WHERE userid=? AND status=1 AND packagetype=2)');
                $q->execute([$uid]);
                $hasPurchase = (bool) $q->fetchColumn();
            }
            return $hasPurchase;
        };
        $offers = [];
        $next = null;
        foreach ($entries as $id => $entry) {
            if (!$entry['enabled']) {
                continue;
            }
            $coupon = CouponCampaigns::schedule($entry);
            if (CouponCampaigns::isActive($entry, $coupon, $now)) {
                $audience = $entry['audience'] ?? 'all';
                if ($audience === 'old') {
                    if (!$purchased()) continue;
                } elseif ($audience === 'new' || ($audience === 'all' && !empty($coupon['newuser']))) {
                    if ($purchased()) continue;
                }
                $eligible = $eligibility->reasonForCode($coupon['code'], $uid) === null;
                if ($eligible && $eligibility->rule($coupon['id'])['fresh']) {
                    $q=db()->prepare("SELECT EXISTS(SELECT 1 FROM orders WHERE userid=? AND status=1 AND packagetype=2)
                        OR EXISTS(SELECT 1 FROM patch_cg_member WHERE uid=? AND stage>0)
                        OR EXISTS(SELECT 1 FROM patch_cg_case WHERE uid=? AND outcome='pending')");
                    $q->execute([$uid,$uid,$uid]);
                    $eligible=!(bool)$q->fetchColumn();
                }
                if (!$eligible && empty($entry['referral'])) {
                    continue;
                }
                $offers[] = [
                    'id' => $id, 'title' => $entry['title'], 'theme' => $entry['theme'], 'audience' => $audience,
                    'eligible'=>$eligible, 'referral'=>$entry['referral']??0,
                    'code' => $eligible ? $coupon['code'] : '', 'start' => $coupon['start'], 'end' => $coupon['end'],
                    'percent' => $coupon['percentage'] ? $coupon['credit'] : null,
                ];
            } elseif ($coupon && $coupon['enabled'] && $coupon['start'] > $now && $coupon['start'] < $coupon['end']) {
                $next = min($next ?? $coupon['start'], $coupon['start']);
            }
        }
        usort($offers, static fn ($a, $b) => $b['start'] <=> $a['start']);
        done(['user' => $uid, 'now' => $now, 'next' => $next, 'offers' => $offers]);
    }

    requireAdmin();
    if ($action === 'couponcampaign.list') {
        $_SESSION['patch_csrf'] ??= bin2hex(random_bytes(32));
        invoiceBootstrap();
        done([
            'token' => $_SESSION['patch_csrf'],
            'entries' => (object) CouponCampaigns::read(setting(CouponCampaigns::SETTING)),
            'coupons' => CouponCampaigns::choices(),
        ]);
    }
    if ($action !== 'couponcampaign.save') {
        fail('Unknown coupon campaign action.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        fail('POST required.', 405);
    }
    requireToken();
    $id = $_POST['id'] ?? '';
    $code = $_POST['code'] ?? '';
    $couponId = filter_var($_POST['coupon_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $title = $_POST['title'] ?? '';
    $theme = $_POST['theme'] ?? '';
    if (!is_string($id) || ($id !== '' && !preg_match('/^[a-f0-9]{24}$/D', $id))
        || !is_string($title) || !in_array($theme, CouponCampaigns::THEMES, true)
        || (!$couponId && (!is_string($code) || trim($code) === '' || mb_strlen($code) > 128))
        || trim($title) === '' || mb_strlen($title) > 100) {
        done(['reason' => 'invalid']);
    }
    $enabled = ($_POST['enabled'] ?? '') === '1';
    $notify = ($_POST['notify'] ?? '') === '1';
    invoiceBootstrap();
    $coupon = $couponId ? CouponCampaigns::couponById($couponId) : CouponCampaigns::coupon(trim($code));
    // A missing/untimed code can still have its old campaign paused.
    if ((!$coupon || $coupon['start'] <= 0 || $coupon['end'] <= $coupon['start']) && ($enabled || $id === '')) {
        done(['reason' => 'timed']);
    }
    $inline = ($_POST['editor']??'')==='1';
    if ($inline && (!$coupon || !$couponId)) done(['reason'=>'invalid']);
    $rate = $_POST['referral'] ?? '0';
    if (!is_string($rate) || !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',$rate) || (float)$rate>100) done(['reason'=>'referral']);
    $rate = (float)$rate;
    if ($rate>0 && $enabled && (!$coupon || !$coupon['percentage'] || $coupon['credit']<=0)) done(['reason'=>'referral']);
    $audience = $_POST['audience'] ?? null;
    if ($audience !== null && (!is_string($audience) || !in_array($audience, ['all', 'new', 'old'], true))) {
        done(['reason' => 'invalid']);
    }
    $new = $id === '';
    $id = $new ? bin2hex(random_bytes(12)) : $id;
    $entries = CouponCampaigns::change(db(), static function (array $entries) use ($new, $id, $coupon, $couponId, $title, $theme, $audience, $enabled, $notify, $rate, $inline) {
        if (!$new && !isset($entries[$id])) {
            throw new RuntimeException('Unknown coupon campaign.');
        }
        foreach ($entries as $key => $entry) {
            if ($key !== $id && $coupon && $entry['coupon_id'] === $coupon['id']) {
                throw new DomainException('duplicate');
            }
        }
        $old = $entries[$id] ?? [];
        if (!$new && $couponId && (int) $old['coupon_id'] !== $couponId) {
            throw new RuntimeException('Coupon selection changed.');
        }
        $boundId = $coupon['id'] ?? $old['coupon_id'];
        $audience = $audience ?? ($old['audience'] ?? 'all');
        $now = time();
        db()->prepare('UPDATE patch_referral_period SET ends=? WHERE coupon_id=? AND ends>?')->execute([$now,$boundId,$now]);
        if ($enabled && $coupon && $coupon['end']>$now && $coupon['start']>0) {
            db()->prepare('UPDATE coupon SET status=1 WHERE id=? AND status<>1')->execute([$boundId]);
        }
        if ($enabled && $rate>0 && $coupon['end']>$now) {
            db()->prepare('INSERT INTO patch_referral_period(coupon_id,starts,ends,bps) VALUES(?,?,?,?)')
                ->execute([$boundId,$now,PHP_INT_MAX,(int)round($rate*100)]);
        }
        if ($boundId) {
            $rules = new CouponEligibility(db());
            $currentRule = $rules->rule((int) $boundId);
            $rules->store((int) $boundId, $currentRule['fresh'], $currentRule['unique_ip'], $audience);
        }
        $entries[$id] = [
            'referral'=>$rate, 'ended'=>$old['ended']??null,
            'announced_rate'=>$old['announced_rate']??0,
            'announced_end'=>$old['announced_end']??0,
            'coupon_id' => $boundId,
            'code' => $coupon['code'] ?? $old['code'],
            'title' => trim($title),
            'theme' => $theme,
            'audience' => $audience,
            'enabled' => $enabled,
            'notify' => $notify,
            'sent' => (int) ($old['coupon_id'] ?? 0) === $boundId ? ($old['sent'] ?? null) : null,
            'message_id' => (int) ($old['coupon_id'] ?? 0) === $boundId ? ($old['message_id'] ?? null) : null,
            'announced_hash' => (int) ($old['coupon_id'] ?? 0) === $boundId ? ($old['announced_hash'] ?? null) : null,
        ];
        return $entries;
    });
    done(['id' => $id, 'entries' => (object) $entries]);
} catch (DomainException $error) {
    done(['reason' => 'duplicate']);
} catch (Throwable $error) {
    error_log('Coupon campaign: ' . $error->getMessage());
    fail('Coupon campaign request failed.');
}
