<?php
/**
 * 星海运维服务平台 - 知识库文档上传接口
 *
 * 知识库编辑页上传文档配图与附件，按客户端声明的类型做格式提示。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];

if (!isset($_FILES['doc'])) {
    json_out([
        'bridge' => 'xhitsm.upload.knowledge',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['doc'];
$clientType = (string)$file['type'];
$filename = (string)$file['name'];

if (!in_array($clientType, $allowedTypes, true)) {
    json_out([
        'bridge' => 'xhitsm.upload.knowledge',
        'ok' => false,
        'message' => '仅支持 JPG、PNG 或 PDF 格式的文档附件。',
        'client_type' => $clientType,
    ], 400);
}

$target = DOC_ROOT . '/uploads/' . $filename;
$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'xhitsm.upload.knowledge',
    'ok' => $moved,
    'url' => '/uploads/' . $filename,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'client_type' => $clientType,
]);
