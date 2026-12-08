<?php
/**
 * 星海运维服务平台 - 资产溯源接口
 *
 * 资产盘点时按资产编号追溯设备名称与当前状态。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$assetNo = isset($_GET['asset_no']) ? (string)$_GET['asset_no'] : '';

$sql = "SELECT asset_no, asset_name FROM assets WHERE asset_no = '" . $assetNo . "' ORDER BY id DESC";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'asset_no' => $row['asset_no'],
            'asset_name' => $row['asset_name'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'xhitsm.sqli.asset_trace',
    'asset_no' => $assetNo,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
