<?php
/** Retire suggestions saved by the old two-link form. Leave custom labels alone. */
return static function (PDO $db): void {
    $profiles = json_decode((string) $db->query("SELECT value FROM settings WHERE name='sub_profiles'")->fetchColumn(), true);
    $servers = $db->query('SELECT id,name FROM servers')->fetchAll(PDO::FETCH_KEY_PAIR);
    $update = $db->prepare('UPDATE settings SET value=? WHERE name=? AND value=?');
    foreach ($db->query("SELECT name,value FROM settings WHERE name LIKE 'server_profile_names_%'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!preg_match('/^server_profile_names_([1-9][0-9]*)$/D', $row['name'], $match) || !isset($servers[$match[1]])) continue;
        $names = json_decode($row['value'], true);
        if (!is_array($names) || isset($names['legacyDefaults'])) continue;
        $bases = [];
        foreach ([1, 2] as $slot) {
            $title = $profiles[$slot - 1]['name'] ?? '';
            $label = $names[$slot] ?? '';
            $suffix = ' — ' . $title;
            if ($title !== '' && is_string($label) && substr($label, -strlen($suffix)) === $suffix) {
                $bases[$slot] = substr($label, 0, -strlen($suffix));
            }
        }
        // Paired suggestions share the previous base even after the server was renamed.
        foreach ($bases as $slot => $base) {
            if ($base !== $servers[$match[1]] && $base !== ($bases[3 - $slot] ?? null)) continue;
            $names['legacyDefaults'][$slot] = $names[$slot];
            $names[$slot] = '';
        }
        if (isset($names['legacyDefaults'])) {
            $update->execute([json_encode($names, JSON_UNESCAPED_UNICODE), $row['name'], $row['value']]);
        }
    }
};
