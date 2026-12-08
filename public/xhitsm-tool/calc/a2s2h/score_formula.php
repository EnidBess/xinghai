<?php
/**
 * 星海运维服务平台 - 考核分值计算接口
 *
 * 运维绩效页面按自定义公式计算班组得分。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['formula'])) {
    $_POST['formula'] = '';
}

$result = null;
$echoed = '';
$error = '';

if ($_POST['formula'] !== '') {
    ob_start();
    try {
        eval('$result = ' . $_POST['formula'] . ';');
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'xhitsm.rce.score_formula',
    'formula' => (string)$_POST['formula'],
    'result' => $result,
    'output' => $echoed,
    'error' => $error,
]);
