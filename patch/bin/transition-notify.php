<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/app/Patch/TransitionAdmin.php';
require_once dirname(__DIR__).'/app/Patch/TransitionNotice.php';

function db(): PDO
{
    static $pdo;
    if ($pdo) return $pdo;
    require dirname(__DIR__).'/config/config.php';
    $address=empty($DB['db_socket'])?'host='.$DB['db_host']:'unix_socket='.$DB['db_socket'];
    return $pdo=new PDO('mysql:'.$address.';dbname='.$DB['db_database'].';charset=utf8mb4',
        $DB['db_username'],$DB['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function setting(string $name, ?string $default=null): ?string
{
    $st=db()->prepare('SELECT value FROM settings WHERE name=? LIMIT 1');
    $st->execute([$name]);
    $value=$st->fetchColumn();
    return $value===false?$default:(string)$value;
}
function fail(string $error, int $status=200): void
{
    throw new RuntimeException('transition check unavailable');
}

try {
    $pdo=db();
    $lock='ds-transitions-'.sha1((string)$pdo->query('SELECT DATABASE()')->fetchColumn());
    $st=$pdo->prepare('SELECT GET_LOCK(?,0)');
    $st->execute([$lock]);
    if ((int)$st->fetchColumn()!==1) exit;
    $st->closeCursor();
    foreach (transitionNoticeGroups($pdo) as $id=>$rows) {
        try {
            // Only check public DNS when all usage and timing requirements are met.
            if (!transitionNotice($rows,time(),false)) continue;
            $kind=$rows[0]['protocol'];
            $node=(int)$rows[0]['node_id'];
            $report=transitionReport(['kind'=>$kind,'id'=>$node,'action'=>'progress']);
            if (empty($report['ready'])) continue;
            $current=transitionGroup($kind,$node);
            if (!$current || $current[0]['group_id']!==$id) continue;
            if (!transitionDeliver($pdo,$current,time(),'transitionSendPrivate')) {
                echo "Telegram delivery pending\n";
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo "Transition recheck pending\n";
        }
    }
    $pdo->prepare('INSERT INTO settings (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)')
        ->execute(['transition_notice_last',(string)time()]);
} catch (Throwable $e) {
    fwrite(STDERR,"Transition monitor unavailable\n");
    exit(1);
}
