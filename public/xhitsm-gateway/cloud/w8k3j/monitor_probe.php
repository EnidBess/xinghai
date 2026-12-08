<?php
/**
 * 星海运维服务平台 - 云监控端点探测接口
 *
 * 接入云监控数据前，先探测对端监控接口是否可达并返回响应信息。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$endpoint = isset($_GET['endpoint']) ? (string)$_GET['endpoint'] : '';

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $endpoint,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_TIMEOUT => 10,
]);

$body = curl_exec($ch);
$statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$error = curl_error($ch);
curl_close($ch);

if (!is_string($body)) {
    $body = '';
}

json_out([
    'bridge' => 'xhitsm.ssrf.monitor_probe',
    'endpoint' => $endpoint,
    'status_code' => $statusCode,
    'content_type' => $contentType,
    'body' => mb_substr($body, 0, 4000),
    'error' => $error,
]);
