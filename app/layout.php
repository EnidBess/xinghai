<?php
/**
 * 星海运维服务平台 - 页面框架
 *
 * 顶栏 + 横向导航 + 内容区，扁平运维风格。
 */

declare(strict_types=1);

/**
 * 输出页面头部与顶部导航。
 *
 * @param string $title  页面标题
 * @param string $active 当前导航标识
 */
function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'dashboard' => ['/dashboard.php', '工作台'],
        'tickets' => ['/tickets.php', '工单管理'],
        'assets' => ['/assets.php', '资产台账'],
        'sla' => ['/sla.php', 'SLA 监控'],
        'knowledge' => ['/knowledge.php', '知识库'],
        'shifts' => ['/shifts.php', '值班排班'],
        'changes' => ['/changes.php', '变更管理'],
        'settings' => ['/settings.php', '系统设置'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="/dashboard.php">
            <span class="brand-mark">XH</span>
            <span class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <em><?= e(APP_COMPANY) ?></em>
            </span>
        </a>
        <nav class="topnav">
            <?php foreach ($nav as $key => $item): ?>
            <a class="topnav-item<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item[0]) ?>"><?= e($item[1]) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="topbar-user">
            <span class="online-dot"></span>
            <span class="tu-name"><?= e($user['display_name'] ?? '') ?></span>
            <span class="tu-role"><?= e($user['role'] ?? '') ?></span>
            <a class="tu-exit" href="/logout.php">退出</a>
        </div>
    </div>
</header>
<main class="page">
    <div class="page-head">
        <div>
            <p class="eyebrow">运维服务中心 / <?= e($active === '' ? 'overview' : $active) ?></p>
            <h1><?= e($title) ?></h1>
        </div>
        <div class="page-head-side">
            <span class="clock"><?= e(date('Y-m-d H:i')) ?></span>
        </div>
    </div>
    <div class="page-body">
<?php
}

/**
 * 输出页面尾部。
 */
function render_footer(): void
{
    ?>
    </div>
    <footer class="page-foot">
        <span>© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?></span>
        <span>运维数据按内部管理制度留存与备份</span>
    </footer>
</main>
</body>
</html>
<?php
}

/**
 * 状态徽标样式。
 */
function status_class(string $status): string
{
    $map = [
        '已关闭' => 'ok',
        '已完成' => 'ok',
        '成功' => 'ok',
        '达标' => 'ok',
        '在用' => 'ok',
        '启用' => 'ok',
        '处理中' => 'info',
        '实施中' => 'info',
        '已批准' => 'info',
        '待验证' => 'info',
        '部分成功' => 'warn',
        '待受理' => 'warn',
        '待审批' => 'warn',
        '待检修' => 'warn',
        '临界' => 'warn',
        '未达标' => 'danger',
        '停用' => 'danger',
        '备件' => 'info',
        '紧急' => 'danger',
        '高' => 'danger',
        '中' => 'warn',
        '低' => 'info',
        '未开始' => 'info',
    ];

    return $map[$status] ?? 'info';
}
