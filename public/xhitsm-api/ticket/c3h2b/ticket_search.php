<?php
/**
 * 星海运维服务平台 - 工单快捷检索接口
 *
 * 服务台在受理页面按工单号前缀做即时检索，返回工单号与当前状态。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$code = isset($_GET['code']) ? (string)$_GET['code'] : '';

$sql = "SELECT ticket_no, status FROM tickets WHERE ticket_no LIKE '%" . $code . "%' ORDER BY id DESC LIMIT 50";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'ticket_no' => $row['ticket_no'],
            'status' => $row['status'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'xhitsm.sqli.ticket_search',
    'code' => $code,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
