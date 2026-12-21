<?php
/**
 * Repair plans started from a reservation whose quota was wiped straight away.
 *
 * UserJob wipes an expired account from the user list it loaded before its
 * loop. When ReserveJob starts a reservation for that account in the same
 * minute, the stale copy can overwrite the freshly activated plan and leave
 * transfer_enable at 0 (with the new expiry and package intact). Restore the
 * reserved plan's quota for those active rows; traffic already counted stays
 * counted. UserJob itself now claims the expiry wipe against the current row.
 */
return static function (PDO $db): void {
    try {
        $rows = $db->query("
            SELECT r.id, r.userid, r.bandwidth
              FROM plan_reserve r
              JOIN user u ON u.id = r.userid
             WHERE r.status = 2
               AND r.bandwidth > 0
               AND u.packageid = r.planid
               AND u.transfer_enable = 0
               AND u.expire_in IS NOT NULL
               AND u.expire_in = r.expire_after
        ")->fetchAll();

        $update = $db->prepare("
            UPDATE user
               SET transfer_enable = ?, data_used_cron = 0
             WHERE id = ? AND transfer_enable = 0
        ");

        foreach ($rows as $row) {
            $update->execute([
                ((int) $row['bandwidth']) * 1073741824,
                (int) $row['userid'],
            ]);
        }
    } catch (Throwable $error) {
        // tables missing (fresh install) or no reservation rows: nothing to fix
    }
};
