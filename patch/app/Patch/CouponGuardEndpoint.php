<?php
declare(strict_types=1);

use App\Patch\CouponGuard;
use App\Patch\Tehran;

function guardBrowser(): string
{
    $key = $_COOKIE['__Host-ds_guard'] ?? '';
    if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/D',$key)) {
        $key = bin2hex(random_bytes(32));
        setcookie('__Host-ds_guard',$key,['expires'=>time()+15552000,'secure'=>true,
            'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
    }
    return hash('sha256',$key);
}

function guardSend(string $chat, string $message): bool
{
    $token = trim((string)setting('telegramtoken',''));
    if (!function_exists('curl_init') || !preg_match('/^[1-9][0-9]{3,18}$/D',$chat)
        || !preg_match('/^[0-9]+:[\w-]+$/D',$token)) return false;
    $ch = curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$chat,'text'=>$message,'protect_content'=>'true']),
        CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6]);
    $result = json_decode((string)curl_exec($ch),true);
    curl_close($ch);
    return !empty($result['ok']) && !empty($result['result']['message_id']);
}

function guardRequest(string $action): void
{
    header('Cache-Control: private, no-store');
    if ($_SERVER['REQUEST_METHOD']!=='POST' || ($_SERVER['HTTP_X_DIGITSELL_GUARD']??'')!=='1') fail('Invalid request',403);
    $guard = new CouponGuard(db());
    if ($action==='couponrules.notice') {
        $uid = invoiceSession();
        $guard->remember($uid,guardBrowser());
        if (isset($_POST['ack'])) {
            invoiceWrite();
            $guard->acknowledge($uid,(int)$_POST['ack']);
        }
        done(['notice'=>$guard->notice($uid),'token'=>invoiceToken()]);
    }
    $admin = requireAdmin();
    if (isset($_POST['decision'])) {
        requireToken();
        $id = (int)($_POST['id']??0);
        $decision = (string)$_POST['decision'];
        $chats = $guard->decide($id,$decision,$admin);
        $messages = ['warn'=>CouponGuard::WARNING,'hold'=>CouponGuard::HOLD,'ban'=>CouponGuard::BAN];
        if (isset($messages[$decision])) {
            $sent = 0;
            foreach ($chats as $chat) {
                if (guardSend((string)$chat,$messages[$decision])) $sent++;
            }
            db()->prepare('UPDATE patch_cg_case SET delivery=? WHERE id=? AND outcome=?')
                ->execute([$sent.'/'.count($chats),$id,$decision]);
        }
    }
    $_SESSION['patch_csrf'] ??= bin2hex(random_bytes(32));
    $rows = db()->query("SELECT c.*,u.email,p.email AS prior_email,m.stage,m.notice,
        (SELECT GROUP_CONCAT(uid ORDER BY uid) FROM patch_cg_member WHERE family=m.family) AS linked,
        (SELECT MIN(seen) FROM patch_cg_member WHERE family=m.family AND seen>0) AS acknowledged
        FROM patch_cg_case c LEFT JOIN user u ON u.id=c.uid LEFT JOIN user p ON p.id=c.prior_uid
        LEFT JOIN patch_cg_member m ON m.uid=c.prior_uid
        ORDER BY (c.outcome='pending') DESC,(m.notice=c.id) DESC,c.id DESC")->fetchAll();
    foreach ($rows as &$row) {
        $row['date'] = Tehran::display($row['created']);
        $row['repeat'] = $row['stage']==1 && $row['acknowledged'] && $row['acknowledged']+60<$row['created'];
    }
    done(['rows'=>$rows,'token'=>$_SESSION['patch_csrf']]);
}
