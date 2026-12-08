<?php
/**
 * 星海运维服务平台 - 值班排班（列表）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$person = query_param('person');
$shiftType = query_param('shift_type');
$month = query_param('month');

$where = [];
$params = [];

if ($person !== '') {
    $where[] = 'person = :person';
    $params[':person'] = $person;
}
if ($shiftType !== '') {
    $where[] = 'shift_type = :type';
    $params[':type'] = $shiftType;
}
if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
    $where[] = 'substr(shift_date, 1, 7) = :month';
    $params[':month'] = $month;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM shifts' . $filterSql, $params);
$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT * FROM shifts' . $filterSql . ' ORDER BY shift_date DESC, shift_type ASC LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$persons = db_column($pdo, 'SELECT DISTINCT person FROM shifts ORDER BY person');
$types = db_column($pdo, 'SELECT DISTINCT shift_type FROM shifts ORDER BY shift_type');

// 按人汇总班次数
$personStats = db_rows($pdo, 'SELECT person, COUNT(*) AS total FROM shifts GROUP BY person ORDER BY total DESC');
$maxPerson = 0;
foreach ($personStats as $row) {
    $maxPerson = max($maxPerson, (int)$row['total']);
}

render_header('值班排班', 'shifts');
?>
<div class="split-main" style="margin-bottom:20px;">
    <div class="card">
        <div class="card-head">
            <h2>班次分布</h2>
            <span class="muted">按值班人统计</span>
        </div>
        <div class="card-body">
            <?php foreach ($personStats as $row): ?>
            <div class="bar-row">
                <span class="bar-label"><?= e($row['person']) ?></span>
                <span class="bar-track"><i style="width:<?= $maxPerson > 0 ? (int)round((int)$row['total'] / $maxPerson * 100) : 0 ?>%"></i></span>
                <span class="bar-value"><?= (int)$row['total'] ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>排班说明</h2>
        </div>
        <div class="card-body">
            <ul class="rule-list">
                <li><span class="rule-tag">白班</span>08:30 至 18:00，负责光谷数据中心现场值守与工单受理。</li>
                <li><span class="rule-tag">夜班</span>18:00 至次日 08:30，负责监控告警响应与紧急处置。</li>
                <li><span class="rule-tag">备班</span>远程待命，接到通知后 30 分钟内到达现场。</li>
                <li><span class="rule-tag">节假日</span>按国家法定节假日单独排班，双人值守。</li>
            </ul>
        </div>
    </div>
</div>

<form class="toolbar" method="get" action="/shifts.php">
    <div class="field">
        <label for="person">值班人</label>
        <select id="person" name="person">
            <option value="">全部值班人</option>
            <?php foreach ($persons as $item): ?>
            <option value="<?= e($item) ?>"<?= $person === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="shift_type">班次类型</label>
        <select id="shift_type" name="shift_type">
            <option value="">全部类型</option>
            <?php foreach ($types as $item): ?>
            <option value="<?= e($item) ?>"<?= $shiftType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="month">月份</label>
        <input type="month" id="month" name="month" value="<?= e($month) ?>">
    </div>
    <button type="submit" class="btn btn-primary">筛选</button>
    <a class="btn btn-ghost" href="/shifts.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>班次号</th>
                <th>日期</th>
                <th>值班人</th>
                <th>联系电话</th>
                <th>班次类型</th>
                <th>备注</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="6">
                    <div class="empty"><strong>没有符合条件的班次</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['shift_no']) ?></td>
                <td><?= e(cn_date($row['shift_date'])) ?></td>
                <td><?= e($row['person']) ?></td>
                <td class="mono"><?= e($row['phone']) ?></td>
                <td><span class="badge <?= e($row['shift_type'] === '夜班' ? 'info' : 'ok') ?>"><?= e($row['shift_type']) ?></span></td>
                <td class="sub"><?= e($row['remark']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '条班次', '值班调整请提前两个工作日提交'); ?>
<?php
render_footer();
