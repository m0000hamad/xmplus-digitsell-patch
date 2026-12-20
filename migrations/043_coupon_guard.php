<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS patch_cg_browser (
        digest CHAR(64) NOT NULL, uid BIGINT NOT NULL, touched BIGINT NOT NULL,
        PRIMARY KEY(digest,uid), INDEX(touched)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS patch_cg_member (
        uid BIGINT PRIMARY KEY, family BIGINT NOT NULL, stage INT NOT NULL DEFAULT 0,
        notice BIGINT NOT NULL DEFAULT 0, seen BIGINT NOT NULL DEFAULT 0,
        INDEX(family)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS patch_cg_case (
        id BIGINT PRIMARY KEY AUTO_INCREMENT, uid BIGINT NOT NULL, prior_uid BIGINT NOT NULL,
        coupon_id BIGINT NOT NULL, evidence VARCHAR(32) NOT NULL, created BIGINT NOT NULL,
        outcome VARCHAR(16) NOT NULL DEFAULT 'pending', reviewer BIGINT DEFAULT NULL,
        decided BIGINT DEFAULT NULL, final_by BIGINT DEFAULT NULL, final_at BIGINT DEFAULT NULL,
        delivery VARCHAR(32) DEFAULT NULL, INDEX(uid,outcome), INDEX(outcome,id)
    ) ENGINE=InnoDB");
    // Keep order enforcement independent of the browser quote and dormant on rollback.
    $active = "(SELECT CAST(SUBSTRING_INDEX(value,'.',1) AS UNSIGNED)*1000000+
        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(value,'.',2),'.',-1) AS UNSIGNED)*1000+
        CAST(SUBSTRING_INDEX(value,'.',-1) AS UNSIGNED) FROM settings WHERE name='patch_version' LIMIT 1)>=1041006";
    $exists = $db->prepare('SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
    foreach (['INSERT','UPDATE'] as $op) {
        $name = 'digitsell_guard_'.strtolower($op);
        $exists->execute([$name]);
        if ($exists->fetchColumn()) continue;
        $changed = $op === 'INSERT' ? 'TRUE' : 'NOT (OLD.userid <=> NEW.userid AND OLD.coupon <=> NEW.coupon)';
        $db->exec("CREATE TRIGGER $name BEFORE $op ON orders FOR EACH ROW
            BEGIN
              IF NEW.coupon IS NOT NULL AND NEW.coupon<>'' AND ($changed) AND $active
                AND EXISTS (SELECT 1 FROM coupon c JOIN patch_coupon_rules r ON r.coupon_id=c.id
                  WHERE c.code=NEW.coupon AND r.fresh=1)
                AND (EXISTS (SELECT 1 FROM patch_cg_case WHERE uid=NEW.userid AND outcome='pending')
                  OR EXISTS (SELECT 1 FROM patch_cg_member WHERE uid=NEW.userid AND stage>0)
                  OR EXISTS (SELECT 1 FROM orders WHERE userid=NEW.userid AND status=1 AND packagetype=2))
              THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='COUPON_NOT_ELIGIBLE';
              END IF;
            END");
    }
};
