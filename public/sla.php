<?php
/**
 * 星海运维服务平台 - SLA 监控（列表）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$ownerId = query_param('owner_id');
$isMet = query_param('is_met');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(s.monitor_no LIKE :kw OR s.ticket_no LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($ownerId !== '') {
    $where[] = 's.owner_id = :owner';
    $params[':owner'] = $ownerId;
}
if ($isMet !== '') {
    $where[] = 's.is_met = :met';
    $params[':met'] = $isMet;
}
if ($dateFrom !== '') {
    $where[] = 'date(s.checked_at) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'date(s.checked_at) <= :dt';
    $params[':dt'] = $dateTo;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM sla_monitors s' . $filterSql, $params);

$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT s.*, t.assignee AS ticket_assignee, e.display_name AS owner_name, e.role AS owner_role
     FROM sla_monitors s
     LEFT JOIN tickets t ON t.ticket_no = s.ticket_no
     LEFT JOIN engineers e ON e.eng_no = s.owner_id'
    . $filterSql
    . ' ORDER BY s.checked_at DESC, s.id DESC LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// 责任编号下拉：带上工程师姓名，避免只看到编号
$owners = db_rows(
    $pdo,
    'SELECT DISTINCT s.owner_id, e.display_name FROM sla_monitors s
     LEFT JOIN engineers e ON e.eng_no = s.owner_id
     ORDER BY s.owner_id'
);

$statRows = db_rows($pdo, 'SELECT is_met, COUNT(*) AS total FROM sla_monitors s' . $filterSql . ' GROUP BY is_met', $params);
$metCount = 0;
$missCount = 0;
$warnCount = 0;
foreach ($statRows as $row) {
    if ($row['is_met'] === '达标') {
        $metCount = (int)$row['total'];
    } elseif ($row['is_met'] === '未达标') {
        $missCount = (int)$row['total'];
    } else {
        $warnCount = (int)$row['total'];
    }
}
$rate = $total > 0 ? round($metCount / $total * 100, 1) : 0.0;

$metOptions = ['达标', '未达标', '临界'];

render_header('SLA 监控', 'sla');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">监控记录</p>
        <p class="kpi-value"><?= $total ?><span>项</span></p>
        <p class="kpi-foot">按检查时间倒序</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">达标率</p>
        <p class="kpi-value"><?= e((string)$rate) ?><span>%</span></p>
        <p class="kpi-foot">达标 <?= $metCount ?> 项 / 未达标 <?= $missCount ?> 项</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">临界记录</p>
        <p class="kpi-value <?= $warnCount > 0 ? 'is-warn' : '' ?>"><?= $warnCount ?><span>项</span></p>
        <p class="kpi-foot">需关注后续处置进度</p>
    </div>
</div>

<form class="toolbar" method="get" action="/sla.php">
    <div class="field">
        <label for="keyword">监控号 / 工单号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 SLA-2026 或 XH-TK">
    </div>
    <div class="field">
        <label for="owner_id">责任工程师</label>
        <select id="owner_id" name="owner_id">
            <option value="">全部工程师</option>
            <?php foreach ($owners as $item): ?>
            <option value="<?= e($item['owner_id']) ?>"<?= $ownerId === $item['owner_id'] ? ' selected' : '' ?>>
                <?= e($item['owner_id']) ?><?= $item['display_name'] !== null && $item['display_name'] !== '' ? ' · ' . e($item['display_name']) : '' ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="is_met">达标情况</label>
        <select id="is_met" name="is_met">
            <option value="">全部情况</option>
            <?php foreach ($metOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $isMet === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">开始日期</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">结束日期</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn btn-primary">筛选</button>
    <a class="btn btn-ghost" href="/sla.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>监控号</th>
                <th>关联工单</th>
                <th>责任工程师</th>
                <th>响应时限</th>
                <th>实际响应</th>
                <th>解决时限</th>
                <th>实际解决</th>
                <th>达标情况</th>
                <th>检查时间</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="9">
                    <div class="empty"><strong>没有符合条件的监控记录</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['monitor_no']) ?></td>
                <td><a href="/tickets.php?keyword=<?= e($row['ticket_no']) ?>"><?= e($row['ticket_no']) ?></a></td>
                <td>
                    <span class="mono"><?= e($row['owner_id']) ?></span>
                    <?php if (!empty($row['owner_name'])): ?>
                    <span class="sub"><?= e($row['owner_name']) ?> · <?= e($row['owner_role']) ?></span>
                    <?php else: ?>
                    <span class="sub">未匹配到人员</span>
                    <?php endif; ?>
                </td>
                <td><?= e($row['response_limit']) ?></td>
                <td class="num"><?= (int)$row['response_minutes'] > 0 ? (int)$row['response_minutes'] . ' 分钟' : '未响应' ?></td>
                <td><?= e($row['resolve_limit']) ?></td>
                <td class="num"><?= (int)$row['resolve_minutes'] > 0 ? (int)$row['resolve_minutes'] . ' 分钟' : '未结束' ?></td>
                <td><span class="badge <?= e(status_class((string)$row['is_met'])) ?>"><?= e($row['is_met']) ?></span></td>
                <td class="muted"><?= e(cn_datetime($row['checked_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '条监控记录', 'SLA 口径：响应 15/30 分钟，解决 4/8 小时'); ?>
<?php
render_footer();
