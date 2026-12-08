<?php
/**
 * 星海运维服务平台 - SLA 台账导出接口
 *
 * 运维周报生成时按责任工程师编号导出其负责的 SLA 记录。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$ownerId = isset($_GET['owner_id']) ? (string)$_GET['owner_id'] : '';

$sql = "SELECT monitor_no, is_met FROM sla_monitors WHERE owner_id = '" . $ownerId . "' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'monitor_no' => $row['monitor_no'],
            'is_met' => $row['is_met'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'xhitsm.sqli.sla_ledger',
    'owner_id' => $ownerId,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
