<?php
/**
 * 星海运维服务平台 - 监测节点连通性接口
 *
 * 巡检页面用于检查监测主机是否可达，返回 ping 往返结果。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_GET['host'])) {
    $_GET['host'] = '';
}

$command = 'ping -n 2 ' . $_GET['host'] . ' 2>&1';
$out = [];
$code = 0;

exec('ping -n 2 ' . $_GET['host'] . ' 2>&1', $out, $code);

json_out([
    'bridge' => 'xhitsm.cmd.node_ping',
    'host' => (string)$_GET['host'],
    'command' => $command,
    'exit_code' => $code,
    'output' => cmd_output($out),
]);
