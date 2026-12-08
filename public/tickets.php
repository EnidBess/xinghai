<?php
/**
 * 星海运维服务平台 - 工单管理（列表 + 筛选 + 新建）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$notice = '';

// ---------- 新建工单 ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    if (post_param('action') === 'create') {
        $title = post_param('title');
        $category = post_param('category');
        $priority = post_param('priority');
        $requester = post_param('requester');
        $source = post_param('source');
        $description = post_param('description');

        if ($title === '') {
            $errors[] = '请填写工单标题。';
        }
        if (mb_strlen($title) > 80) {
            $errors[] = '工单标题不超过 80 个字符。';
        }
        if ($category === '') {
            $errors[] = '请选择工单分类。';
        }
        if (!in_array($priority, ['紧急', '高', '中', '低'], true)) {
            $errors[] = '请选择优先级。';
        }
        if ($requester === '') {
            $errors[] = '请填写报障人。';
        }
        if (!in_array($source, ['服务台', '监控告警', '巡检发现', '电话报障'], true)) {
            $errors[] = '请选择工单来源。';
        }
        if ($description === '') {
            $errors[] = '请填写故障描述。';
        }

        if (!$errors) {
            $prefix = 'XH-TK-' . date('Y') . '-';
            $lastNo = (string)db_scalar(
                $pdo,
                'SELECT ticket_no FROM tickets WHERE ticket_no LIKE :prefix ORDER BY ticket_no DESC LIMIT 1',
                [':prefix' => $prefix . '%']
            );
            $seq = $lastNo !== '' ? (int)substr($lastNo, -4) + 1 : 1;
            $ticketNo = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);

            $stmt = $pdo->prepare(
                'INSERT INTO tickets (ticket_no, title, category, priority, assignee, status, requester, source, created_at, description)
                 VALUES (:no, :title, :category, :priority, :assignee, :status, :requester, :source, :created_at, :description)'
            );
            $stmt->execute([
                ':no' => $ticketNo,
                ':title' => $title,
                ':category' => $category,
                ':priority' => $priority,
                ':assignee' => '待指派',
                ':status' => '待受理',
                ':requester' => $requester,
                ':source' => $source,
                ':created_at' => date('Y-m-d H:i:s'),
                ':description' => $description,
            ]);

            ticket_event_add($pdo, $ticketNo, '创建', '服务台', '由' . $source . '生成，报障人' . $requester);

            $notice = '工单 ' . $ticketNo . ' 已创建，等待派单。';
            $_POST = [];
        }
    }
}

$keyword = query_param('keyword');
$category = query_param('category');
$priority = query_param('priority');
$status = query_param('status');
$assignee = query_param('assignee');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(ticket_no LIKE :kw OR title LIKE :kw OR requester LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($category !== '') {
    $where[] = 'category = :category';
    $params[':category'] = $category;
}
if ($priority !== '') {
    $where[] = 'priority = :priority';
    $params[':priority'] = $priority;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($assignee !== '') {
    $where[] = 'assignee = :assignee';
    $params[':assignee'] = $assignee;
}
if ($dateFrom !== '') {
    $where[] = 'date(created_at) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'date(created_at) <= :dt';
    $params[':dt'] = $dateTo;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM tickets' . $filterSql, $params);
$openCount = (int)db_scalar(
    $pdo,
    'SELECT COUNT(*) FROM tickets' . ($where ? $filterSql . ' AND' : ' WHERE') . " status IN ('待受理','处理中','待验证')",
    $params
);
$urgentCount = (int)db_scalar(
    $pdo,
    'SELECT COUNT(*) FROM tickets' . ($where ? $filterSql . ' AND' : ' WHERE') . " priority = '紧急'",
    $params
);

$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT * FROM tickets' . $filterSql . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$categories = db_column($pdo, 'SELECT DISTINCT category FROM tickets ORDER BY category');
$assignees = db_column($pdo, "SELECT DISTINCT assignee FROM tickets WHERE assignee <> '待指派' ORDER BY assignee");

$priorityOptions = ['紧急', '高', '中', '低'];
$statusOptions = ['待受理', '处理中', '待验证', '已关闭'];
$sourceOptions = ['服务台', '监控告警', '巡检发现', '电话报障'];

$token = csrf_token();

render_header('工单管理', 'tickets');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">筛选结果</p>
        <p class="kpi-value"><?= $total ?><span>张</span></p>
        <p class="kpi-foot">符合当前条件的全部工单</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">在流转</p>
        <p class="kpi-value"><?= $openCount ?><span>张</span></p>
        <p class="kpi-foot">待受理 / 处理中 / 待验证</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">紧急工单</p>
        <p class="kpi-value <?= $urgentCount > 0 ? 'is-alert' : '' ?>"><?= $urgentCount ?><span>张</span></p>
        <p class="kpi-foot">SLA 响应时限 15 分钟</p>
    </div>
</div>

<div class="card" style="margin-bottom:20px;">
    <div class="card-head">
        <h2>新建工单</h2>
        <span class="muted">提交后进入待派单队列</span>
    </div>
    <div class="card-body">
        <?php if ($notice !== ''): ?>
        <div class="alert alert-ok"><?= e($notice) ?></div>
        <?php endif; ?>

        <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $item): ?>
            <div><?= e($item) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="post" action="/tickets.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-grid">
                <div class="field full">
                    <label for="new_title">工单标题</label>
                    <input type="text" id="new_title" name="title" value="<?= e(post_param('title')) ?>" placeholder="如 光谷 A 区接入交换机端口中断" required>
                </div>
                <div class="field">
                    <label for="new_category">分类</label>
                    <select id="new_category" name="category">
                        <?php foreach ($categories as $item): ?>
                        <option value="<?= e($item) ?>"<?= post_param('category') === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_priority">优先级</label>
                    <select id="new_priority" name="priority">
                        <?php foreach ($priorityOptions as $item): ?>
                        <option value="<?= e($item) ?>"<?= post_param('priority', '中') === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="requester">报障人</label>
                    <input type="text" id="requester" name="requester" value="<?= e(post_param('requester')) ?>" placeholder="如 周雅琴" required>
                </div>
                <div class="field">
                    <label for="new_source">来源</label>
                    <select id="new_source" name="source">
                        <?php foreach ($sourceOptions as $item): ?>
                        <option value="<?= e($item) ?>"<?= post_param('source', '服务台') === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field full">
                    <label for="description">故障描述</label>
                    <textarea id="description" name="description" rows="3" placeholder="描述现象、影响范围与已做的初步排查" required><?= e(post_param('description')) ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">提交工单</button>
                <span class="form-hint">受理人由值班调度在详情页指派</span>
            </div>
        </form>
    </div>
</div>

<form class="toolbar" method="get" action="/tickets.php">
    <div class="field">
        <label for="keyword">工单号 / 标题 / 报障人</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 XH-TK-2026 或 交换机">
    </div>
    <div class="field">
        <label for="category">分类</label>
        <select id="category" name="category">
            <option value="">全部分类</option>
            <?php foreach ($categories as $item): ?>
            <option value="<?= e($item) ?>"<?= $category === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="priority">优先级</label>
        <select id="priority" name="priority">
            <option value="">全部优先级</option>
            <?php foreach ($priorityOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $priority === $item ? ' selected' : '' ?>><?= e($item) ?></option>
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
        <label for="assignee">受理人</label>
        <select id="assignee" name="assignee">
            <option value="">全部受理人</option>
            <?php foreach ($assignees as $item): ?>
            <option value="<?= e($item) ?>"<?= $assignee === $item ? ' selected' : '' ?>><?= e($item) ?></option>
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
    <a class="btn btn-ghost" href="/tickets.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>工单号</th>
                <th>标题</th>
                <th>分类</th>
                <th>优先级</th>
                <th>受理人</th>
                <th>报障人</th>
                <th>来源</th>
                <th>状态</th>
                <th>创建时间</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="10">
                    <div class="empty"><strong>没有符合条件的工单</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/ticket_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['ticket_no']) ?></a></td>
                <td><?= e($row['title']) ?></td>
                <td class="sub"><?= e($row['category']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['priority'])) ?>"><?= e($row['priority']) ?></span></td>
                <td><?= e($row['assignee']) ?></td>
                <td><?= e($row['requester']) ?></td>
                <td class="sub"><?= e($row['source']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td class="muted"><?= e(cn_datetime($row['created_at'])) ?></td>
                <td><a href="/ticket_detail.php?id=<?= (int)$row['id'] ?>"><?= $row['status'] === '已关闭' ? '查看' : '处置' ?></a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '条工单', '数据截至 ' . date('Y-m-d')); ?>
<?php
render_footer();
