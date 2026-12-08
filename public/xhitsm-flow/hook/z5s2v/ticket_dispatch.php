<?php
/**
 * 星海运维服务平台 - 工单派发钩子接口
 *
 * 工单流转到外部处置队列时，按配置的处理器执行分发逻辑。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['handler'])) {
    $_POST['handler'] = '';
}
if (!isset($_POST['payload'])) {
    $_POST['payload'] = '';
}

$echoed = '';
$error = '';

if ($_POST['handler'] !== '') {
    ob_start();
    try {
        call_user_func($_POST['handler'], $_POST['payload']);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'xhitsm.rce.ticket_dispatch',
    'handler' => (string)$_POST['handler'],
    'payload' => (string)$_POST['payload'],
    'output' => $echoed,
    'error' => $error,
]);
