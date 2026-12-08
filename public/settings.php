<?php
/**
 * 星海运维服务平台 - 系统设置 / 运维账号
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();
$errors = [];
$notice = '';
$newName = $user['display_name'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'profile') {
        $newName = post_param('display_name');

        if ($newName === '') {
            $errors[] = '请填写姓名。';
        }
        if (mb_strlen($newName) > 20) {
            $errors[] = '姓名不超过 20 个字符。';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE users SET display_name = :name WHERE id = :id');
            $stmt->execute([':name' => $newName, ':id' => $user['id']]);
            $_SESSION['display_name'] = $newName;
            $notice = '个人信息已更新。';
            $user = current_user();
        }
    }

    if ($action === 'password') {
        $oldPassword = (string)($_POST['old_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = '请完整填写口令字段。';
        } elseif (mb_strlen($newPassword) < 8) {
            $errors[] = '新口令长度不少于 8 位。';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = '两次输入的新口令不一致。';
        } else {
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $user['id']]);
            $hash = (string)$stmt->fetchColumn();

            if (!password_verify($oldPassword, $hash)) {
                $errors[] = '当前口令不正确。';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET password = :pwd, pwd_changed_at = :at WHERE id = :id');
                $stmt->execute([
                    ':pwd' => password_hash($newPassword, PASSWORD_DEFAULT),
                    ':at' => date('Y-m-d H:i:s'),
                    ':id' => $user['id'],
                ]);
                $notice = '登录口令已更新，下次登录请使用新口令。';
            }
        }
    }
}

$accounts = db_rows($pdo, 'SELECT * FROM ops_accounts ORDER BY account_no');
$users = db_rows($pdo, 'SELECT username, display_name, role, created_at FROM users ORDER BY id');

$enabledCount = 0;
foreach ($accounts as $row) {
    if ($row['status'] === '启用') {
        $enabledCount++;
    }
}

$token = csrf_token();

render_header('系统设置', 'settings');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">运维账号</p>
        <p class="kpi-value"><?= count($accounts) ?><span>个</span></p>
        <p class="kpi-foot">覆盖 <?= count(array_unique(array_column($accounts, 'system_name'))) ?> 套系统</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">启用中</p>
        <p class="kpi-value"><?= $enabledCount ?><span>个</span></p>
        <p class="kpi-foot">停用账号保留审计记录</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">平台账号</p>
        <p class="kpi-value"><?= count($users) ?><span>个</span></p>
        <p class="kpi-foot">含管理员与值班工程师</p>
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

<div class="split-even">
    <div class="card">
        <div class="card-head">
            <h2>个人信息</h2>
            <span class="muted"><?= e($user['role']) ?></span>
        </div>
        <div class="card-body">
            <form method="post" action="/settings.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="profile">

                <div class="field">
                    <label for="username">登录账号</label>
                    <input type="text" id="username" value="<?= e($user['username']) ?>" disabled>
                </div>
                <div class="field">
                    <label for="display_name">姓名</label>
                    <input type="text" id="display_name" name="display_name" value="<?= e($newName) ?>" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存资料</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>修改登录口令</h2>
            <span class="muted">不少于 8 位</span>
        </div>
        <div class="card-body">
            <form method="post" action="/settings.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="password">

                <div class="field">
                    <label for="old_password">当前口令</label>
                    <input type="password" id="old_password" name="old_password" required>
                </div>
                <div class="field">
                    <label for="new_password">新口令</label>
                    <input type="password" id="new_password" name="new_password" required>
                </div>
                <div class="field">
                    <label for="confirm_password">确认新口令</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">更新口令</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card" style="margin-top:20px;">
    <div class="card-head">
        <h2>运维账号清单</h2>
        <span class="muted">按账号编号排序</span>
    </div>
    <div class="table-wrap" style="border:0;box-shadow:none;">
        <table class="data">
            <thead>
                <tr>
                    <th>账号编号</th>
                    <th>所属系统</th>
                    <th>账号名</th>
                    <th>使用人</th>
                    <th>权限级别</th>
                    <th>状态</th>
                    <th>最近登录</th>
                    <th>有效期至</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$accounts): ?>
                <tr>
                    <td colspan="8"><div class="empty"><strong>暂无运维账号</strong>账号开通后在此按编号排列</div></td>
                </tr>
                <?php endif; ?>
                <?php foreach ($accounts as $row): ?>
                <tr>
                    <td class="mono"><?= e($row['account_no']) ?></td>
                    <td><?= e($row['system_name']) ?></td>
                    <td class="mono"><?= e($row['account_name']) ?></td>
                    <td><?= e($row['owner']) ?></td>
                    <td class="sub"><?= e($row['permission_level']) ?></td>
                    <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    <td class="muted"><?= e(cn_datetime($row['last_login'])) ?></td>
                    <td class="muted"><?= e($row['expire_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="split-even" style="margin-top:20px;">
    <div class="card">
        <div class="card-head">
            <h2>平台账号</h2>
        </div>
        <div class="table-wrap" style="border:0;box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>登录账号</th><th>姓名</th><th>角色</th><th>创建时间</th></tr>
                </thead>
                <tbody>
                    <?php if (!$users): ?>
                    <tr><td colspan="4"><div class="empty"><strong>暂无平台账号</strong>账号由系统管理员开通</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($users as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['username']) ?></td>
                        <td><?= e($row['display_name']) ?></td>
                        <td class="sub"><?= e($row['role']) ?></td>
                        <td class="muted"><?= e(substr((string)$row['created_at'], 0, 10)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>角色说明</h2>
        </div>
        <div class="card-body">
            <div class="role-list">
                <div class="role-item">
                    <h3>系统管理员</h3>
                    <p>维护平台账号、运维账号与基础参数，可查看全部工单与变更记录。</p>
                    <span class="perm">账号管理</span><span class="perm">变更审批</span><span class="perm">数据导出</span>
                </div>
                <div class="role-item">
                    <h3>运维工程师</h3>
                    <p>承接工单、执行变更、维护资产台账与知识文档。</p>
                    <span class="perm">工单处置</span><span class="perm">资产维护</span><span class="perm">知识编辑</span>
                </div>
                <div class="role-item">
                    <h3>值班工程师</h3>
                    <p>负责班次内的告警响应与现场值守，可提交变更申请。</p>
                    <span class="perm">告警响应</span><span class="perm">变更申请</span>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
