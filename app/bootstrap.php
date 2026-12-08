<?php
/**
 * 星海运维服务平台 - 应用引导
 *
 * 负责会话初始化、路径常量、数据库与鉴权模块加载，以及通用辅助函数。
 */

declare(strict_types=1);

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('DOC_ROOT', APP_ROOT . '/public');
define('DB_PATH', APP_ROOT . '/data/xhitsm.db');
define('APP_NAME', '星海运维服务平台');
define('APP_COMPANY', '湖北星海信息技术服务有限公司');
define('APP_BRAND', 'xhitsm');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';

// 全局数据库连接
$pdo = db();

/**
 * 输出 JSON 响应并结束请求。
 */
function json_out(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    echo $json;
    exit;
}

/**
 * HTML 输出转义。
 *
 * @param mixed $value
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 读取 GET 参数（数组参数按空串处理）。
 */
function query_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }

    return trim((string)$value);
}

/**
 * 读取 POST 参数（数组参数按空串处理）。
 */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }

    return trim((string)$value);
}

/**
 * 日期显示：2026-09-18 => 2026年09月18日。
 */
function cn_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    $ts = strtotime($date);
    if ($ts === false) {
        return (string)$date;
    }

    return date('Y年m月d日', $ts);
}

/**
 * 日期时间显示：保留到分钟。
 */
function cn_datetime(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $ts = strtotime($datetime);
    if ($ts === false) {
        return (string)$datetime;
    }

    return date('Y-m-d H:i', $ts);
}

/**
 * 预处理查询并返回全部行。
 */
function db_rows(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * 预处理查询并返回首列标量。
 *
 * @return mixed
 */
function db_scalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchColumn();
}

/**
 * 预处理查询并返回首列数组。
 */
function db_column(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * 解析分页参数并返回分页信息。
 *
 * @return array{page: int, pages: int, per: int, offset: int, total: int}
 */
function pagination(int $total, int $perPage = 15): array
{
    $pages = max(1, (int)ceil($total / max(1, $perPage)));
    $page = (int)query_param('page', '1');
    if ($page < 1) {
        $page = 1;
    }
    if ($page > $pages) {
        $page = $pages;
    }

    return [
        'page' => $page,
        'pages' => $pages,
        'per' => $perPage,
        'offset' => ($page - 1) * $perPage,
        'total' => $total,
    ];
}

/**
 * 输出分页条：总数 + 页码链接，链接保留当前筛选条件。
 *
 * @param array{page: int, pages: int, per: int, offset: int, total: int} $info
 */
function render_pager(array $info, string $unit = '条记录', string $note = ''): void
{
    $params = [];
    foreach ($_GET as $key => $value) {
        if ($key === 'page' || is_array($value)) {
            continue;
        }
        $params[(string)$key] = (string)$value;
    }

    $link = static function (int $page) use ($params): string {
        $query = $params;
        if ($page > 1) {
            $query['page'] = (string)$page;
        } else {
            unset($query['page']);
        }

        return '?' . http_build_query($query);
    };

    echo '<div class="pager">';
    echo '<span>共 ' . (int)$info['total'] . ' ' . e($unit) . '，第 ' . (int)$info['page'] . ' / ' . (int)$info['pages'] . ' 页</span>';

    if ((int)$info['pages'] > 1) {
        echo '<span class="pager-nav">';
        if ((int)$info['page'] > 1) {
            echo '<a href="' . e($link((int)$info['page'] - 1)) . '">上一页</a>';
        }
        $start = max(1, (int)$info['page'] - 2);
        $end = min((int)$info['pages'], $start + 4);
        $start = max(1, $end - 4);
        for ($page = $start; $page <= $end; $page++) {
            if ($page === (int)$info['page']) {
                echo '<span class="is-current">' . $page . '</span>';
            } else {
                echo '<a href="' . e($link($page)) . '">' . $page . '</a>';
            }
        }
        if ((int)$info['page'] < (int)$info['pages']) {
            echo '<a href="' . e($link((int)$info['page'] + 1)) . '">下一页</a>';
        }
        echo '</span>';
    } else {
        echo '<span>' . e($note) . '</span>';
    }

    echo '</div>';
}

/**
 * 将命令输出统一转换为 UTF-8。
 *
 * Windows 控制台代码页为 GBK，直接 json_encode 会因非法字节返回 false。
 *
 * @param array<int, string> $lines
 */
function cmd_output(array $lines): string
{
    $clean = [];
    foreach ($lines as $line) {
        $line = (string)$line;
        if ($line !== '' && !mb_check_encoding($line, 'UTF-8') && DIRECTORY_SEPARATOR === '\\') {
            $line = mb_convert_encoding($line, 'UTF-8', 'GBK');
        }
        $clean[] = $line;
    }

    return implode("\n", $clean);
}
