<?php
/**
 * 星海运维服务平台 - 工作台
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

// 概览指标
$ticketTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM tickets');
$ticketOpen = (int)db_scalar($pdo, "SELECT COUNT(*) FROM tickets WHERE status IN ('待受理','处理中','待验证')");
$ticketUrgent = (int)db_scalar($pdo, "SELECT COUNT(*) FROM tickets WHERE priority = '紧急' AND status <> '已关闭'");

$assetTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM assets');
$assetRepair = (int)db_scalar($pdo, "SELECT COUNT(*) FROM assets WHERE status <> '在用'");

$slaTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM sla_monitors');
$slaMet = (int)db_scalar($pdo, "SELECT COUNT(*) FROM sla_monitors WHERE is_met = '达标'");
$slaRate = $slaTotal > 0 ? round($slaMet / $slaTotal * 100, 1) : 0.0;

$changePending = (int)db_scalar($pdo, "SELECT COUNT(*) FROM changes WHERE approval_status IN ('待审批','已批准','实施中')");

// 数据时效：最新工单时间与距今天数
$latestTicketAt = (string)db_scalar($pdo, 'SELECT MAX(created_at) FROM tickets');
$latestTs = strtotime($latestTicketAt);
$staleDays = $latestTs !== false ? (int)floor((time() - $latestTs) / 86400) : 0;
$isStale = $staleDays > 30;

// 按分类统计工单
$categoryStats = db_rows($pdo, 'SELECT category, COUNT(*) AS total FROM tickets GROUP BY category ORDER BY total DESC');

$maxCategory = 0;
foreach ($categoryStats as $row) {
    $maxCategory = max($maxCategory, (int)$row['total']);
}

// 最近工单
$recentTickets = db_rows($pdo, 'SELECT * FROM tickets ORDER BY created_at DESC LIMIT 6');

// 待办变更
$pendingChanges = db_rows($pdo, "SELECT * FROM changes WHERE approval_status <> '已完成' ORDER BY apply_time DESC LIMIT 5");

// 值班（按今天之后的最近班次取，否则取最后排班）
$todayShift = db_rows(
    $pdo,
    'SELECT * FROM shifts WHERE shift_date >= :today ORDER BY shift_date ASC, shift_type ASC LIMIT 4',
    [':today' => date('Y-m-d')]
);
$recentShifts = $todayShift ?: db_rows($pdo, 'SELECT * FROM shifts ORDER BY shift_date DESC LIMIT 4');
$shiftLastDate = (string)db_scalar($pdo, 'SELECT MAX(shift_date) FROM shifts');

// 近 90 天内到期的维保（按今天动态计算）
$stmt = $pdo->prepare(
    "SELECT * FROM assets WHERE warranty_end <= :deadline ORDER BY warranty_end ASC LIMIT 5"
);
$stmt->execute([':deadline' => date('Y-m-d', strtotime('+90 days'))]);
$expiringAssets = $stmt->fetchAll();

$user = current_user();

render_header('工作台', 'dashboard');
?>
<section class="hero-strip">
    <div>
        <p class="hero-eyebrow"><?= $isStale ? '运维态势（数据截至 ' . e(substr($latestTicketAt, 0, 10)) . '）' : '今日运维态势' ?></p>
        <h2><?= e($user['display_name']) ?>，当前共有 <em><?= $ticketOpen ?></em> 张工单在流转</h2>
        <p class="hero-desc">
            紧急工单 <?= $ticketUrgent ?> 张，待审批与实施中的变更 <?= $changePending ?> 项，请优先处理跨机房影响面较大的事项。
            <?php if ($isStale): ?>
            最新工单距今已 <?= $staleDays ?> 天，请确认监控采集与工单接入是否正常。
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-side">
        <div class="hero-metric">
            <span>SLA 达标率</span>
            <strong><?= e((string)$slaRate) ?><i>%</i></strong>
        </div>
        <div class="hero-metric">
            <span>在管资产</span>
            <strong><?= $assetTotal ?><i>台</i></strong>
        </div>
    </div>
</section>

<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">工单总量</p>
        <p class="kpi-value"><?= $ticketTotal ?><span>张</span></p>
        <p class="kpi-foot">其中在流转 <?= $ticketOpen ?> 张</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">紧急工单</p>
        <p class="kpi-value <?= $ticketUrgent > 0 ? 'is-alert' : '' ?>"><?= $ticketUrgent ?><span>张</span></p>
        <p class="kpi-foot">需在 15 分钟内完成响应</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">资产异常</p>
        <p class="kpi-value"><?= $assetRepair ?><span>台</span></p>
        <p class="kpi-foot">待检修或处于备件状态</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">SLA 监控项</p>
        <p class="kpi-value"><?= $slaTotal ?><span>项</span></p>
        <p class="kpi-foot">达标 <?= $slaMet ?> 项</p>
    </div>
</div>

<div class="split-main">
    <div class="card">
        <div class="card-head">
            <h2>工单分类分布</h2>
            <a class="link" href="/tickets.php">查看全部工单</a>
        </div>
        <div class="card-body">
            <?php if (!$categoryStats): ?>
            <div class="empty"><strong>暂无工单数据</strong>新工单提交后在此按分类汇总</div>
            <?php endif; ?>
            <?php foreach ($categoryStats as $row): ?>
            <div class="bar-row">
                <span class="bar-label"><?= e($row['category']) ?></span>
                <span class="bar-track"><i style="width:<?= $maxCategory > 0 ? (int)round((int)$row['total'] / $maxCategory * 100) : 0 ?>%"></i></span>
                <span class="bar-value"><?= (int)$row['total'] ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= $todayShift ? '近期值班安排' : '排班表（最近记录）' ?></h2>
            <a class="link" href="/shifts.php">排班表</a>
        </div>
        <ul class="feed">
            <?php if (!$recentShifts): ?>
            <li><span class="feed-main"><em>暂无排班记录</em></span></li>
            <?php endif; ?>
            <?php foreach ($recentShifts as $row): ?>
            <li>
                <span class="feed-date"><?= e(substr((string)$row['shift_date'], 5)) ?></span>
                <span class="feed-main">
                    <strong><?= e($row['person']) ?> · <?= e($row['shift_type']) ?></strong>
                    <em><?= e($row['remark']) ?></em>
                </span>
                <span class="feed-side"><?= e($row['phone']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$todayShift && $shiftLastDate !== ''): ?>
        <div class="card-body" style="padding-top:0;">
            <p class="muted" style="font-size:11.5px;">排班表截至 <?= e($shiftLastDate) ?>，请在值班排班页补充后续班次。</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card" style="margin-top:20px;">
    <div class="card-head">
        <h2>最近工单</h2>
        <span class="muted">按创建时间倒序</span>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>工单号</th>
                    <th>标题</th>
                    <th>分类</th>
                    <th>优先级</th>
                    <th>受理人</th>
                    <th>状态</th>
                    <th>创建时间</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$recentTickets): ?>
                <tr>
                    <td colspan="7"><div class="empty"><strong>暂无工单</strong>请在工单管理页提交第一张工单</div></td>
                </tr>
                <?php endif; ?>
                <?php foreach ($recentTickets as $row): ?>
                <tr>
                    <td class="mono"><a href="/ticket_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['ticket_no']) ?></a></td>
                    <td><?= e($row['title']) ?></td>
                    <td class="sub"><?= e($row['category']) ?></td>
                    <td><span class="badge <?= e(status_class((string)$row['priority'])) ?>"><?= e($row['priority']) ?></span></td>
                    <td><?= e($row['assignee']) ?></td>
                    <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    <td class="muted"><?= e(cn_datetime($row['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="split-even" style="margin-top:20px;">
    <div class="card">
        <div class="card-head">
            <h2>待推进变更</h2>
            <a class="link" href="/changes.php">变更列表</a>
        </div>
        <ul class="feed">
            <?php if (!$pendingChanges): ?>
            <li><span class="feed-main"><em>暂无待推进变更</em></span></li>
            <?php endif; ?>
            <?php foreach ($pendingChanges as $row): ?>
            <li>
                <span class="feed-tag <?= e(status_class((string)$row['approval_status'])) ?>"><?= e($row['approval_status']) ?></span>
                <span class="feed-main">
                    <strong><?= e($row['change_no']) ?></strong>
                    <em><?= e($row['content']) ?></em>
                </span>
                <span class="feed-side"><?= e($row['risk_level']) ?>风险</span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>维保到期关注</h2>
            <a class="link" href="/assets.php">资产台账</a>
        </div>
        <ul class="feed">
            <?php if (!$expiringAssets): ?>
            <li><span class="feed-main"><em>90 天内无维保到期设备</em></span></li>
            <?php endif; ?>
            <?php foreach ($expiringAssets as $row): ?>
            <li>
                <span class="feed-date"><?= e(substr((string)$row['warranty_end'], 0, 7)) ?></span>
                <span class="feed-main">
                    <strong><?= e($row['asset_name']) ?></strong>
                    <em><?= e($row['asset_no']) ?> · <?= e($row['room']) ?></em>
                </span>
                <span class="feed-side"><?= e($row['owner']) ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php
render_footer();
