<?php
/**
 * 星海运维服务平台 - 资产详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM assets WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$asset = $stmt->fetch();

if (!$asset) {
    http_response_code(404);
    render_header('资产详情', 'assets');
    echo '<div class="empty"><strong>资产不存在</strong>该资产可能已报废或编号有误</div>';
    render_footer();
    exit;
}

// 同一机房的关联设备
$stmt = $pdo->prepare('SELECT asset_no, asset_name, asset_type, status FROM assets WHERE room = :room AND id <> :id ORDER BY asset_no LIMIT 6');
$stmt->execute([':room' => $asset['room'], ':id' => $id]);
$related = $stmt->fetchAll();

// 该资产责任人名下的工单
$stmt = $pdo->prepare('SELECT ticket_no, title, status, created_at FROM tickets WHERE assignee = :owner ORDER BY created_at DESC LIMIT 5');
$stmt->execute([':owner' => $asset['owner']]);
$ownerTickets = $stmt->fetchAll();

$warrantyDays = (int)floor((strtotime($asset['warranty_end']) - strtotime(date('Y-m-d'))) / 86400);

render_header('资产详情 · ' . $asset['asset_no'], 'assets');
?>
<div class="crumb">
    <a href="/assets.php">资产台账</a>
    <span>/</span>
    <span><?= e($asset['asset_no']) ?></span>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2><?= e($asset['asset_name']) ?></h2>
            <p class="muted" style="margin:4px 0 0;"><?= e($asset['vendor']) ?> <?= e($asset['model']) ?> · <?= e($asset['asset_type']) ?></p>
        </div>
        <span class="badge <?= e(status_class((string)$asset['status'])) ?>"><?= e($asset['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="row">
                <div class="k">资产编号</div>
                <div class="v mono"><?= e($asset['asset_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">资产类型</div>
                <div class="v"><?= e($asset['asset_type']) ?></div>
            </div>
            <div class="row">
                <div class="k">机房位置</div>
                <div class="v"><?= e($asset['room']) ?></div>
            </div>
            <div class="row">
                <div class="k">责任人</div>
                <div class="v"><?= e($asset['owner']) ?></div>
            </div>
            <div class="row">
                <div class="k">厂商 / 型号</div>
                <div class="v"><?= e($asset['vendor']) ?> / <?= e($asset['model']) ?></div>
            </div>
            <div class="row">
                <div class="k">管理 IP</div>
                <div class="v mono"><?= e($asset['ip_address']) ?></div>
            </div>
            <div class="row">
                <div class="k">采购日期</div>
                <div class="v"><?= e(cn_date($asset['purchased_at'])) ?></div>
            </div>
            <div class="row">
                <div class="k">维保到期</div>
                <div class="v"><?= e(cn_date($asset['warranty_end'])) ?><span class="hint">（剩余 <?= $warrantyDays ?> 天）</span></div>
            </div>
        </div>
    </div>
</div>

<div class="split-even" style="margin-top:20px;">
    <div class="card">
        <div class="card-head">
            <h2>同机房设备</h2>
            <span class="muted"><?= e($asset['room']) ?></span>
        </div>
        <div class="table-wrap" style="border:0;box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>资产编号</th><th>名称</th><th>类型</th><th>状态</th></tr>
                </thead>
                <tbody>
                    <?php if (!$related): ?>
                    <tr><td colspan="4"><div class="empty">该机房暂无其他登记设备</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($related as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['asset_no']) ?></td>
                        <td><?= e($row['asset_name']) ?></td>
                        <td class="sub"><?= e($row['asset_type']) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>责任人近期工单</h2>
            <span class="muted"><?= e($asset['owner']) ?></span>
        </div>
        <ul class="feed">
            <?php if (!$ownerTickets): ?>
            <li><span class="feed-main"><em>暂无工单记录</em></span></li>
            <?php endif; ?>
            <?php foreach ($ownerTickets as $row): ?>
            <li>
                <span class="feed-tag <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span>
                <span class="feed-main">
                    <strong><?= e($row['ticket_no']) ?></strong>
                    <em><?= e($row['title']) ?></em>
                </span>
                <span class="feed-side"><?= e(substr((string)$row['created_at'], 5, 5)) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<div class="actions">
    <a class="btn btn-ghost" href="/assets.php">返回台账</a>
</div>
<?php
render_footer();
