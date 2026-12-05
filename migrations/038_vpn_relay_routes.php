<?php
/** Public relay routes for each backend. Existing nodes start with their current endpoint only. */
return static function (PDO $db): void {
    $exists = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    foreach (['ovpn_node', 'wg_node'] as $table) {
        $exists->execute([$table, 'relay_routes']);
        if ($exists->fetch() === false) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `relay_routes` TEXT NULL AFTER `host_override`");
        }
    }
};
