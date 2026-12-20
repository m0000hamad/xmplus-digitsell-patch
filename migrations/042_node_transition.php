<?php
return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS node_transition (
        protocol VARCHAR(12) NOT NULL, node_id INT UNSIGNED NOT NULL,
        source_ip VARCHAR(45) NOT NULL, target_ip VARCHAR(45) NOT NULL,
        group_id CHAR(32) NOT NULL, state MEDIUMTEXT NOT NULL,
        PRIMARY KEY(protocol,node_id), KEY transition_group(group_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
