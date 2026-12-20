<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS patch_referral_period (
        id BIGINT PRIMARY KEY AUTO_INCREMENT, coupon_id BIGINT NOT NULL,
        starts BIGINT NOT NULL, ends BIGINT NOT NULL, bps INT NOT NULL,
        INDEX(coupon_id,starts,ends)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS patch_referral_payment (
        orderid BIGINT PRIMARY KEY, buyer BIGINT NOT NULL UNIQUE, inviter BIGINT NOT NULL,
        bps INT NOT NULL, amount DECIMAL(12,2) NOT NULL, paid_at BIGINT NOT NULL,
        affiliate_id BIGINT NULL UNIQUE, settled BIGINT DEFAULT NULL, direct_pay INT NOT NULL DEFAULT 0,
        INDEX(settled,direct_pay)
    ) ENGINE=InnoDB");
    // Snapshot the offer on the actual payment transition, never at the time the worker runs.
    $exists = $db->prepare('SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
    foreach (['INSERT','UPDATE'] as $op) {
        $name = 'digitsell_referral_'.strtolower($op);
        $exists->execute([$name]);
        if ($exists->fetchColumn()) continue;
        $changed = $op==='INSERT' ? 'TRUE' : '(NOT (OLD.status <=> 1) OR COALESCE(OLD.pay_date,0)=0)';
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
              WHERE c.code=NEW.coupon AND c.status=1 AND p.bps BETWEEN 1 AND 10000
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
