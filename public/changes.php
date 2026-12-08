<?php
/**
 * 星海运维服务平台 - 变更管理（列表 + 新建 + 审批）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$errors = [];
$notice = '';
$content = '';
$riskLevel = '中';
$window = '';
$applicant = current_user()['display_name'] ?? '';
$canApprove = (current_user()['role'] ?? '') === '系统管理员';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    $action = post_param('action');

    // ---------- 新建 / 审批 ----------
    if ($action === 'create') {
        $content = post_param('content');
        $riskLevel = post_param('risk_level');
        $window = post_param('window');

        if ($content === '') {
            $errors[] = '请填写变更内容。';
        }
        if (mb_strlen($content) > 200) {
            $errors[] = '变更内容不超过 200 个字符。';
        }
        if (!in_array($riskLevel, ['低', '中', '高'], true)) {
            $errors[] = '请选择风险等级。';
        }
        if ($window === '') {
            $errors[] = '请填写实施窗口。';
        }

        if (!$errors) {
            // 生成变更号：CHG-年份-四位流水
            $prefix = 'CHG-' . date('Y') . '-';
            $lastNo = (string)db_scalar(
                $pdo,
                'SELECT change_no FROM changes WHERE change_no LIKE :prefix ORDER BY change_no DESC LIMIT 1',
                [':prefix' => $prefix . '%']
            );
            $nextSeq = $lastNo !== '' ? (int)substr($lastNo, -4) + 1 : 1;
            $changeNo = $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);

            $stmt = $pdo->prepare(
                'INSERT INTO changes (change_no, content, apply_time, approval_status, implement_result, applicant, risk_level, window)
                 VALUES (:no, :content, :apply, :status, :result, :applicant, :risk, :window)'
            );
            $stmt->execute([
                ':no' => $changeNo,
                ':content' => $content,
                ':apply' => date('Y-m-d H:i:s'),
                ':status' => '待审批',
                ':result' => '未开始',
                ':applicant' => $applicant,
                ':risk' => $riskLevel,
                ':window' => $window,
            ]);

            $notice = '变更单 ' . $changeNo . ' 已提交，等待审批。';
            $content = '';
            $window = '';
            $riskLevel = '中';
        }
    }

    if ($action === 'approve' || $action === 'reject') {
        $changeNo = post_param('change_no');
        $reason = post_param('reject_reason');

        $stmt = $pdo->prepare('SELECT * FROM changes WHERE change_no = :no LIMIT 1');
        $stmt->execute([':no' => $changeNo]);
        $change = $stmt->fetch();

        if (!$canApprove) {
            $errors[] = '只有系统管理员可以审批变更。';
        } elseif (!$change) {
            $errors[] = '变更单不存在。';
        } elseif ($change['approval_status'] !== '待审批') {
            $errors[] = '该变更单已处理，请勿重复审批。';
        } elseif ($action === 'reject' && $reason === '') {
            $errors[] = '驳回时必须填写原因。';
        } elseif ($action === 'approve') {
            $stmt = $pdo->prepare(
                'UPDATE changes SET approval_status = :status, approver = :approver, approved_at = :approved_at
                 WHERE change_no = :no'
            );
            $stmt->execute([
                ':status' => '已批准',
                ':approver' => (string)current_user()['display_name'],
                ':approved_at' => date('Y-m-d H:i:s'),
                ':no' => $changeNo,
            ]);
            $notice = '变更单 ' . $changeNo . ' 已批准。';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE changes SET approval_status = :status, approver = :approver, approved_at = :approved_at, reject_reason = :reason
                 WHERE change_no = :no'
            );
            $stmt->execute([
                ':status' => '已驳回',
                ':approver' => (string)current_user()['display_name'],
                ':approved_at' => date('Y-m-d H:i:s'),
                ':reason' => $reason,
                ':no' => $changeNo,
            ]);
            $notice = '变更单 ' . $changeNo . ' 已驳回。';
        }
    }

    if ($action === 'implement') {
        $changeNo = post_param('change_no');

        $stmt = $pdo->prepare('SELECT * FROM changes WHERE change_no = :no LIMIT 1');
        $stmt->execute([':no' => $changeNo]);
        $change = $stmt->fetch();

        if (!$change) {
            $errors[] = '变更单不存在。';
        } elseif ($change['approval_status'] !== '已批准') {
            $errors[] = '只有已批准的变更可以开始实施。';
        } else {
            $stmt = $pdo->prepare("UPDATE changes SET approval_status = '实施中' WHERE change_no = :no");
            $stmt->execute([':no' => $changeNo]);
            $notice = '变更单 ' . $changeNo . ' 已进入实施。';
        }
    }

    if ($action === 'complete') {
        $changeNo = post_param('change_no');
        $result = post_param('implement_result');

        $stmt = $pdo->prepare('SELECT * FROM changes WHERE change_no = :no LIMIT 1');
        $stmt->execute([':no' => $changeNo]);
        $change = $stmt->fetch();

        if (!$change) {
            $errors[] = '变更单不存在。';
        } elseif ($change['approval_status'] !== '实施中') {
            $errors[] = '只有实施中的变更可以回填结果。';
        } elseif (!in_array($result, ['成功', '部分成功', '失败'], true)) {
            $errors[] = '请选择实施结果。';
        } else {
            $stmt = $pdo->prepare(
                'UPDATE changes SET approval_status = :status, implement_result = :result WHERE change_no = :no'
            );
            $stmt->execute([':status' => '已完成', ':result' => $result, ':no' => $changeNo]);
            $notice = '变更单 ' . $changeNo . ' 已完成，实施结果：' . $result . '。';
        }
    }
}

$keyword = query_param('keyword');
$status = query_param('approval_status');
$risk = query_param('risk_level');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(change_no LIKE :kw OR content LIKE :kw OR applicant LIKE :kw OR approver LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($status !== '') {
    $where[] = 'approval_status = :status';
    $params[':status'] = $status;
}
if ($risk !== '') {
    $where[] = 'risk_level = :risk';
    $params[':risk'] = $risk;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM changes' . $filterSql, $params);
$pendingCount = (int)db_scalar(
    $pdo,
    "SELECT COUNT(*) FROM changes" . ($where ? $filterSql . ' AND' : ' WHERE') . " approval_status = '待审批'",
    $params
);

$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT * FROM changes' . $filterSql . ' ORDER BY apply_time DESC, id DESC LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$statusOptions = ['待审批', '已批准', '已驳回', '实施中', '已完成'];
$riskOptions = ['低', '中', '高'];

$token = csrf_token();

render_header('变更管理', 'changes');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">筛选结果</p>
        <p class="kpi-value"><?= $total ?><span>项</span></p>
        <p class="kpi-foot">含历史归档变更</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">待审批</p>
        <p class="kpi-value <?= $pendingCount > 0 ? 'is-warn' : '' ?>"><?= $pendingCount ?><span>项</span></p>
        <p class="kpi-foot">需在两个工作日内完成审批</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">实施窗口</p>
        <p class="kpi-value">22:00<span>起</span></p>
        <p class="kpi-foot">生产变更默认夜间窗口</p>
    </div>
</div>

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

<div class="card" style="margin-bottom:20px;">
    <div class="card-head">
        <h2>新建变更单</h2>
        <span class="muted">提交后进入审批流程，由系统管理员审批</span>
    </div>
    <div class="card-body">
        <form method="post" action="/changes.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="create">

            <div class="form-grid">
                <div class="field full">
                    <label for="content">变更内容</label>
                    <input type="text" id="content" name="content" value="<?= e($content) ?>" placeholder="如 光谷 A 区核心交换机固件升级至 V200R021C10" required>
                </div>
                <div class="field">
                    <label for="risk_level">风险等级</label>
                    <select id="risk_level" name="risk_level">
                        <?php foreach ($riskOptions as $item): ?>
                        <option value="<?= e($item) ?>"<?= $riskLevel === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="window">实施窗口</label>
                    <input type="text" id="window" name="window" value="<?= e($window) ?>" placeholder="如 2026-12-20 22:00-次日 02:00" required>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">提交变更申请</button>
                <span class="form-hint">申请人：<?= e($applicant) ?>，提交时间由系统记录</span>
            </div>
        </form>
    </div>
</div>

<form class="toolbar" method="get" action="/changes.php">
    <div class="field">
        <label for="keyword">变更号 / 内容 / 申请人 / 审批人</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 CHG-2026 或 固件">
    </div>
    <div class="field">
        <label for="approval_status">审批状态</label>
        <select id="approval_status" name="approval_status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="filter_risk_level">风险等级</label>
        <select id="filter_risk_level" name="risk_level">
            <option value="">全部等级</option>
            <?php foreach ($riskOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $risk === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">筛选</button>
    <a class="btn btn-ghost" href="/changes.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>变更号</th>
                <th>变更内容</th>
                <th>申请人</th>
                <th>风险</th>
                <th>申请时间</th>
                <th>审批状态</th>
                <th>审批人 / 时间</th>
                <th>实施结果</th>
                <th>实施窗口</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="10">
                    <div class="empty"><strong>没有符合条件的变更</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['change_no']) ?></td>
                <td>
                    <?= e($row['content']) ?>
                    <?php if ($row['reject_reason'] !== ''): ?>
                    <span class="sub">驳回原因：<?= e($row['reject_reason']) ?></span>
                    <?php endif; ?>
                </td>
                <td><?= e($row['applicant']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['risk_level'])) ?>"><?= e($row['risk_level']) ?></span></td>
                <td class="muted"><?= e(cn_datetime($row['apply_time'])) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['approval_status'])) ?>"><?= e($row['approval_status']) ?></span></td>
                <td class="muted">
                    <?php if ($row['approver'] !== ''): ?>
                    <?= e($row['approver']) ?><span class="sub"><?= e(cn_datetime($row['approved_at'])) ?></span>
                    <?php else: ?>
                    —
                    <?php endif; ?>
                </td>
                <td class="sub"><?= e($row['implement_result']) ?></td>
                <td class="muted"><?= e($row['window']) ?></td>
                <td>
                    <?php if ($canApprove && $row['approval_status'] === '待审批'): ?>
                    <form method="post" action="/changes.php" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                        <input type="hidden" name="change_no" value="<?= e($row['change_no']) ?>">
                        <input type="hidden" name="action" value="approve">
                        <button type="submit" class="btn-link">同意</button>
                    </form>
                    <form method="post" action="/changes.php" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                        <input type="hidden" name="change_no" value="<?= e($row['change_no']) ?>">
                        <input type="hidden" name="action" value="reject">
                        <input type="text" name="reject_reason" placeholder="驳回原因" style="width:110px;padding:3px 5px;font-size:11.5px;border:1px solid var(--line-strong);border-radius:var(--radius);">
                        <button type="submit" class="btn-link">驳回</button>
                    </form>
                    <?php elseif ($row['approval_status'] === '已批准'): ?>
                    <form method="post" action="/changes.php" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                        <input type="hidden" name="change_no" value="<?= e($row['change_no']) ?>">
                        <input type="hidden" name="action" value="implement">
                        <button type="submit" class="btn-link">开始实施</button>
                    </form>
                    <?php elseif ($row['approval_status'] === '实施中'): ?>
                    <form method="post" action="/changes.php" style="display:inline;">
                        <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                        <input type="hidden" name="change_no" value="<?= e($row['change_no']) ?>">
                        <input type="hidden" name="action" value="complete">
                        <select name="implement_result" style="padding:3px 4px;font-size:11.5px;border:1px solid var(--line-strong);border-radius:var(--radius);">
                            <option value="成功">成功</option>
                            <option value="部分成功">部分成功</option>
                            <option value="失败">失败</option>
                        </select>
                        <button type="submit" class="btn-link">回填结果</button>
                    </form>
                    <?php else: ?>
                    <span class="muted">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '条变更记录', '高风险管理变更需双人复核'); ?>
<?php
render_footer();
