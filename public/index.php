<?php
/**
 * 星海运维服务平台 - 登录页
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$notice = query_param('notice');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf();

    $username = post_param('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = '请输入账号与口令。';
    } else {
        $user = attempt_login($pdo, $username, $password);

        if ($user === null) {
            $error = '账号或口令不正确，请重新输入。';
        } else {
            login_session($user);
            header('Location: /dashboard.php');
            exit;
        }
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="login-shell">
    <section class="login-brand">
        <div class="lb-top">
            <div class="lb-mark">XH</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>

        <div class="lb-main">
            <h1>把每一次告警<br>落到<em>确定的处置</em>上</h1>
            <p>
                面向数据中心与办公网络的运维服务平台，统一承载工单受理、资产台账、SLA 监控、
                知识沉淀、值班排班与变更审批，让运维团队在一条主线上完成从发现到闭环的全部动作。
            </p>
        </div>

        <div class="lb-foot">
            <div><span>服务对象</span><strong>数据中心</strong></div>
            <div><span>覆盖区域</span><strong>武汉三地机房</strong></div>
            <div><span>接入方式</span><strong>内部授权</strong></div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <p class="login-eyebrow">OPS CONSOLE</p>
            <h2>账号登录</h2>
            <p class="login-sub">请使用运维服务平台分配的账号进入控制台</p>

            <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($notice === 'logout'): ?>
            <div class="alert alert-ok">您已安全退出登录。</div>
            <?php endif; ?>

            <form method="post" action="/index.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">

                <div class="field">
                    <label for="username">登录账号</label>
                    <input type="text" id="username" name="username" placeholder="name@xinghai-it.cn" required>
                </div>

                <div class="field">
                    <label for="password">登录口令</label>
                    <input type="password" id="password" name="password" placeholder="请输入登录口令" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">进入运维服务平台</button>
            </form>

            <div class="login-note">
                <strong>账号申请</strong>
                <span>运维服务平台账号由系统管理员统一开通</span>
                <em>首次登录后请立即在「系统设置」中修改初始口令，并按规定周期轮换。</em>
            </div>
        </div>
    </section>
</div>
</body>
</html>
