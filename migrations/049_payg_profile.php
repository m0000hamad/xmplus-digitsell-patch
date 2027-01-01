<?php
return static function (PDO $db): void {
    if (!$db->query("SHOW COLUMNS FROM trafficlog LIKE 'payg_profile'")->fetch()) {
        $db->exec('ALTER TABLE trafficlog ADD COLUMN payg_profile TINYINT UNSIGNED NOT NULL DEFAULT 1');
    }
};
