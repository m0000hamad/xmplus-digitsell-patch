<?php
/** Exercise the real PAYG save handler with no external database or session. */
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE settings(name TEXT PRIMARY KEY,value TEXT); CREATE TABLE "group"(id INTEGER); INSERT INTO "group" VALUES(2),(3),(4)');
function db(){return $GLOBALS['pdo'];}
function requireAdmin(){}
function requireToken(){if (($_POST['token']??'')!=='fixture') fail('token');}
function setting($key,$fallback) {
    $q=db()->prepare('SELECT value FROM settings WHERE name=?');
    $q->execute([$key]);
    $value=$q->fetchColumn();
    return $value===false ? $fallback : $value;
}
function putSetting($key,$value){db()->prepare('INSERT OR REPLACE INTO settings VALUES(?,?)')->execute([$key,$value]);}
class Saved extends Exception {}
class Rejected extends Exception {}
function done($data){throw new Saved();}
function fail($text){throw new Rejected($text);}
function checkGroups($default,$groups) {
    $data=paygAdminSettings();
    if ($data['payg_group']!==(string)$default || $data['payg_allowed_groups']!==$groups) throw new Exception('group mismatch');
}
$_SERVER['REQUEST_METHOD']='POST';
$_GET['do']='payg.save';
$_POST=['token'=>'fixture','payg_group'=>'4','payg_allowed_groups'=>['2','3','2']];
try {require __DIR__.'/../patch/app/Patch/Payg.php';} catch(Saved $e) {}
checkGroups(4,[2,3]);
foreach ([['99'],['0'],['abc'],'malformed'] as $invalid) {
    $_POST['payg_allowed_groups']=$invalid;
    try {paygAdminSave();throw new Exception('invalid group saved');} catch(Rejected $e) {}
    checkGroups(4,[2,3]);
}
$_POST['payg_group']='0';
$_POST['payg_allowed_groups']='';
try {paygAdminSave();} catch(Saved $e) {}
checkGroups(0,[]);
echo "PASS independent default, multiple groups, invalid submissions and deliberate clear\n";
