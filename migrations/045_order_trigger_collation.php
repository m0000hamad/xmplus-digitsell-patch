<?php
declare(strict_types=1);

return static function (PDO $db): void {
    // Native `orders` uses utf8mb4_unicode_520_ci while `coupon` and the patch
    // tables use utf8mb4_unicode_ci. Comparing NEW.coupon (520_ci) with
    // coupon.code (unicode_ci) raises error 1267 on every guarded order write,
    // even when the coupon is empty, because MySQL evaluates the EXISTS
    // subquery inside the trigger condition. Recreate both trigger pairs with
    // an explicit collation on the NEW.coupon side.
    $active = "(SELECT CAST(SUBSTRING_INDEX(value,'.',1) AS UNSIGNED)*1000000+
        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(value,'.',2),'.',-1) AS UNSIGNED)*1000+
        CAST(SUBSTRING_INDEX(value,'.',-1) AS UNSIGNED) FROM settings WHERE name='patch_version' LIMIT 1)>=1041006";
    $code = "CONVERT(NEW.coupon USING utf8mb4) COLLATE utf8mb4_unicode_ci";

    foreach (['INSERT', 'UPDATE'] as $op) {
        $name = 'digitsell_guard_' . strtolower($op);
        $db->exec("DROP TRIGGER IF EXISTS $name");
        $changed = $op === 'INSERT' ? 'TRUE' : 'NOT (OLD.userid <=> NEW.userid AND OLD.coupon <=> NEW.coupon)';
        $db->exec("CREATE TRIGGER $name BEFORE $op ON orders FOR EACH ROW
            BEGIN
              IF NEW.coupon IS NOT NULL AND NEW.coupon<>'' AND ($changed) AND $active
                AND EXISTS (SELECT 1 FROM coupon c JOIN patch_coupon_rules r ON r.coupon_id=c.id
                  WHERE c.code = $code AND r.fresh=1)
                AND (EXISTS (SELECT 1 FROM patch_cg_case WHERE uid=NEW.userid AND outcome='pending')
                  OR EXISTS (SELECT 1 FROM patch_cg_member WHERE uid=NEW.userid AND stage>0)
                  OR EXISTS (SELECT 1 FROM orders WHERE userid=NEW.userid AND status=1 AND packagetype=2))
              THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='COUPON_NOT_ELIGIBLE';
              END IF;
            END");
    }

    foreach (['INSERT', 'UPDATE'] as $op) {
        $name = 'digitsell_referral_' . strtolower($op);
        $db->exec("DROP TRIGGER IF EXISTS $name");
        $changed = $op === 'INSERT' ? 'TRUE' : '(NOT (OLD.status <=> 1) OR COALESCE(OLD.pay_date,0)=0)';
        $db->exec("CREATE TRIGGER $name AFTER $op ON orders FOR EACH ROW
          BEGIN
            IF $changed AND NEW.status=1 AND NEW.packagetype=2 AND NEW.pay_date>0
               AND NEW.discount>0 AND NEW.coupon<>'' AND NEW.total_amount>COALESCE(NEW.gateway_fee,0)
               AND EXISTS (SELECT 1 FROM settings WHERE name='patch_version' AND
                 CAST(SUBSTRING_INDEX(value,'.',1) AS UNSIGNED)*1000000+
                 CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(value,'.',2),'.',-1) AS UNSIGNED)*1000+
                 CAST(SUBSTRING_INDEX(value,'.',-1) AS UNSIGNED)>=1041006)
            THEN
              INSERT INTO patch_referral_payment(orderid,buyer,inviter,bps,amount,paid_at)
              SELECT NEW.id,u.id,i.id,p.bps,ROUND((NEW.total_amount-COALESCE(NEW.gateway_fee,0))*p.bps/10000,2),NEW.pay_date
              FROM coupon c JOIN patch_coupon_rules r ON r.coupon_id=c.id AND r.fresh=1
              JOIN patch_referral_period p ON p.coupon_id=c.id
              JOIN user u ON u.id=NEW.userid AND u.role=0
              JOIN user i ON i.id=u.ref_by AND i.id<>u.id
              WHERE c.code = $code AND c.status=1 AND p.bps BETWEEN 1 AND 10000
                AND NEW.pay_date>=p.starts AND NEW.pay_date<p.ends
                AND u.reg_date>=c.start_date AND u.reg_date<c.expire_date
                AND NEW.pay_date>=TIMESTAMPDIFF(SECOND,'1970-01-01',c.start_date)-12600
                AND NEW.pay_date<TIMESTAMPDIFF(SECOND,'1970-01-01',c.expire_date)-12600
                AND NOT EXISTS (SELECT 1 FROM patch_cg_member WHERE uid IN (u.id,i.id) AND stage>0)
                AND NOT EXISTS (SELECT 1 FROM patch_cg_case WHERE uid=u.id AND outcome='pending')
                AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.userid=u.id AND o.id<>NEW.id AND o.status=1 AND o.packagetype=2)
              ORDER BY p.id DESC LIMIT 1 ON DUPLICATE KEY UPDATE orderid=patch_referral_payment.orderid;
            END IF;
          END");
    }
};
