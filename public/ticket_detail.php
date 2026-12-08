<?php
/**
 * 星海运维服务平台 - 工单详情（处置时间线 + 派单/接单/回单/关单）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$ticket = $stmt->fetch();

if (!$ticket) {
    http_response_code(404);
    render_header('工单详情', 'tickets');
    echo '<div class="empty"><strong>工单不存在</strong>该工单可能已被归档或编号有误</div>';
    render_footer();
    exit;
}

$user = current_user();
$errors = [];
$notice = '';

$engineers = db_rows($pdo, 'SELECT * FROM engineers ORDER BY eng_no');

// ---------- 处置动作 ----------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    $action = post_param('action');
    $status = (string)$ticket['status'];
    $actor = (string)$user['display_name'];

    if ($action === 'dispatch') {
        $assigneeName = post_param('assignee');
        $known = false;
        foreach ($engineers as $engineer) {
            if ($engineer['display_name'] === $assigneeName) {
                $known = true;
                break;
            }
        }

        if (!$known) {
            $errors[] = '请选择有效的受理人。';
        } elseif ($status === '已关闭') {
            $errors[] = '已关闭的工单不能重新派单。';
        } else {
            $stmt = $pdo->prepare('UPDATE tickets SET assignee = :assignee WHERE id = :id');
            $stmt->execute([':assignee' => $assigneeName, ':id' => (int)$ticket['id']]);
            ticket_event_add($pdo, (string)$ticket['ticket_no'], '派单', $actor, '派单给' . $assigneeName);
            $notice = '已派单给 ' . $assigneeName . '。';
        }
    }

    if ($action === 'accept') {
        if ($status !== '待受理') {
            $errors[] = '只有待受理的工单可以接单。';
        } elseif ($ticket['assignee'] === '待指派') {
            $errors[] = '请先派单指定受理人。';
        } else {
            $stmt = $pdo->prepare("UPDATE tickets SET status = '处理中' WHERE id = :id");
            $stmt->execute([':id' => (int)$ticket['id']]);
            ticket_event_add($pdo, (string)$ticket['ticket_no'], '接单', $actor, '受理人已接单，开始远程排查');
            db_recompute_sla($pdo, (string)$ticket['ticket_no']);
            $notice = '已接单，工单进入处理中。';
        }
    }

    if ($action === 'arrive') {
        if ($status !== '处理中') {
            $errors[] = '只有处理中的工单可以登记到场。';
        } else {
            ticket_event_add($pdo, (string)$ticket['ticket_no'], '到场', $actor, post_param('note') !== '' ? post_param('note') : '到达现场并完成环境确认');
            $notice = '已登记到场。';
        }
    }

    if ($action === 'reply') {
        $note = post_param('note');

        if ($status !== '处理中') {
            $errors[] = '只有处理中的工单可以回单。';
        } elseif ($note === '') {
            $errors[] = '请填写处置说明。';
        } else {
            $stmt = $pdo->prepare('UPDATE tickets SET status = :status, description = :description WHERE id = :id');
            $stmt->execute([
                ':status' => '待验证',
                ':description' => $note,
                ':id' => (int)$ticket['id'],
            ]);
            ticket_event_add($pdo, (string)$ticket['ticket_no'], '修复', $actor, $note);
            db_recompute_sla($pdo, (string)$ticket['ticket_no']);
            $notice = '回单已提交，等待业务方验证。';
        }
    }

    if ($action === 'close') {
        if ($status !== '待验证') {
            $errors[] = '只有待验证的工单可以关单。';
        } else {
            $stmt = $pdo->prepare("UPDATE tickets SET status = '已关闭' WHERE id = :id");
            $stmt->execute([':id' => (int)$ticket['id']]);
            ticket_event_add($pdo, (string)$ticket['ticket_no'], '关单', $actor, '验证通过，工单关闭');
            db_recompute_sla($pdo, (string)$ticket['ticket_no']);
            $notice = '工单已关闭。';
        }
    }

    // 动作完成后重新读取最新状态
    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $ticket = $stmt->fetch();
}

$stmt = $pdo->prepare('SELECT * FROM sla_monitors WHERE ticket_no = :no LIMIT 1');
$stmt->execute([':no' => $ticket['ticket_no']]);
$sla = $stmt->fetch();

$stmt = $pdo->prepare('SELECT * FROM engineers WHERE eng_no = :no LIMIT 1');
$stmt->execute([':no' => $sla['owner_id'] ?? '']);
$slaOwner = $stmt->fetch();

$stmt = $pdo->prepare('SELECT * FROM engineers WHERE display_name = :name LIMIT 1');
$stmt->execute([':name' => $ticket['assignee']]);
$assigneeEngineer = $stmt->fetch();

$events = db_rows(
    $pdo,
    'SELECT * FROM ticket_events WHERE ticket_no = :no ORDER BY occurred_at ASC, id ASC',
    [':no' => $ticket['ticket_no']]
);

$resolveActual = '未结束';
if ($sla && (int)$sla['resolve_minutes'] > 0) {
    $resolveActual = (int)$sla['resolve_minutes'] . ' 分钟';
}

// 已登记的阶段，用于控制动作按钮
$doneTypes = [];
foreach ($events as $event) {
    $doneTypes[(string)$event['event_type']] = true;
}

$status = (string)$ticket['status'];
$canDispatch = $status !== '已关闭';
$canAccept = $status === '待受理' && $ticket['assignee'] !== '待指派';
$canArrive = $status === '处理中' && !isset($doneTypes['到场']);
$canReply = $status === '处理中';
$canClose = $status === '待验证';

$token = csrf_token();

render_header('工单详情 · ' . $ticket['ticket_no'], 'tickets');
?>
<div class="crumb">
    <a href="/tickets.php">工单管理</a>
    <span>/</span>
    <span><?= e($ticket['ticket_no']) ?></span>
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

<div class="card">
    <div class="card-head">
        <div>
            <h2><?= e($ticket['title']) ?></h2>
            <p class="muted" style="margin:4px 0 0;"><?= e($ticket['ticket_no']) ?> · <?= e($ticket['category']) ?></p>
        </div>
        <span class="badge <?= e(status_class($status)) ?>"><?= e($ticket['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="row">
                <div class="k">工单号</div>
                <div class="v mono"><?= e($ticket['ticket_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">分类</div>
                <div class="v"><?= e($ticket['category']) ?></div>
            </div>
            <div class="row">
                <div class="k">优先级</div>
                <div class="v"><span class="badge <?= e(status_class((string)$ticket['priority'])) ?>"><?= e($ticket['priority']) ?></span></div>
            </div>
            <div class="row">
                <div class="k">受理人</div>
                <div class="v">
                    <?= e($ticket['assignee']) ?>
                    <?php if ($assigneeEngineer): ?>
                    <span class="hint">（<?= e($assigneeEngineer['eng_no']) ?> · <?= e($assigneeEngineer['role']) ?>）</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="k">报障人</div>
                <div class="v"><?= e($ticket['requester']) ?></div>
            </div>
            <div class="row">
                <div class="k">来源</div>
                <div class="v"><?= e($ticket['source']) ?></div>
            </div>
            <div class="row">
                <div class="k">创建时间</div>
                <div class="v"><?= e(cn_datetime($ticket['created_at'])) ?></div>
            </div>
            <div class="row">
                <div class="k">当前状态</div>
                <div class="v"><?= e($ticket['status']) ?></div>
            </div>
            <div class="row span-2">
                <div class="k">故障描述</div>
                <div class="v"><?= e($ticket['description']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card" style="margin-top:20px;">
    <div class="card-head">
        <h2>SLA 计时</h2>
        <span class="muted"><?= $sla ? '已纳入监控' : '未纳入监控' ?></span>
    </div>
    <?php if ($sla): ?>
    <div class="card-body">
        <div class="detail-grid">
            <div class="row">
                <div class="k">监控号</div>
                <div class="v mono"><?= e($sla['monitor_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">达标情况</div>
                <div class="v"><span class="badge <?= e(status_class((string)$sla['is_met'])) ?>"><?= e($sla['is_met']) ?></span></div>
            </div>
            <div class="row">
                <div class="k">响应时限</div>
                <div class="v"><?= e($sla['response_limit']) ?>（实际 <?= (int)$sla['response_minutes'] ?> 分钟）</div>
            </div>
            <div class="row">
                <div class="k">解决时限</div>
                <div class="v"><?= e($sla['resolve_limit']) ?>（实际 <?= e($resolveActual) ?>）</div>
            </div>
            <div class="row">
                <div class="k">责任工程师</div>
                <div class="v">
                    <span class="mono"><?= e($sla['owner_id']) ?></span>
                    <?php if ($slaOwner): ?>
                    · <?= e($slaOwner['display_name']) ?>（<?= e($slaOwner['role']) ?>）
                    <?php else: ?>
                    · <span class="muted">未匹配到人员</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="row">
                <div class="k">检查时间</div>
                <div class="v"><?= e(cn_datetime($sla['checked_at'])) ?></div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="card-body">
        <div class="empty">该工单未纳入 SLA 监控项。</div>
    </div>
    <?php endif; ?>
</div>

<div class="card" style="margin-top:20px;">
    <div class="card-head">
        <h2>处置时间线</h2>
        <span class="muted">按实际动作记录，共 <?= count($events) ?> 条</span>
    </div>
    <?php if (!$events): ?>
    <div class="card-body">
        <div class="empty">该工单尚未产生处置动作。</div>
    </div>
    <?php else: ?>
    <ul class="timeline">
        <?php foreach ($events as $index => $event): ?>
        <li>
            <span class="tl-dot<?= $index === count($events) - 1 ? ' is-done' : '' ?>"></span>
            <div class="tl-main">
                <strong><?= e($event['event_type']) ?></strong>
                <p><?= e($event['actor']) ?> · <?= e($event['note']) ?></p>
            </div>
            <span class="tl-time"><?= e(cn_datetime($event['occurred_at'])) ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>

<?php if ($canDispatch || $canAccept || $canArrive || $canReply || $canClose): ?>
<div class="card" style="margin-top:20px;">
    <div class="card-head">
        <h2>工单处置</h2>
        <span class="muted">当前状态：<?= e($ticket['status']) ?></span>
    </div>
    <div class="card-body">
        <div class="form-grid">
            <?php if ($canDispatch): ?>
            <form method="post" action="/ticket_detail.php?id=<?= (int)$ticket['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="dispatch">
                <div class="field">
                    <label for="assignee">派单受理人</label>
                    <select id="assignee" name="assignee">
                        <?php foreach ($engineers as $engineer): ?>
                        <option value="<?= e($engineer['display_name']) ?>"<?= $ticket['assignee'] === $engineer['display_name'] ? ' selected' : '' ?>><?= e($engineer['display_name']) ?> · <?= e($engineer['eng_no']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">确认派单</button>
                </div>
            </form>
            <?php endif; ?>

            <?php if ($canAccept): ?>
            <form method="post" action="/ticket_detail.php?id=<?= (int)$ticket['id'] ?>">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="accept">
                <div class="field">
                    <label>接单</label>
                    <p class="muted" style="font-size:12.5px;">受理人 <?= e($ticket['assignee']) ?> 确认接收工单，SLA 响应计时截止。</p>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">确认接单</button>
                </div>
            </form>
            <?php endif; ?>
        </div>

        <?php if ($canArrive): ?>
        <form method="post" action="/ticket_detail.php?id=<?= (int)$ticket['id'] ?>" style="margin-top:14px;">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="arrive">
            <div class="field">
                <label for="arrive_note">到场说明</label>
                <input type="text" id="arrive_note" name="note" placeholder="如 已到达光谷 A 区机房，开始检查端口">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-ghost">登记到场</button>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($canReply): ?>
        <form method="post" action="/ticket_detail.php?id=<?= (int)$ticket['id'] ?>" style="margin-top:14px;">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="reply">
            <div class="field">
                <label for="reply_note">回单说明</label>
                <textarea id="reply_note" name="note" rows="3" placeholder="填写处置过程与结果，提交后工单进入待验证" required></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">提交回单</button>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($canClose): ?>
        <form method="post" action="/ticket_detail.php?id=<?= (int)$ticket['id'] ?>" style="margin-top:14px;">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <input type="hidden" name="action" value="close">
            <div class="field">
                <label>关单</label>
                <p class="muted" style="font-size:12.5px;">业务方验证通过后关闭工单，SLA 解决用时在此定格。</p>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">确认关单</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="actions">
    <a class="btn btn-ghost" href="/tickets.php">返回列表</a>
    <?php if ($sla): ?>
    <a class="btn btn-ghost" href="/sla.php?keyword=<?= e($ticket['ticket_no']) ?>">查看 SLA 记录</a>
    <?php endif; ?>
</div>
<?php
render_footer();
