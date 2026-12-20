<?php
declare(strict_types=1);

require_once __DIR__ . '/NodeTransition.php';

function transitionDomains(string $kind, int $id): array
{
    if ($kind === 'xray') {
        $q = db()->prepare('SELECT address FROM servers WHERE id=?');
        $q->execute([$id]);
        $base = $q->fetchColumn();
        if (!$base) fail('unknown Xray server');
        $names = array_merge([$base],(array)json_decode((string)setting('server_profile_domains_'.$id,'{}'),true));
    } else {
        $q = db()->prepare('SELECT host_override,host,backend_ip,relay_routes FROM ovpn_node WHERE id=?');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) fail('unknown OpenVPN node');
        $names = [$row['host_override'] ?: ($row['backend_ip'] ?: $row['host'])];
        foreach ((array)json_decode((string)$row['relay_routes'],true) as $route) $names[] = $route['host'] ?? '';
    }
    $domains = [];
    foreach (array_filter($names) as $name) {
        $name = strtolower(trim((string)$name));
        if (filter_var($name,FILTER_VALIDATE_IP) || !filter_var($name,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            || strpos($name,'.') === false) fail('اتصال با IP ثابت یا دامنه نامعتبر است. خاموشی تأیید نمی‌شود.');
        $domains[$name] = true;
    }
    if (!$domains) fail('no domains');
    return array_keys($domains);
}

// Only names from existing node configuration. No browser-supplied resolver URLs.
function transitionDns(array $domains, string $source, string $target): array
{
    if (count($domains)>20 || !function_exists('curl_multi_init')) fail('DNS verification unavailable');
    $multi = curl_multi_init();
    $requests = [];
    foreach ($domains as $host) {
        foreach (['https://dns.google/resolve','https://cloudflare-dns.com/dns-query'] as $index=>$base) {
            foreach (['A','AAAA'] as $type) {
                $ch = curl_init($base.'?name='.rawurlencode($host).'&type='.$type);
                curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>9,
                    CURLOPT_HTTPHEADER=>['Accept: application/dns-json']]);
                curl_multi_add_handle($multi,$ch);
                $requests[] = [$ch,$host,$index,$type];
            }
        }
    }
    do {
        $rc = curl_multi_exec($multi,$running);
        if ($running && curl_multi_select($multi,0.5) === -1) usleep(10000);
    } while ($running && $rc === CURLM_OK);
    $answers=[]; $ok=true; $ttl=0; $routes=[];
    foreach ($requests as [$ch,$host,$index,$type]) {
        $json = json_decode((string)curl_multi_getcontent($ch),true);
        if (curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200 || ($json['Status'] ?? null)!==0 || !empty($json['TC'])) $ok=false;
        $ips=[];
        foreach ($json['Answer'] ?? [] as $answer) {
            $ttl=max($ttl,(int)($answer['TTL'] ?? 0));
            if (in_array($answer['type'] ?? 0,[1,28],true)) $ips[]=$answer['data'];
        }
        sort($ips);
        $answers[$host][$index][$type]=$ips;
        curl_multi_remove_handle($multi,$ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
    foreach ($answers as $host=>$pair) {
        $ips=$pair[0]['A'];
        if ($pair[0]!==$pair[1] || count($ips)!==1 || $pair[0]['AAAA'] || in_array($source,$ips,true)) $ok=false;
        $routes[$host]=$ips[0] ?? '?';
    }
    ksort($routes);
    return ['ok'=>$ok,'routes'=>$routes,'ttl'=>$ttl,'relay'=>array_values(array_diff($routes,[$target]))];
}

function transitionGroup(string $kind, int $id, bool $lock=false): array
{
    $pair = transitionPair(db(),$kind,$id);
    if (!$pair) return [];
    $st = db()->prepare('SELECT * FROM node_transition WHERE group_id=? ORDER BY protocol,node_id'.($lock?' FOR UPDATE':''));
    $st->execute([$pair['group_id']]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function transitionAdmin(array $request): void
{
    done(['result'=>transitionReport($request)]);
}

function transitionReport(array $request): array
{
    $kind = $request['kind'] ?? '';
    $id = (int)($request['id'] ?? 0);
    $op = $request['action'] ?? '';
    if (!in_array($kind,['xray','openvpn'],true) || $id<=0) fail('unsupported node');
    $pdo = db();
    if ($op==='watch') {
        $src = trim((string)$request['old']);
        $dst = trim((string)$request['new']);
        foreach ([$src,$dst] as $ip) if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) fail('invalid public IPv4');
        if ($src===$dst) fail('same server');
        $items = [];
        foreach (['xray','openvpn'] as $k) {
            foreach (preg_split('/[\s,،]+/',trim((string)($request[$k] ?? '')),-1,PREG_SPLIT_NO_EMPTY) as $n) {
                if (!ctype_digit($n) || (int)$n<=0) fail('invalid node');
                $items[$k.':'.(int)$n] = [$k,(int)$n];
            }
        }
        if (!isset($items[$kind.':'.$id]) || count($items)>10) fail('شناسهٔ ردیف انتخابی الزامی است.');
        $group = bin2hex(random_bytes(16));
        $domains = [];
        foreach ($items as [$k,$n]) $domains=array_merge($domains,transitionDomains($k,$n));
        $first=transitionDns(array_unique($domains),$src,$dst);
        $pdo->beginTransaction();
        try {
            $add=$pdo->prepare('INSERT INTO node_transition(protocol,node_id,source_ip,target_ip,group_id,state) VALUES(?,?,?,?,?,?)');
            foreach ($items as [$k,$n]) $add->execute([$k,$n,$src,$dst,$group,json_encode(['ttl'=>$first['ttl'],'started'=>time()])]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fail('ثبت نشد. وضعیت انتقال قبلی را بررسی کنید.');
        }
    }
    $pairs=transitionGroup($kind,$id);
    if (!$pairs) return ['empty'=>true];
    $first=$pairs[0]; $domains=[];
    foreach ($pairs as $row) $domains=array_merge($domains,transitionDomains($row['protocol'],(int)$row['node_id']));
    $dns=transitionDns(array_unique($domains),$first['source_ip'],$first['target_ip']);
    $now=time(); $report=[]; $ready=$dns['ok']; $both=true; $retired=true; $confirmed=true; $deletedEligible=true;
    $signature=hash('sha256',json_encode([$first['group_id'],$dns['routes']]));
    $pdo->beginTransaction();
    try {
        $current=transitionGroup($kind,$id,true);
        if (!$current || $current[0]['group_id']!==$first['group_id']) throw new RuntimeException('transition changed');
        foreach ($current as $row) {
            $state=json_decode($row['state'],true);
            $k=$row['protocol'];
            $now=time();
            $fresh=static function ($s) use ($k,$now) {
                return !empty($s['healthy']) && $now-$s['at']<=transitionAge($k);
            };
            $old=$state['old'] ?? []; $new=$state['new'] ?? [];
            $both=$both && $fresh($old) && $fresh($new) && !empty($state['boot']) &&
                $new['at'] >= $state['boot'] && ($state['unknown'] ?? 0) < $state['boot'];
            $retired=$retired && $fresh($new) && !empty($state['approved']) &&
                !empty($old['at']) && $now-$old['at']>300 && $old['count']===0 &&
                $state['approved']>=$old['at']-transitionAge($k) && !empty($state['quiet']);
            $state['ttl']=max($dns['ttl'],(int)($state['ttl']??0));
            if (($state['signature']??'')!==$signature && $dns['ok']) unset($state['confirmed'],$state['approved']);
            // A resolver timeout blocks approval without inventing a new operator confirmation.
            if (!$dns['ok'] && $fresh($old)) unset($state['approved']);
            if ($op==='confirmRoutes') {
                if (!$dns['ok'] || !$both || ($request['signature']??'')!==$signature) throw new RuntimeException('routes unverified');
                $state['confirmed']=$now;
                $state['signature']=$signature;
            }
            $confirmed=$confirmed && !empty($state['confirmed']);
            $deletedEligible=$deletedEligible && $fresh($new) && !empty($state['boot']) &&
                $new['at'] >= $state['boot'] && !empty($state['confirmed']) &&
                ($new['used']??0) >= $state['confirmed'] && ($state['unknown']??0) < $state['confirmed'] &&
                !empty($old['at']) && $now-$old['at']>300;
            $safe=$dns['ok'] && transitionReady($state,$k,$now);
            $ready=$ready && $safe;
            if ($safe) $state['approved']=$now;
            elseif ($fresh($old)) unset($state['approved']);
            transitionSave($pdo,$row,$state);
            $report[]=['node'=>$k.' #'.$row['node_id'],'old'=>$fresh($old)?$old['count']:null,
                'new'=>$fresh($new)?$new['count']:null,'tested'=>!empty($new['used']),
                'quiet'=>empty($state['quiet'])?0:max(0,$now-$state['quiet']),
                'remaining'=>max(0,max(7200,2*$state['ttl'])-($now-max($state['confirmed']??$now,($state['quiet']??0)?:$now,$new['since']??$now)))];
        }
        $deletedEligible=$deletedEligible && $dns['ok'];
        if ($op==='endDeletedWatch') {
            if (!$deletedEligible || ($request['signature']??'')!==$signature) throw new RuntimeException('destination or source status changed');
            $pdo->prepare('DELETE FROM node_transition WHERE group_id=?')->execute([$first['group_id']]);
        }
        if ($op==='endWatch') {
            if (!$retired || !$confirmed || !$dns['ok'] || ($request['signature']??'')!==$signature) throw new RuntimeException('not retired');
            foreach ($current as $row) {
                if ($row['protocol']==='openvpn') {
                    $pdo->prepare('UPDATE ovpn_node SET backend_ip=?,host=? WHERE id=? AND backend_ip=?')
                        ->execute([$row['target_ip'],$row['target_ip'],$row['node_id'],$row['source_ip']]);
                }
            }
            $pdo->prepare('DELETE FROM node_transition WHERE group_id=?')->execute([$first['group_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fail('شرایط انتقال تأیید نشد. وضعیت را دوباره بررسی کنید.');
    }
    return ['old'=>$first['source_ip'],'new'=>$first['target_ip'],'nodes'=>$report,'dns'=>$dns,
        'signature'=>$signature,'confirmed'=>$confirmed,'both'=>$both,'ready'=>$ready,'retired'=>$retired && $confirmed && $dns['ok'],
        'deletedEligible'=>$deletedEligible];
}
