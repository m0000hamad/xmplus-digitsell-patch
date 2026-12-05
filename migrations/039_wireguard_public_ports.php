<?php
/** Public ports for the main WireGuard address. An empty list follows the node listener. */
return static function (PDO $db): void {
    $exists = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $exists->execute(['wg_node', 'public_ports']);
    if ($exists->fetch() === false) {
        $db->exec("ALTER TABLE `wg_node` ADD COLUMN `public_ports` VARCHAR(255) NOT NULL DEFAULT '' AFTER `listen_port`");
    }
};
