<?php
declare(strict_types=1);

function geminiEnabled(int $id): bool
{
    return setting('gemini_ipv4_' . $id, '0') === '1';
}

function geminiAdmin(): void
{
    requireAdmin();
    $servers = [];
    $now = time();
    $rows = db()->query('SELECT s.id, s.name, n.report_json, n.seen_at
        FROM servers s LEFT JOIN torexit_node n ON n.server_id = s.id ORDER BY s.id');
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $enabled = geminiEnabled($id);
        $report = json_decode((string) $row['report_json'], true);
        $active = $report['gemini']['active'] ?? null;
        if ($now - (int) $row['seen_at'] >= 300) {
            $state = 'offline';
        } elseif (!is_bool($active)) {
            $state = 'upgrade';
        } else {
            $state = $active === $enabled ? ($active ? 'active' : 'off') : 'pending';
        }
        $servers[] = ['id' => $id, 'name' => $row['name'], 'enabled' => $enabled, 'state' => $state];
    }
    if (empty($_SESSION['patch_csrf'])) {
        $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    }
    done(['servers' => $servers, 'token' => $_SESSION['patch_csrf']]);
}

function geminiSave(): void
{
    requireAdmin();
    requireToken();
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $enabled = $_POST['enabled'] ?? '';
    if (!in_array($enabled, ['0', '1'], true)) {
        fail('invalid enabled value');
    }
    $query = db()->prepare('SELECT id FROM servers WHERE id = ?');
    $query->execute([$id]);
    if (!$id || !$query->fetchColumn()) {
        fail('unknown server');
    }
    putSetting('gemini_ipv4_' . $id, $enabled);
    done(['id' => $id, 'enabled' => $enabled === '1']);
}
