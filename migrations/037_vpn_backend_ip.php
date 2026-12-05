<?php
/** Keep the admin's backend address separate from the agent's reported address and the client domain. */
return static function (PDO $db): void {
    $exists = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');

    foreach (['ovpn_node', 'wg_node'] as $table) {
        $exists->execute([$table, 'backend_ip']);
        if ($exists->fetch() === false) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `backend_ip` VARCHAR(45) NOT NULL DEFAULT '' AFTER `host`");
        }
    }
};
