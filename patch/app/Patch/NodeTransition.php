<?php
declare(strict_types=1);

// An opt-in pair of direct reporting addresses. Never trust a client supplied forwarding header.
function transitionSide(array $pair): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return $ip === $pair['target_ip'] ? 'new' : ($ip === $pair['source_ip'] ? 'old' : '');
}

function transitionPair(PDO $pdo, string $kind, int $id, bool $lock = false): ?array
{
    $sql = 'SELECT * FROM node_transition WHERE protocol=? AND node_id=?';
    if ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
    $st = $pdo->prepare($sql);
    $st->execute([$kind,$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function transitionSave(PDO $pdo, array $pair, array $state): void
{
    $pdo->prepare('UPDATE node_transition SET state=? WHERE protocol=? AND node_id=? AND group_id=?')
        ->execute([json_encode($state, JSON_THROW_ON_ERROR),$pair['protocol'],$pair['node_id'],$pair['group_id']]);
}

function transitionAge(string $kind): int
{
    return $kind === 'xray' ? 65 : 165;
}

function transitionSample(array &$state, string $side, string $kind, int $now, int $count, bool $healthy, bool $traffic): void
{
    if ($side === '') {
        $state['unknown'] = $now;
        $state['quiet'] = 0;
        return;
    }
    $prior = $state[$side] ?? [];
    $continuous = $healthy && !empty($prior['healthy']) && $now >= $prior['at'] &&
        $now - $prior['at'] <= transitionAge($kind);
    $state[$side] = ['at'=>$now, 'count'=>$count, 'healthy'=>$healthy,
        'since'=>$continuous ? $prior['since'] : $now,
        'used'=>$healthy && $count > 0 ? $now : ($continuous ? $prior['used'] : 0)];
    if ($side === 'old') {
        $state['quiet'] = !$healthy || $count || $traffic ? 0 :
            ($continuous && !empty($state['quiet']) ? $state['quiet'] : $now);
    }
}

// Called inside the same transaction that replaces the panel snapshot.
function transitionOnline(PDO $pdo, int $id, int $now, array &$rows, array &$profiles, bool &$active): void
{
    $pair = transitionPair($pdo, 'xray', $id, true);
    if (!$pair) return;
    $state = json_decode($pair['state'], true);
    $side = transitionSide($pair);
    transitionSample($state, $side, 'xray', $now, count($rows), true, false);
    if ($side !== '') {
        $state[$side]['snapshot'] = [$rows,$profiles,$active];
        $other = $state[$side === 'new' ? 'old' : 'new'] ?? [];
        if (isset($other['snapshot']) && $now - $other['at'] <= transitionAge('xray')) {
            [$extra,$slots,$ready] = $other['snapshot'];
            $rows = nodeOnlineRows(array_merge($rows,$extra));
            $profiles = nodeOnlineProfiles(array_merge($profiles,$slots),$rows);
            $active = $active || $ready;
        } elseif (isset($other['snapshot'])) {
            unset($state[$side === 'new' ? 'old' : 'new']['snapshot']);
        }
    }
    transitionSave($pdo,$pair,$state);
}

function transitionOpenVpn(PDO $pdo, int $id, int $now, array $body, int $live, array $up): int
{
    if (!transitionPair($pdo,'openvpn',$id)) return $live;
    $pdo->beginTransaction();
    try {
        $pair = transitionPair($pdo,'openvpn',$id,true);
        if ($pair) {
            $state = json_decode($pair['state'],true);
            $side = transitionSide($pair);
            $healthy = $up && !in_array(0,$up,true) && isset($body['sessions']) && is_array($body['sessions']);
            if ($side === 'old' && $healthy) $state['instances'] = array_keys($up);
            if ($side === 'new' && array_diff($state['instances'] ?? [],array_keys($up))) $healthy = false;
            transitionSample($state,$side,'openvpn',$now,count((array)($body['sessions'] ?? [])),
                (bool)$healthy,!empty($body['closed']));
            $other = $state[$side === 'new' ? 'old' : 'new'] ?? [];
            if ($side && isset($other['at']) && $now - $other['at'] <= transitionAge('openvpn')) $live += $other['count'];
            transitionSave($pdo,$pair,$state);
        }
        $pdo->commit();
        return $live;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function transitionReady(array $state, string $kind, int $now): bool
{
    $confirmed = (int)($state['confirmed'] ?? 0);
    $cutoff = $now - max(86400,(int)($state['ttl'] ?? 0) * 2);
    if (empty($state['boot']) || !$confirmed || $confirmed > $cutoff || ($state['unknown'] ?? 0) >= $confirmed ||
        empty($state['quiet']) || $state['quiet'] > $cutoff || ($state['old']['count'] ?? 1) !== 0 ||
        ($state['new']['used'] ?? 0) < $confirmed) return false;
    foreach (['old','new'] as $side) {
        $s = $state[$side] ?? [];
        if (empty($s['healthy']) || $s['at'] > $now || $now - $s['at'] > transitionAge($kind) || $s['since'] > $cutoff) return false;
    }
    return true;
}
