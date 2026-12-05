<?php
/** Keep the agent's observed ingress with each OpenVPN session for pricing and presence. */
return static function (PDO $db): void {
    $exists = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $columns = [
        ['ovpn_node', 'route_tracking', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['ovpn_session', 'ingress_proto', "VARCHAR(3) NOT NULL DEFAULT ''"],
        ['ovpn_session', 'ingress_port', 'SMALLINT UNSIGNED NOT NULL DEFAULT 0'],
    ];
    foreach ($columns as [$table, $column, $definition]) {
        $exists->execute([$table, $column]);
        if ($exists->fetch() === false) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
};
