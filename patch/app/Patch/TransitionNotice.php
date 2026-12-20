<?php
declare(strict_types=1);

require_once __DIR__.'/NodeTransition.php';

/** All members must pass together. An old approval is never a substitute for a fresh heartbeat. */
function transitionNotice(array $rows, int $now, bool $requireApproval = true): ?array
{
    if (!$rows) return null;
    $first=$rows[0];
    $labels=[]; $epoch=[$first['group_id']]; $sent=[];
    foreach ($rows as $row) {
        $state=json_decode($row['state'],true);
        if (!is_array($state) || $row['group_id']!==$first['group_id'] ||
            $row['source_ip']!==$first['source_ip'] || $row['target_ip']!==$first['target_ip'] ||
            !transitionReady($state,$row['protocol'],$now)) return null;
        if ($requireApproval && (empty($state['approved']) || $now-$state['approved']>150 || $state['approved']>$now)) return null;
        $labels[]=($row['protocol']==='xray'?'Xray':'OpenVPN').' #'.$row['node_id'];
        $epoch[]=[$row['protocol'],$row['node_id'],$state['confirmed'],$state['quiet'],$state['new']['since']];
        $sent[]=$state['shutdown_notice'] ?? '';
    }
    $key=hash('sha256',json_encode($epoch));
    $text="✅ انتقال ".implode(' و ',$labels)." تأیید شد.\n"
        ."اتصال فعالی روی مبدأ گزارش نمی‌شود و مهلت پایش تمام شده است.\n"
        ."می‌توانید سرور قبلی ".$first['source_ip']." را خاموش کنید.\n"
        ."سرور جدید ".$first['target_ip']." روشن بماند.\n"
        ."پیش از خاموشی وضعیت زنده را در پنل بررسی کنید. سرور قبلی را فعلاً حذف نکنید.";
    return ['key'=>$key,'text'=>$text,'sent'=>in_array($key,$sent,true)];
}

function transitionNoticeGroups(PDO $pdo): array
{
    $groups=[];
    $query=$pdo->query('SELECT * FROM node_transition ORDER BY group_id, protocol, node_id');
    while ($row=$query->fetch(PDO::FETCH_ASSOC)) $groups[$row['group_id']][]=$row;
    return $groups;
}

function transitionNotices(PDO $pdo, int $now): array
{
    $out=[];
    $test = $pdo->query("SELECT value FROM settings WHERE name='transition_notice_test'")->fetchColumn();
    $expires = (int)$test;
    if ($expires > $now && $expires <= $now + 900) {
        $out[] = ['key'=>'test-'.$expires,'text'=>transitionNoticeTestText(),'sent'=>false];
    }
    foreach (transitionNoticeGroups($pdo) as $rows) {
        $notice=transitionNotice($rows,$now);
        if ($notice) $out[]=$notice;
    }
    return $out;
}

function transitionNoticeTestText(): string
{
    return '🧪 آزمایشی — اعلان پایش انتقال دیجیتسل. این پیام مجوز خاموش‌کردن سرور نیست.';
}

function transitionSendPrivate(PDO $pdo, string $text): bool
{
    // Do not broadcast migration information to groups, customers or other configured bots.
    $chat=trim((string)setting('telegramchatid',''));
    $token=trim((string)setting('telegramtoken',''));
    if (!preg_match('/^[1-9][0-9]{3,18}$/D',$chat) || !preg_match('/^[0-9]+:[\w-]+$/D',$token)) return false;
    $st=$pdo->prepare('SELECT 1 FROM user WHERE role>0 AND telegram_id=? LIMIT 1');
    $st->execute([$chat]);
    if (!$st->fetchColumn()) return false;
    $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$chat,'text'=>$text,'protect_content'=>'true']),
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10]);
    $result=json_decode((string)curl_exec($ch),true);
    curl_close($ch);
    return !empty($result['ok']) && !empty($result['result']['message_id']);
}

function transitionDeliver(PDO $pdo, array $rows, int $now, callable $send): bool
{
    $notice=transitionNotice($rows,$now);
    if (!$notice || $notice['sent']) return true;
    if (!$send($pdo,$notice['text'])) return false;
    // Do not hold a transaction over Telegram. Re-read under lock to retain new samples.
    $pdo->beginTransaction();
    try {
        $sql='SELECT * FROM node_transition WHERE group_id=? ORDER BY protocol,node_id';
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') $sql.=' FOR UPDATE';
        $query=$pdo->prepare($sql);
        $query->execute([$rows[0]['group_id']]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $s=json_decode($row['state'],true);
            $s['shutdown_notice']=$notice['key'];
            $s['shutdown_sent_at']=$now;
            transitionSave($pdo,$row,$s);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
