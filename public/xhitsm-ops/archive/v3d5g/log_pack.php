<?php
/**
 * 星海运维服务平台 - 日志归档打包接口
 *
 * 例行归档时把指定日志目录打包为压缩包，供归档岗保存留存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['dir'])) {
    $_POST['dir'] = '';
}

// Windows 下优先使用系统自带 bsdtar，避免 Git Bash 的 GNU tar 无法解析盘符路径
$tarBin = (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\Windows\\System32\\tar.exe'))
    ? 'C:\\Windows\\System32\\tar.exe'
    : 'tar';

$pack = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xhpkg_' . date('YmdHis') . '.tar.gz';
$command = $tarBin . ' -czf ' . $pack . ' -C ' . $_POST['dir'] . ' . 2>&1';

$out = [];
$code = 0;

if ((string)$_POST['dir'] !== '') {
    exec($tarBin . ' -czf ' . $pack . ' -C ' . $_POST['dir'] . ' . 2>&1', $out, $code);
}

json_out([
    'bridge' => 'xhitsm.cmd.log_pack',
    'dir' => (string)$_POST['dir'],
    'archive' => $pack,
    'command' => $command,
    'exit_code' => $code,
    'output' => cmd_output($out),
]);
