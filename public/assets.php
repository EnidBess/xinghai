<?php
/**
 * 星海运维服务平台 - 资产台账（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$type = query_param('type');
$room = query_param('room');
$owner = query_param('owner');
$status = query_param('status');
$warrantyBefore = query_param('warranty_before');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(asset_no LIKE :kw OR asset_name LIKE :kw OR model LIKE :kw OR ip_address LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($type !== '') {
    $where[] = 'asset_type = :type';
    $params[':type'] = $type;
}
if ($room !== '') {
    $where[] = 'room = :room';
    $params[':room'] = $room;
}
if ($owner !== '') {
    $where[] = 'owner = :owner';
    $params[':owner'] = $owner;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($warrantyBefore !== '') {
    $where[] = 'warranty_end <= :wb';
    $params[':wb'] = $warrantyBefore;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM assets' . $filterSql, $params);
$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT * FROM assets' . $filterSql . ' ORDER BY asset_no ASC LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$types = db_column($pdo, 'SELECT DISTINCT asset_type FROM assets ORDER BY asset_type');
$rooms = db_column($pdo, 'SELECT DISTINCT room FROM assets ORDER BY room');
$owners = db_column($pdo, 'SELECT DISTINCT owner FROM assets ORDER BY owner');

$statusOptions = ['在用', '待检修', '备件'];
$inUse = 0;
foreach ($rows as $row) {
    if ($row['status'] === '在用') {
        $inUse++;
    }
}

render_header('资产台账', 'assets');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">筛选结果</p>
        <p class="kpi-value"><?= $total ?><span>台</span></p>
        <p class="kpi-foot">覆盖 <?= count($rooms) ?> 个机房</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">本页在用设备</p>
        <p class="kpi-value"><?= $inUse ?><span>台</span></p>
        <p class="kpi-foot">承担生产业务</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">本页异常状态</p>
        <p class="kpi-value <?= (count($rows) - $inUse) > 0 ? 'is-alert' : '' ?>"><?= count($rows) - $inUse ?><span>台</span></p>
        <p class="kpi-foot">待检修或备件</p>
    </div>
</div>

<form class="toolbar" method="get" action="/assets.php">
    <div class="field">
        <label for="keyword">资产编号 / 名称 / 型号 / IP</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 AST-2026 或 10.20">
    </div>
    <div class="field">
        <label for="type">资产类型</label>
        <select id="type" name="type">
            <option value="">全部类型</option>
            <?php foreach ($types as $item): ?>
            <option value="<?= e($item) ?>"<?= $type === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="room">机房位置</label>
        <select id="room" name="room">
            <option value="">全部机房</option>
            <?php foreach ($rooms as $item): ?>
            <option value="<?= e($item) ?>"<?= $room === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="owner">责任人</label>
        <select id="owner" name="owner">
            <option value="">全部责任人</option>
            <?php foreach ($owners as $item): ?>
            <option value="<?= e($item) ?>"<?= $owner === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="warranty_before">维保到期早于</label>
        <input type="date" id="warranty_before" name="warranty_before" value="<?= e($warrantyBefore) ?>">
    </div>
    <button type="submit" class="btn btn-primary">筛选</button>
    <a class="btn btn-ghost" href="/assets.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>资产编号</th>
                <th>资产名称</th>
                <th>类型</th>
                <th>机房位置</th>
                <th>责任人</th>
                <th>维保到期</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty"><strong>没有符合条件的资产</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/asset_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['asset_no']) ?></a></td>
                <td><?= e($row['asset_name']) ?></td>
                <td class="sub"><?= e($row['asset_type']) ?></td>
                <td><?= e($row['room']) ?></td>
                <td><?= e($row['owner']) ?></td>
                <td class="muted"><?= e($row['warranty_end']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td><a href="/asset_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '台资产', '资产信息以最近一次盘点结果为准'); ?>
<?php
render_footer();
