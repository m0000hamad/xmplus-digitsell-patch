<?php

/** Preserve the usage charged to quotas alongside raw daily reporting. */
return static function (PDO $db): void {
    $exists = $db->prepare(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'traffic_daily' AND COLUMN_NAME = ?"
    );
    foreach (['charged_u', 'charged_d'] as $column) {
        $exists->execute([$column]);
        if ($exists->fetchColumn() === false) {
            $db->exec("ALTER TABLE `traffic_daily` ADD COLUMN `{$column}` BIGINT(20) NULL");
        }
    }
};
