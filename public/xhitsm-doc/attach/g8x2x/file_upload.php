<?php
/**
 * 星海运维服务平台 - 工单附件上传接口
 *
 * 受理页面支持上传现场照片、截图等附件，落盘到附件目录后返回访问地址。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_FILES['file'])) {
    json_out([
        'bridge' => 'xhitsm.upload.attach',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['file'];
$filename = (string)$file['name'];
$target = DOC_ROOT . '/uploads/' . $filename;

$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'xhitsm.upload.attach',
    'ok' => $moved,
    'url' => '/uploads/' . $filename,
    'filename' => $filename,
    'size' => (int)$file['size'],
]);
