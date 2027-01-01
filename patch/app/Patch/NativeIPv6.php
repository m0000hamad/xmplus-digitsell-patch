<?php
declare(strict_types=1);

function native6Pending(string $node, array $report): ?array
{
    $cmd = json_decode((string)setting('ipv6_cmd_'.$node), true);
    if (!is_array($cmd) || ($cmd['expires'] ?? 0) < time()
        || ($cmd['host'] ?? '') !== ($report['host'] ?? null)
        || ($cmd['nonce'] ?? '') === ($report['ack'] ?? null)) return null;
    return $cmd;
}

function native6Sync(string $node, $raw): ?array
{
    if (!is_array($raw)) return null;
    try {
        $report = [
            'host' => substr((string)($raw['host'] ?? ''), 0, 24),
            'dev' => substr((string)($raw['dev'] ?? ''), 0, 15),
            'address' => filter_var($raw['address'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ?: '',
            'enabled' => !empty($raw['enabled']), 'route' => !empty($raw['route']),
            'managed' => !empty($raw['managed']), 'error' => substr((string)($raw['error'] ?? ''), 0, 16),
            'toggle' => !empty($raw['toggle']), 'off' => !empty($raw['off']),
            'ack' => substr((string)($raw['ack'] ?? ''), 0, 24),
        ];
        $old = json_decode((string)setting('ipv6_state_'.$node), true) ?: [];
        $at = (int)($old['at'] ?? 0);
        unset($old['at']);
        if ($old !== $report || time()-$at > 60) {
            putSetting('ipv6_state_'.$node, json_encode($report + ['at'=>time()]));
        }
        $cmd = native6Pending($node, $report);
        if (!$cmd && $report['ack'] !== '') {
            $name = 'ipv6_cmd_'.$node;
            $value = setting($name);
            if ($value && (json_decode($value,true)['nonce'] ?? '') === $report['ack']) {
                db()->prepare('UPDATE settings SET value = ? WHERE name = ? AND value = ?')->execute(['',$name,$value]);
            }
        }
        return $cmd;
    } catch (Throwable $e) {
        return null;
    }
}

function native6Admin(): void
{
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($post) requireToken();
    $states = [];
    foreach (db()->query("SELECT name, value FROM settings WHERE name LIKE 'ipv6_%'") as $row) {
        $states[$row['name']] = json_decode((string)$row['value'], true) ?: [];
    }
    $nodes = [];
    foreach (['xray'=>'servers','ovpn'=>'ovpn_node','wg'=>'wg_node'] as $kind=>$table) {
        try { $rows = db()->query("SELECT id, name FROM $table ORDER BY id")->fetchAll(); }
        catch (PDOException $e) { if ($e->getCode()==='42S02') continue; throw $e; }
        foreach ($rows as $row) {
            $key = $kind.'-'.(int)$row['id'];
            $s = $states['ipv6_state_'.$key] ?? [];
            $cmd = $states['ipv6_cmd_'.$key] ?? [];
            $live = time() - (int)($s['at'] ?? 0) < 300;
            $pending = ($cmd['expires'] ?? 0) >= time() && ($cmd['host'] ?? '') === ($s['host'] ?? null)
                && ($cmd['nonce'] ?? '') !== ($s['ack'] ?? null);
            if ($post && ($_POST['node'] ?? '') === $key) {
                $op = $_POST['op'] ?? '';
                if (!$live || $pending || !preg_match('/^[0-9a-f]{24}$/D', $s['host'] ?? '')
                    || ($_POST['host'] ?? '') !== $s['host']
                    || !in_array($op,['enable','restore','disable','resume'],true)
                    || (in_array($op,['disable','resume'],true) && empty($s['toggle']))
                    || (($op==='resume') !== !empty($s['off']))
                    || ($op==='disable' && empty($s['enabled']))
                    || ($op==='restore' && empty($s['managed']))) fail('وضعیت نود تغییر کرده است. دوباره بررسی کنید.');
                putSetting('ipv6_cmd_'.$key,json_encode(['op'=>$op,'host'=>$s['host'],
                    'nonce'=>bin2hex(random_bytes(12)),'expires'=>time()+300]));
                done(['queued'=>true]);
            }
            $nodes[] = ['key'=>$key, 'name'=>$row['name'], 'state'=>$s, 'live'=>$live, 'pending'=>$pending];
        }
    }
    if ($post) fail('نود پیدا نشد.');
    if (empty($_SESSION['patch_csrf'])) $_SESSION['patch_csrf'] = bin2hex(random_bytes(24));
    done(['nodes'=>$nodes,'token'=>$_SESSION['patch_csrf']]);
}
