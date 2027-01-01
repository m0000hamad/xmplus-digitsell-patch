<?php
// Entered after live admin role and CSRF checks. Avoid logging request bodies or SSH output.
if (!defined('ROOT')) exit;
if (!function_exists('proc_open')) fail('Python bridge unavailable');
$body = $_POST['request'] ?? '';
if (!is_string($body) || strlen($body) > 60000) fail('invalid request size');
$request = json_decode($body, true);
if (!is_array($request)) fail('invalid request');
require_once ROOT . '/app/Patch/TransferKeys.php';
$action = $request['action'] ?? '';
$vault = null;
if (in_array($action, ['keyList', 'keySave', 'keyDelete'], true)) {
    $vault = new TransferKeys($patchAdminId);
    if ($action === 'keyList') done(['result' => $vault->all()]);
    if ($action === 'keyDelete') {
        $vault->remove($request['keyId'] ?? '');
        done(['result' => true]);
    }
    if (!is_string($request['secret'] ?? null) || strlen($request['secret']) > 16384) fail('invalid private key');
    $request['secret'] = trim(str_replace("\r\n", "\n", $request['secret'])) . "\n";
}
foreach (['source', 'target', 'host'] as $side) {
    if (($request[$side]['method'] ?? '') !== 'saved') continue;
    if (!$vault) $vault = new TransferKeys($patchAdminId);
    $vault->useKey($request[$side]);
}
$upload = null;
if (($request['action'] ?? '') === 'stage') {
    $file = $_FILES['archive'] ?? [];
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        fail('Upload failed. Use direct transfer or CLI for large archives.');
    }
    $upload = fopen($file['tmp_name'], 'rb');
    if (!$upload) fail('cannot read upload');
}
@set_time_limit(1800);
$proc = @proc_open(['/usr/bin/python3', '-B', '-E', '-s', ROOT . '/bin/node-transfer.py'],
    [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes, ROOT, ['PATH'=>'/usr/bin:/bin']);
if (!is_resource($proc)) fail('cannot start migration bridge');
// open_basedir excludes /dev/null. The bridge handles errors as JSON.
fclose($pipes[2]);
$input = json_encode($request) . "\n";
while ($input !== '') {
    $wrote = @fwrite($pipes[0], $input);
    if (!$wrote) break;
    $input = substr($input, $wrote);
}
if ($upload) {
    @stream_copy_to_stream($upload, $pipes[0]);
    fclose($upload);
}
fclose($pipes[0]);
$head = fread($pipes[1], 4);
if (($request['action'] ?? '') === 'backup' && $head === 'DSB1') {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="digitsell.dsb"');
    echo $head;
    fpassthru($pipes[1]);
    fclose($pipes[1]);
    proc_close($proc);
    exit;
}
$data = json_decode($head . stream_get_contents($pipes[1], 65536), true);
fclose($pipes[1]);
$status = proc_close($proc);
if ($status !== 0 || !is_array($data)) fail('migration bridge unavailable');
if (empty($data['ok'])) fail($data['error'] ?? 'operation failed');
if ($action === 'keySave') {
    done(['result' => $vault->save($request['label'] ?? '', $data['result'], $request['secret'])]);
}
done(['result' => $data['result']]);
