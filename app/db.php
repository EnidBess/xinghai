<?php
/**
 * 星海运维服务平台 - 数据库连接与初始化
 *
 * 首次访问时自动创建 SQLite 数据库、业务表并写入初始数据；
 * 已有数据库在结构升级时补齐新表、新字段并校准业务数据。
 */

declare(strict_types=1);

const DB_SCHEMA_VERSION = 3;

/**
 * 获取全局 PDO 连接（单例）。
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $needInit = !is_file(DB_PATH) || filesize(DB_PATH) === 0;

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    if (!$needInit) {
        // 数据库文件存在但可能缺少用户表（例如初始化中断），此时重建
        try {
            $probe = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
            $needInit = $probe->fetchColumn() === false;
        } catch (Throwable $ex) {
            $needInit = true;
        }
    }

    if ($needInit) {
        db_create_schema($pdo);
        db_seed_data($pdo);
        db_set_version($pdo, DB_SCHEMA_VERSION);
    } elseif (db_version($pdo) < DB_SCHEMA_VERSION) {
        db_upgrade($pdo);
        db_set_version($pdo, DB_SCHEMA_VERSION);
    }

    return $pdo;
}

/**
 * 建表。
 */
function db_create_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            created_at TEXT NOT NULL,
            pwd_changed_at TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS tickets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ticket_no TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            category TEXT NOT NULL,
            priority TEXT NOT NULL,
            assignee TEXT NOT NULL,
            status TEXT NOT NULL,
            requester TEXT NOT NULL,
            source TEXT NOT NULL,
            created_at TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ticket_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ticket_no TEXT NOT NULL,
            event_type TEXT NOT NULL,
            actor TEXT NOT NULL,
            note TEXT NOT NULL DEFAULT '',
            occurred_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS idx_ticket_events_no ON ticket_events (ticket_no, occurred_at, id)'
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS engineers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            eng_no TEXT NOT NULL UNIQUE,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            phone TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS assets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            asset_no TEXT NOT NULL UNIQUE,
            asset_name TEXT NOT NULL,
            asset_type TEXT NOT NULL,
            room TEXT NOT NULL,
            owner TEXT NOT NULL,
            warranty_end TEXT NOT NULL,
            status TEXT NOT NULL,
            vendor TEXT NOT NULL,
            model TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            purchased_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS sla_monitors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            monitor_no TEXT NOT NULL UNIQUE,
            ticket_no TEXT NOT NULL,
            owner_id TEXT NOT NULL,
            response_limit TEXT NOT NULL,
            resolve_limit TEXT NOT NULL,
            response_minutes INTEGER NOT NULL DEFAULT 0,
            resolve_minutes INTEGER NOT NULL DEFAULT 0,
            is_met TEXT NOT NULL,
            checked_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS knowledge_docs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            doc_no TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            category TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            views INTEGER NOT NULL DEFAULT 0,
            author TEXT NOT NULL,
            summary TEXT NOT NULL,
            content TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS shifts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            shift_no TEXT NOT NULL UNIQUE,
            shift_date TEXT NOT NULL,
            person TEXT NOT NULL,
            phone TEXT NOT NULL,
            shift_type TEXT NOT NULL,
            remark TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS changes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            change_no TEXT NOT NULL UNIQUE,
            content TEXT NOT NULL,
            apply_time TEXT NOT NULL,
            approval_status TEXT NOT NULL,
            approver TEXT NOT NULL DEFAULT '',
            approved_at TEXT NOT NULL DEFAULT '',
            reject_reason TEXT NOT NULL DEFAULT '',
            implement_result TEXT NOT NULL,
            applicant TEXT NOT NULL,
            risk_level TEXT NOT NULL,
            window TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ops_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_no TEXT NOT NULL UNIQUE,
            system_name TEXT NOT NULL,
            account_name TEXT NOT NULL,
            owner TEXT NOT NULL,
            permission_level TEXT NOT NULL,
            status TEXT NOT NULL,
            last_login TEXT NOT NULL,
            expire_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meta (
            k TEXT PRIMARY KEY,
            v TEXT NOT NULL
        )"
    );
}

/**
 * 读取数据库结构版本。
 */
function db_version(PDO $pdo): int
{
    try {
        $value = $pdo->query("SELECT v FROM meta WHERE k = 'schema_version'")->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }

    return $value === false ? 0 : (int)$value;
}

/**
 * 写入数据库结构版本。
 */
function db_set_version(PDO $pdo, int $version): void
{
    $pdo->prepare("INSERT OR REPLACE INTO meta (k, v) VALUES ('schema_version', :v)")
        ->execute([':v' => (string)$version]);
}

/**
 * 判断字段是否存在。
 */
function db_has_column(PDO $pdo, string $table, string $column): bool
{
    foreach ($pdo->query('PRAGMA table_info(' . $table . ')') as $row) {
        if (($row['name'] ?? '') === $column) {
            return true;
        }
    }

    return false;
}

/**
 * 结构升级：补表、补字段、校准业务数据，不覆盖已有账号口令。
 */
function db_upgrade(PDO $pdo): void
{
    db_create_schema($pdo);

    $columns = [
        'changes' => [
            'approver' => "TEXT NOT NULL DEFAULT ''",
            'approved_at' => "TEXT NOT NULL DEFAULT ''",
            'reject_reason' => "TEXT NOT NULL DEFAULT ''",
        ],
        'users' => [
            'pwd_changed_at' => "TEXT NOT NULL DEFAULT ''",
        ],
    ];
    foreach ($columns as $table => $definitions) {
        foreach ($definitions as $column => $definition) {
            if (!db_has_column($pdo, $table, $column)) {
                $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
            }
        }
    }

    $pdo->beginTransaction();

    try {
        db_ensure_engineers($pdo);
        db_apply_data_fixes($pdo);
        db_seed_shifts($pdo);
        db_seed_ticket_events($pdo, true);
        db_recompute_sla($pdo);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * 写入初始业务数据。
 */
function db_seed_data(PDO $pdo): void
{
    $pdo->beginTransaction();

    try {
        // 系统账号：仅管理员使用部署下发的初始口令，其余账号各自独立口令
        $users = [
            ['admin@xinghai-it.cn', 'Xhitsm@2026', '高文博', '系统管理员', '2025-11-03 09:10:00'],
            ['chen.zhiyuan@xinghai-it.cn', 'Czy@Xh2026', '陈志远', '运维工程师', '2025-11-06 10:25:00'],
            ['liu.siyuan@xinghai-it.cn', 'Lsy@Xh2026', '刘思远', '值班工程师', '2025-11-19 14:40:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password, display_name, role, created_at, pwd_changed_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($users as $row) {
            $stmt->execute([
                $row[0],
                password_hash($row[1], PASSWORD_DEFAULT),
                $row[2],
                $row[3],
                $row[4],
                '',
            ]);
        }

        db_ensure_engineers($pdo);

        // 工单
        $tickets = [
            ['XH-TK-2025-1103', '光谷数据中心 A 区核心交换机端口震荡', '网络异常', '紧急', '陈志远', '已关闭', '孙立群', '监控告警', '2025-11-05 08:42:00', 'A 区接入交换机 Gi1/0/24 端口出现反复 up/down，影响三台业务服务器。现场更换光模块后恢复。'],
            ['XH-TK-2025-1118', '财务共享平台登录提示凭证过期', '账号权限', '高', '刘思远', '已关闭', '周雅琴', '服务台', '2025-11-18 09:15:00', '财务共享平台与统一认证的票据时钟偏差 6 分钟，校准 NTP 后恢复正常。'],
            ['XH-TK-2025-1204', '备份系统夜间任务连续失败', '系统故障', '高', '陈志远', '已关闭', '黄立', '监控告警', '2025-12-04 07:26:00', '备份介质剩余空间不足，清理过期归档并调整保留策略为 30 天。'],
            ['XH-TK-2025-1219', '武昌机房 UPS 电池组告警', '硬件报修', '紧急', '刘思远', '已关闭', '邓超', '巡检发现', '2025-12-19 15:08:00', 'UPS 电池组第 3 串电压偏低，厂商上门更换整组电池，续航验证通过。'],
            ['XH-TK-2026-0107', '人事系统月度结算任务超时', '数据库', '高', '陈志远', '已关闭', '周雅琴', '服务台', '2026-01-07 20:35:00', '结算存储过程缺少索引，补建复合索引后执行时间由 42 分钟降至 3 分钟。'],
            ['XH-TK-2026-0212', '办公区无线认证页面无法打开', '网络异常', '中', '刘思远', '已关闭', '许静', '服务台', '2026-02-12 10:02:00', '无线控制器证书到期，更新证书并重启认证服务。'],
            ['XH-TK-2026-0311', '堡垒机会话录像存储写入缓慢', '系统故障', '中', '陈志远', '已关闭', '黄立', '监控告警', '2026-03-11 13:48:00', '录像存储 NFS 挂载参数不合理，调整 rsize/wsize 并启用本地缓存。'],
            ['XH-TK-2026-0423', '机房精密空调回风温度偏高', '硬件报修', '高', '邓超', '已关闭', '邓超', '监控告警', '2026-04-23 14:20:00', '冷凝器积灰导致散热效率下降，清洗后回风温度回落至 24℃。'],
            ['XH-TK-2026-0526', '日志平台索引写入量突增', '系统故障', '中', '黄立', '处理中', '黄立', '监控告警', '2026-05-26 09:33:00', '某业务系统调试日志级别误设为 DEBUG，已通知研发调整，观察索引增速。'],
            ['XH-TK-2026-0708', '新员工账号批量开通权限异常', '账号权限', '中', '刘思远', '待验证', '许静', '服务台', '2026-07-08 11:12:00', '批量导入模板中部门字段与组织架构不一致，修正模板后重新同步。'],
            ['XH-TK-2026-0819', '云管平台无法查询虚拟机监控指标', '系统故障', '高', '陈志远', '处理中', '孙立群', '服务台', '2026-08-19 16:05:00', '监控采集组件与云管平台版本不匹配，正在协调厂商提供兼容补丁。'],
            ['XH-TK-2026-0903', '灾备机房链路延迟抖动', '网络异常', '高', '刘思远', '待受理', '邓超', '监控告警', '2026-09-03 08:18:00', '汉口灾备机房专线延迟在 12ms 至 46ms 之间抖动，已提交运营商排查。'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO tickets (ticket_no, title, category, priority, assignee, status, requester, source, created_at, description)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($tickets as $row) {
            $stmt->execute($row);
        }

        // 资产台账
        $assets = [
            ['AST-2025-0101', '光谷 A 区核心交换机 SW-CORE-01', '核心交换机', '光谷数据中心 A 区', '陈志远', '2027-11-30', '在用', '华为', 'CE6881-48S6CQ', '10.20.1.1', '2025-11-04'],
            ['AST-2025-0102', '光谷 A 区接入交换机 SW-ACC-07', '接入交换机', '光谷数据中心 A 区', '刘思远', '2027-06-30', '在用', '华为', 'S5735-L48T4X', '10.20.1.17', '2025-11-04'],
            ['AST-2025-0103', '边界防火墙 FW-EDGE-01', '防火墙', '光谷数据中心 A 区', '陈志远', '2028-03-31', '在用', '深信服', 'AF-2000-FH2250B', '10.20.0.254', '2025-11-12'],
            ['AST-2025-0104', '业务数据库服务器 DB-PROD-02', '机架服务器', '光谷数据中心 A 区', '黄立', '2027-09-30', '在用', '浪潮', 'NF5280M6', '10.20.3.22', '2025-11-20'],
            ['AST-2025-0105', '虚拟化集群节点 ESXi-04', '机架服务器', '光谷数据中心 B 区', '陈志远', '2027-12-31', '在用', '戴尔', 'PowerEdge R750', '10.20.4.14', '2025-12-02'],
            ['AST-2025-0106', '备份存储阵列 NAS-BAK-01', '磁盘阵列', '武昌机房', '黄立', '2026-12-31', '待检修', '群晖', 'RS4021xs+', '10.30.2.10', '2025-12-15'],
            ['AST-2026-0107', '武昌机房 UPS 主机 UPS-WC-01', 'UPS 电源', '武昌机房', '邓超', '2029-01-31', '在用', '施耐德', 'Galaxy VS 60kVA', '10.30.9.5', '2026-01-09'],
            ['AST-2026-0108', '日志检索集群节点 LOG-03', '机架服务器', '光谷数据中心 B 区', '黄立', '2028-06-30', '在用', '新华三', 'R4900 G5', '10.20.5.33', '2026-02-18'],
            ['AST-2026-0109', '汉口灾备存储 EMC-DR-01', '磁盘阵列', '汉口灾备机房', '陈志远', '2028-09-30', '在用', '戴尔', 'PowerStore 1200T', '10.40.2.11', '2026-04-07'],
            ['AST-2026-0110', '办公区无线控制器 WLC-01', '无线控制器', '武昌机房', '刘思远', '2027-03-31', '在用', '华为', 'AC6805', '10.30.1.8', '2026-05-21'],
            ['AST-2026-0111', '堡垒机运维审计 BHS-01', '安全设备', '光谷数据中心 A 区', '邓超', '2028-11-30', '在用', '奇安信', 'SecFox-BHS', '10.20.8.6', '2026-07-14'],
            ['AST-2026-0112', '灾备链路路由器 RT-DR-01', '路由器', '汉口灾备机房', '刘思远', '2029-03-31', '备件', '华为', 'AR6280', '10.40.0.1', '2026-08-26'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO assets (asset_no, asset_name, asset_type, room, owner, warranty_end, status, vendor, model, ip_address, purchased_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($assets as $row) {
            $stmt->execute($row);
        }

        // SLA 监控（达标结论在时间线生成后按用时与时限统一计算）
        $sla = [
            ['SLA-2025-1101', 'XH-TK-2025-1103', 'ENG-1001', '15 分钟', '4 小时', 9, 168, '2025-11-05 13:10:00'],
            ['SLA-2025-1102', 'XH-TK-2025-1118', 'ENG-1002', '30 分钟', '8 小时', 22, 336, '2025-11-18 17:40:00'],
            ['SLA-2025-1203', 'XH-TK-2025-1204', 'ENG-1001', '15 分钟', '4 小时', 11, 402, '2025-12-04 14:05:00'],
            ['SLA-2025-1204', 'XH-TK-2025-1219', 'ENG-1002', '15 分钟', '4 小时', 8, 226, '2025-12-20 09:30:00'],
            ['SLA-2026-0105', 'XH-TK-2026-0107', 'ENG-1001', '30 分钟', '8 小时', 25, 468, '2026-01-08 10:15:00'],
            ['SLA-2026-0206', 'XH-TK-2026-0212', 'ENG-1002', '30 分钟', '8 小时', 27, 315, '2026-02-12 17:00:00'],
            ['SLA-2026-0307', 'XH-TK-2026-0311', 'ENG-1001', '30 分钟', '8 小时', 18, 288, '2026-03-12 09:20:00'],
            ['SLA-2026-0408', 'XH-TK-2026-0423', 'ENG-1003', '15 分钟', '4 小时', 12, 254, '2026-04-23 19:10:00'],
            ['SLA-2026-0509', 'XH-TK-2026-0526', 'ENG-1004', '30 分钟', '8 小时', 21, 0, '2026-05-26 14:00:00'],
            ['SLA-2026-0710', 'XH-TK-2026-0708', 'ENG-1002', '30 分钟', '8 小时', 29, 396, '2026-07-09 10:05:00'],
            ['SLA-2026-0811', 'XH-TK-2026-0819', 'ENG-1001', '15 分钟', '4 小时', 42, 0, '2026-08-20 09:00:00'],
            ['SLA-2026-0912', 'XH-TK-2026-0903', 'ENG-1002', '15 分钟', '4 小时', 42, 0, '2026-09-03 09:00:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO sla_monitors (monitor_no, ticket_no, owner_id, response_limit, resolve_limit, response_minutes, resolve_minutes, is_met, checked_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($sla as $row) {
            $stmt->execute([
                $row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6], '临界', $row[7],
            ]);
        }

        // 知识库
        $docs = [
            ['KB-2025-001', '核心交换机端口震荡排查步骤', '故障处置', '2025-11-08 10:20:00', 486, '陈志远', '从光模块、端口协商、链路聚合三个层面定位端口反复 up/down 的通用方法。', "一、确认故障范围\n通过网管平台查看端口 up/down 日志，记录时间间隔与关联端口。若同一板卡多个端口同时震荡，优先排查板卡供电与背板链路。\n\n二、检查物理层\n替换光模块与光纤跳线，观察光功率是否在 -8dBm 至 -2dBm 之间。使用 display interface 查看 CRC 错误计数是否持续增长。\n\n三、检查配置层\n确认两端端口速率、双工模式一致。启用链路聚合时，成员端口必须属于同一聚合组且配置完全相同。\n\n四、处置与验证\n更换故障部件后持续观察 30 分钟，确认端口状态稳定、业务丢包率低于 0.01% 后关闭工单。"],
            ['KB-2025-002', '统一认证票据时钟偏差处理指引', '操作手册', '2025-12-02 15:45:00', 312, '刘思远', '统一认证依赖时间戳校验，服务器时钟偏差超过 5 分钟会导致登录凭证失效。', "一、现象确认\n用户登录时提示“凭证已过期”或“票据校验失败”，但账号口令正确。\n\n二、排查步骤\n在应用服务器执行 date 命令查看系统时间，与统一认证服务器比对。检查 chronyd 或 w32time 服务运行状态与上游时间源可达性。\n\n三、修复操作\n将应用服务器时间源指向内网 NTP 服务（10.20.0.20），执行 chronyc makestep 强制同步，确认偏差小于 1 秒。\n\n四、预防措施\n把“时钟偏差监控”纳入日常巡检项，偏差超过 30 秒触发告警。"],
            ['KB-2025-003', '备份介质容量与保留策略规范', '巡检标准', '2025-11-25 09:30:00', 274, '黄立', '备份存储容量低于 20% 时必须清理过期归档，保留策略统一为 30 天。', "一、容量水位\n备份池使用率超过 80% 触发预警，超过 90% 触发严重告警。每日 08:00 由监控平台自动采集。\n\n二、保留策略\n数据库全量备份保留 30 天，日志备份保留 7 天，年度归档保留 3 年。过期数据由备份系统按策略自动回收。\n\n三、清理流程\n清理前核对归档清单，确认无未完成的恢复演练依赖。清理操作需在变更窗口内执行并留存记录。\n\n四、验证\n清理完成后执行一次抽样恢复，确认备份链完整可用。"],
            ['KB-2026-004', '机房 UPS 电池组更换作业规范', '操作手册', '2026-01-15 14:10:00', 198, '邓超', 'UPS 电池组更换需在负载切换至旁路后进行，全程双人作业并记录电压曲线。', "一、作业准备\n确认备用电池组已到货并完成开箱检验，准备绝缘手套、力矩扳手、万用表与作业记录表。提前 24 小时通知业务方。\n\n二、负载切换\n将 UPS 切换至维修旁路，确认输出电压稳定在 220V±2%。逐串断开电池组，测量单节电压并记录。\n\n三、更换与校验\n按厂家顺序更换电池，紧固力矩符合手册要求。恢复充电 12 小时后执行 30% 负载放电验证，续航不低于设计值 90%。\n\n四、收尾\n恢复市电供电模式，清理现场，更新资产台账中的电池更换日期。"],
            ['KB-2026-005', '数据库慢查询定位与索引优化', '故障处置', '2026-02-20 11:05:00', 521, '陈志远', '通过执行计划与等待事件定位慢查询，优先补建高频过滤字段的复合索引。', "一、采集慢查询\n开启慢查询日志，阈值设为 1 秒。使用 pt-query-digest 聚合分析，按总耗时排序取前 20 条。\n\n二、分析执行计划\n对目标语句执行 EXPLAIN，关注 type 为 ALL 的全表扫描与 Using filesort。统计过滤字段的基数与选择性。\n\n三、优化与验证\n按最左前缀原则建立复合索引，避免在索引列上使用函数。上线前在预发布库对比执行时间与扫描行数。\n\n四、回归观察\n优化后持续观察一周，确认慢查询数量下降且无写入性能退化。"],
            ['KB-2026-006', '无线认证证书更新操作说明', '操作手册', '2026-03-05 16:30:00', 167, '刘思远', '无线控制器证书到期会导致认证页面无法打开，需提前 30 天完成更新。', "一、证书申请\n通过内部 CA 申请无线控制器证书，通用名称填写 portal.xinghai-it.cn，有效期 2 年。\n\n二、导入与绑定\n在无线控制器管理界面上传证书与私钥，绑定至 portal 服务模板，确认证书链完整。\n\n三、生效验证\n重启认证服务，使用手机与笔记本分别连接指定 SSID，确认认证页面正常弹出并可完成登录。\n\n四、归档\n将证书文件与私钥存入密码管理系统，更新证书到期提醒。"],
            ['KB-2026-007', '堡垒机录像存储性能调优', '操作手册', '2026-04-12 09:50:00', 143, '陈志远', 'NFS 挂载参数不合理会造成录像写入缓慢，建议启用本地缓存并调整块大小。', "一、现象\n运维人员回放会话录像时加载超过 30 秒，堡垒机写入队列持续堆积。\n\n二、排查\n使用 nfsstat 查看重传率，iostat 观察存储端写入延迟。确认挂载参数中 rsize/wsize 为默认 4K。\n\n三、调整\n卸载后以 rsize=1048576,wsize=1048576,hard,timeo=600 重新挂载，启用本地写缓存。\n\n四、验证\n连续写入 50 段录像，平均写入延迟由 180ms 降至 22ms，回放加载时间小于 3 秒。"],
            ['KB-2026-008', '机房精密空调巡检要点', '巡检标准', '2026-05-18 08:40:00', 209, '邓超', '每日巡检记录回风温度、湿度、冷凝水排放与压缩机运行状态。', "一、温湿度\n冷通道温度控制在 22℃±2℃，相对湿度 40% 至 60%。回风温度超过 27℃ 立即上报。\n\n二、设备状态\n检查压缩机运行电流、冷凝器进出水温差、风机转速。冷凝器每季度清洗一次。\n\n三、告警处理\n出现高压告警时优先检查冷凝器散热与冷媒压力，禁止盲目复位。\n\n四、记录\n巡检结果录入运维平台，异常项附现场照片并跟踪闭环。"],
            ['KB-2026-009', '灾备专线抖动排查与运营商协同', '应急预案', '2026-09-05 10:15:00', 88, '刘思远', '灾备专线延迟抖动需区分设备侧与线路侧，及时向运营商提供检测证据。', "一、快速判断\n在两端路由器执行持续 ping 与 traceroute，记录丢包率与时延分布。若丢包集中在某一跳，倾向线路侧问题。\n\n二、设备侧排查\n检查接口光功率、CRC 错误、QoS 队列丢弃计数。确认无异常后排除本地设备因素。\n\n三、协同运营商\n整理检测时间、源目地址、丢包率与 MTR 结果，提交运营商工单并要求提供线路质量报告。\n\n四、临时措施\n在抖动期间将灾备复制任务限速，优先保障数据库日志同步。"],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO knowledge_docs (doc_no, title, category, updated_at, views, author, summary, content)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($docs as $row) {
            $stmt->execute($row);
        }

        // 变更管理（含审批人、审批时间与驳回原因；实施窗口已过的单据已闭环）
        $changes = [
            ['CHG-2025-0112', '光谷 A 区核心交换机固件升级至 V200R021C10', '2025-11-10 10:20:00', '已完成', '成功', '陈志远', '中', '2025-11-14 23:00-次日 02:00', '高文博', '2025-11-11 09:20:00', ''],
            ['CHG-2025-0126', '备份系统保留策略由 60 天调整为 30 天', '2025-11-26 14:35:00', '已完成', '成功', '黄立', '低', '2025-11-28 20:00-21:00', '高文博', '2025-11-27 10:05:00', ''],
            ['CHG-2025-1218', '武昌机房 UPS 电池组整体更换', '2025-12-18 09:05:00', '已完成', '成功', '邓超', '高', '2025-12-20 22:00-次日 04:00', '高文博', '2025-12-19 09:30:00', ''],
            ['CHG-2026-0109', '人事系统结算存储过程索引优化', '2026-01-09 11:40:00', '已完成', '成功', '陈志远', '中', '2026-01-10 21:00-22:30', '高文博', '2026-01-09 15:10:00', ''],
            ['CHG-2026-0223', '无线控制器证书更新与认证服务重启', '2026-02-23 15:15:00', '已完成', '部分成功', '刘思远', '中', '2026-02-25 20:00-21:30', '高文博', '2026-02-24 09:45:00', ''],
            ['CHG-2026-0317', '堡垒机录像存储 NFS 挂载参数调整', '2026-03-17 10:55:00', '已完成', '成功', '陈志远', '低', '2026-03-18 22:00-23:00', '高文博', '2026-03-17 14:20:00', ''],
            ['CHG-2026-0506', '日志平台新增两个检索节点', '2026-05-06 09:25:00', '已完成', '部分成功', '黄立', '中', '2026-05-09 20:00-次日 01:00', '高文博', '2026-05-07 10:30:00', ''],
            ['CHG-2026-0714', '堡垒机运维审计策略升级', '2026-07-14 16:20:00', '已完成', '成功', '邓超', '中', '2026-07-19 21:00-23:00', '高文博', '2026-07-15 10:05:00', ''],
            ['CHG-2026-0821', '云管平台监控采集组件版本对齐', '2026-08-21 10:10:00', '已驳回', '未开始', '陈志远', '高', '2026-08-29 22:00-次日 03:00', '高文博', '2026-08-27 09:40:00', '实施窗口已过期且未附回退方案，请补充后重新提交。'],
            ['CHG-2026-0902', '汉口灾备专线带宽临时扩容', '2026-09-02 09:45:00', '待审批', '未开始', '刘思远', '高', '2026-12-19 00:00-06:00', '', '', ''],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO changes (change_no, content, apply_time, approval_status, implement_result, applicant, risk_level, window, approver, approved_at, reject_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($changes as $row) {
            $stmt->execute($row);
        }

        // 运维账号
        $opsAccounts = [
            ['OPS-2025-001', '运维堡垒机', 'ops.chenzy', '陈志远', '管理员', '启用', '2026-09-05 08:42:00', '2027-06-30'],
            ['OPS-2025-002', '运维堡垒机', 'ops.liusy', '刘思远', '运维', '启用', '2026-09-05 08:15:00', '2027-06-30'],
            ['OPS-2025-003', '监控告警平台', 'monitor.huangl', '黄立', '运维', '启用', '2026-09-04 17:26:00', '2027-03-31'],
            ['OPS-2025-004', '备份管理系统', 'backup.dengc', '邓超', '管理员', '启用', '2026-09-05 09:02:00', '2027-09-30'],
            ['OPS-2025-005', '云管平台', 'cloud.chenzy', '陈志远', '管理员', '启用', '2026-09-03 14:30:00', '2027-12-31'],
            ['OPS-2025-006', '日志检索平台', 'log.huangl', '黄立', '只读', '启用', '2026-09-02 10:11:00', '2026-12-31'],
            ['OPS-2026-007', '运维堡垒机', 'audit.gaowb', '高文博', '审计', '启用', '2026-08-28 16:45:00', '2027-08-31'],
            ['OPS-2026-008', '监控告警平台', 'monitor.liusy', '刘思远', '只读', '停用', '2026-06-30 09:20:00', '2026-07-31'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO ops_accounts (account_no, system_name, account_name, owner, permission_level, status, last_login, expire_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($opsAccounts as $row) {
            $stmt->execute($row);
        }

        db_seed_shifts($pdo);
        db_seed_ticket_events($pdo, true);
        db_recompute_sla($pdo);

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * 责任工程师编号台账（SLA 责任编号与人员一一对应）。
 */
function db_ensure_engineers(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM engineers')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $rows = [
        ['ENG-1001', '陈志远', '运维工程师', '13907128816'],
        ['ENG-1002', '刘思远', '值班工程师', '13807126534'],
        ['ENG-1003', '邓超', '机房工程师', '13707120973'],
        ['ENG-1004', '黄立', '系统工程师', '13607124452'],
    ];
    $stmt = $pdo->prepare('INSERT INTO engineers (eng_no, display_name, role, phone) VALUES (?, ?, ?, ?)');
    foreach ($rows as $row) {
        $stmt->execute($row);
    }
}

/**
 * 把时限文本换算为分钟：15 分钟 => 15，8 小时 => 480。
 */
function db_limit_minutes(string $limit): int
{
    if (preg_match('/(\d+)\s*小时/u', $limit, $matches) === 1) {
        return (int)$matches[1] * 60;
    }
    if (preg_match('/(\d+)\s*分钟/u', $limit, $matches) === 1) {
        return (int)$matches[1];
    }

    return 0;
}

/**
 * 按响应/解决用时与时限计算达标结论。
 *
 * 解决用时为 0 表示尚未修复：响应已超时判未达标，否则判临界。
 */
function db_sla_verdict(int $responseMinutes, int $resolveMinutes, string $responseLimit, string $resolveLimit): string
{
    $responseCap = db_limit_minutes($responseLimit);
    $resolveCap = db_limit_minutes($resolveLimit);

    if ($responseCap > 0 && $responseMinutes > $responseCap) {
        return '未达标';
    }
    if ($resolveCap > 0 && $resolveMinutes > $resolveCap) {
        return '未达标';
    }
    if ($resolveMinutes === 0) {
        return '临界';
    }

    return '达标';
}

/**
 * 读取一张工单各阶段的动作时间。
 *
 * @return array{created: int, accept: int|null, fix: int|null, close: int|null}
 */
function db_ticket_stage_times(PDO $pdo, string $ticketNo): array
{
    $createdStmt = $pdo->prepare('SELECT created_at FROM tickets WHERE ticket_no = :no LIMIT 1');
    $createdStmt->execute([':no' => $ticketNo]);
    $createdRaw = (string)$createdStmt->fetchColumn();
    $createdTs = strtotime($createdRaw);

    $stages = [
        'created' => $createdTs === false ? 0 : $createdTs,
        'accept' => null,
        'fix' => null,
        'close' => null,
    ];

    $stmt = $pdo->prepare(
        'SELECT event_type, MIN(occurred_at) AS at FROM ticket_events
         WHERE ticket_no = :no AND event_type IN (\'接单\', \'修复\', \'关单\')
         GROUP BY event_type'
    );
    $stmt->execute([':no' => $ticketNo]);
    foreach ($stmt->fetchAll() as $row) {
        $ts = strtotime((string)$row['at']);
        if ($ts === false) {
            continue;
        }
        if ($row['event_type'] === '接单') {
            $stages['accept'] = $ts;
        } elseif ($row['event_type'] === '修复') {
            $stages['fix'] = $ts;
        } elseif ($row['event_type'] === '关单') {
            $stages['close'] = $ts;
        }
    }

    return $stages;
}

/**
 * 按工单时间线重算 SLA 用时与结论。
 *
 * 响应用时 = 创建 → 接单；尚未接单时按创建 → 检查时间的已耗时计算。
 * 解决用时 = 创建 → 修复；尚未修复记 0。
 */
function db_recompute_sla(PDO $pdo, ?string $ticketNo = null): void
{
    $sql = 'SELECT s.id, s.ticket_no, s.response_limit, s.resolve_limit, s.checked_at FROM sla_monitors s';
    $params = [];
    if ($ticketNo !== null) {
        $sql .= ' WHERE s.ticket_no = :no';
        $params[':no'] = $ticketNo;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $update = $pdo->prepare(
        'UPDATE sla_monitors SET response_minutes = :response, resolve_minutes = :resolve, is_met = :met WHERE id = :id'
    );

    foreach ($rows as $row) {
        $stages = db_ticket_stage_times($pdo, (string)$row['ticket_no']);
        if ($stages['created'] <= 0) {
            continue;
        }

        $checkedTs = strtotime((string)$row['checked_at']);
        if ($stages['accept'] !== null) {
            $response = (int)round(($stages['accept'] - $stages['created']) / 60);
        } elseif ($checkedTs !== false && $checkedTs > $stages['created']) {
            $response = (int)round(($checkedTs - $stages['created']) / 60);
        } else {
            $response = 0;
        }

        $resolve = $stages['fix'] !== null
            ? (int)round(($stages['fix'] - $stages['created']) / 60)
            : 0;

        $verdict = db_sla_verdict($response, $resolve, (string)$row['response_limit'], (string)$row['resolve_limit']);
        $update->execute([
            ':response' => max(0, $response),
            ':resolve' => max(0, $resolve),
            ':met' => $verdict,
            ':id' => (int)$row['id'],
        ]);
    }
}

/**
 * 生成每日白班 + 夜班排班（2026-03-01 至 2026-09-01），周五补备班。
 */
function db_seed_shifts(PDO $pdo): void
{
    $people = [
        ['刘思远', '13807126534'],
        ['陈志远', '13907128816'],
        ['邓超', '13707120973'],
        ['黄立', '13607124452'],
    ];

    $pdo->exec('DELETE FROM shifts');
    $stmt = $pdo->prepare(
        'INSERT INTO shifts (shift_no, shift_date, person, phone, shift_type, remark) VALUES (?, ?, ?, ?, ?, ?)'
    );

    $start = strtotime('2026-03-01 00:00:00');
    $end = strtotime('2026-09-01 00:00:00');
    $index = 0;

    for ($ts = $start; $ts <= $end; $ts += 86400) {
        $date = date('Y-m-d', $ts);
        $dayOfWeek = (int)date('N', $ts);
        $day = $people[$index % 4];
        $night = $people[($index + 2) % 4];

        $stmt->execute([
            'DUTY-' . date('Ymd', $ts) . '-D',
            $date,
            $day[0],
            $day[1],
            '白班',
            $dayOfWeek >= 6 ? '周末现场值守与巡检' : '光谷数据中心现场值守与工单受理',
        ]);
        $stmt->execute([
            'DUTY-' . date('Ymd', $ts) . '-N',
            $date,
            $night[0],
            $night[1],
            '夜班',
            '夜间监控告警响应与紧急处置',
        ]);

        if ($dayOfWeek === 5) {
            $standby = $people[($index + 1) % 4];
            $stmt->execute([
                'DUTY-' . date('Ymd', $ts) . '-S',
                $date,
                $standby[0],
                $standby[1],
                '备班',
                '周末远程待命，30 分钟内到场',
            ]);
        }

        $index++;
    }

    $holidays = [
        ['2026-04-05', '清明假期双人值守'],
        ['2026-05-01', '劳动节双人值守'],
        ['2026-06-19', '端午假期双人值守'],
    ];
    foreach ($holidays as $offset => $holiday) {
        $person = $people[$offset % 4];
        $stmt->execute([
            'DUTY-' . str_replace('-', '', $holiday[0]) . '-H',
            $holiday[0],
            $person[0],
            $person[1],
            '节假日值守',
            $holiday[1],
        ]);
    }
}

/**
 * 按工单实际流转生成处置事件（每张工单时间线各不相同）。
 *
 * @param array<string, mixed> $ticket
 * @param array<string, mixed>|null $sla
 * @return array<int, array{0: string, 1: string, 2: string, 3: int}>
 */
function db_ticket_event_rows(array $ticket, ?array $sla): array
{
    $createdTs = strtotime((string)$ticket['created_at']);
    if ($createdTs === false) {
        return [];
    }

    $status = (string)$ticket['status'];
    $assignee = (string)$ticket['assignee'];
    $responseMinutes = $sla !== null ? (int)$sla['response_minutes'] : 12;
    $resolveMinutes = $sla !== null ? (int)$sla['resolve_minutes'] : 0;

    $acceptAt = $createdTs + max($responseMinutes, 5) * 60;
    $dispatchAt = $acceptAt - 4 * 60;
    if ($dispatchAt < $createdTs) {
        $dispatchAt = $createdTs + 2 * 60;
        $acceptAt = $dispatchAt + 8 * 60;
    }
    $arriveAt = $acceptAt + 25 * 60;

    $rows = [['创建', '服务台', '由' . $ticket['source'] . '生成，报障人' . $ticket['requester'], $createdTs]];

    if ($status === '待受理') {
        return $rows;
    }

    $rows[] = ['派单', '值班调度', '按技能组派单给' . $assignee, $dispatchAt];
    $rows[] = ['接单', $assignee, '受理人已接单，开始远程排查', $acceptAt];
    $rows[] = ['到场', $assignee, '到达现场并完成环境确认', $arriveAt];

    if (in_array($status, ['待验证', '已关闭'], true)) {
        $fixAt = $createdTs + max($resolveMinutes, (int)(($arriveAt - $createdTs) / 60) + 45) * 60;
        $rows[] = ['修复', $assignee, '处置完成，提交业务方验证', $fixAt];

        if ($status === '已关闭') {
            $rows[] = ['关单', '值班主管', '验证通过，工单关闭', $fixAt + 12 * 60];
        }
    }

    return $rows;
}

/**
 * 重建全部工单处置时间线。
 */
function db_seed_ticket_events(PDO $pdo, bool $rebuild = false): void
{
    $tickets = $pdo->query('SELECT * FROM tickets ORDER BY id')->fetchAll();
    $slaRows = $pdo->query('SELECT * FROM sla_monitors')->fetchAll();

    $slaByTicket = [];
    foreach ($slaRows as $row) {
        $slaByTicket[(string)$row['ticket_no']] = $row;
    }

    if ($rebuild) {
        $pdo->exec('DELETE FROM ticket_events');
    }

    $hasEvents = $pdo->prepare('SELECT COUNT(*) FROM ticket_events WHERE ticket_no = :no');
    $stmt = $pdo->prepare(
        'INSERT INTO ticket_events (ticket_no, event_type, actor, note, occurred_at) VALUES (?, ?, ?, ?, ?)'
    );

    foreach ($tickets as $ticket) {
        if (!$rebuild) {
            // 已有真实处置动作的工单不再生成，避免覆盖线上操作记录
            $hasEvents->execute([':no' => $ticket['ticket_no']]);
            if ((int)$hasEvents->fetchColumn() > 0) {
                continue;
            }
        }

        $sla = $slaByTicket[(string)$ticket['ticket_no']] ?? null;
        foreach (db_ticket_event_rows($ticket, $sla) as $event) {
            $stmt->execute([
                $ticket['ticket_no'],
                $event[0],
                $event[1],
                $event[2],
                date('Y-m-d H:i:s', $event[3]),
            ]);
        }
    }
}

/**
 * 追加一条工单处置事件。
 */
function ticket_event_add(PDO $pdo, string $ticketNo, string $eventType, string $actor, string $note): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO ticket_events (ticket_no, event_type, actor, note, occurred_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$ticketNo, $eventType, $actor, $note, date('Y-m-d H:i:s')]);
}

/**
 * 修正历史数据中与当前状态不符的记录（结构升级时执行一次）。
 */
function db_apply_data_fixes(PDO $pdo): void
{
    $assignees = [
        'XH-TK-2026-0423' => '邓超',
        'XH-TK-2026-0526' => '黄立',
    ];
    $stmt = $pdo->prepare('UPDATE tickets SET assignee = :assignee WHERE ticket_no = :no');
    foreach ($assignees as $ticketNo => $assignee) {
        $stmt->execute([':assignee' => $assignee, ':no' => $ticketNo]);
    }

    // 责任编号与受理人保持一致，避免同一人挂两个编号
    $pdo->exec(
        "UPDATE sla_monitors SET owner_id = (
            SELECT e.eng_no FROM tickets t JOIN engineers e ON e.display_name = t.assignee
            WHERE t.ticket_no = sla_monitors.ticket_no LIMIT 1
         )
         WHERE EXISTS (
            SELECT 1 FROM tickets t JOIN engineers e ON e.display_name = t.assignee
            WHERE t.ticket_no = sla_monitors.ticket_no
         )"
    );

    $fixes = [
        ['CHG-2026-0714', '已完成', '成功', '高文博', '2026-07-15 10:05:00', '', '2026-07-19 21:00-23:00'],
        ['CHG-2026-0506', '已完成', '部分成功', '高文博', '2026-05-07 10:30:00', '', '2026-05-09 20:00-次日 01:00'],
        ['CHG-2026-0821', '已驳回', '未开始', '高文博', '2026-08-27 09:40:00', '实施窗口已过期且未附回退方案，请补充后重新提交。', '2026-08-29 22:00-次日 03:00'],
        ['CHG-2026-0902', '待审批', '未开始', '', '', '', '2026-12-19 00:00-06:00'],
    ];
    $stmt = $pdo->prepare(
        'UPDATE changes SET approval_status = :status, implement_result = :result, approver = :approver,
            approved_at = :approved_at, reject_reason = :reason, window = :window WHERE change_no = :no'
    );
    foreach ($fixes as $fix) {
        $stmt->execute([
            ':status' => $fix[1],
            ':result' => $fix[2],
            ':approver' => $fix[3],
            ':approved_at' => $fix[4],
            ':reason' => $fix[5],
            ':window' => $fix[6],
            ':no' => $fix[0],
        ]);
    }

    $pdo->exec(
        "UPDATE changes SET approver = '高文博', approved_at = datetime(apply_time, '+1 day')
         WHERE approval_status IN ('已完成', '实施中') AND (approver = '' OR approved_at = '')"
    );

    // 独立口令：只有管理员保留部署初始口令，工程师账号改为各自口令
    $passwords = [
        'chen.zhiyuan@xinghai-it.cn' => 'Czy@Xh2026',
        'liu.siyuan@xinghai-it.cn' => 'Lsy@Xh2026',
    ];
    $check = $pdo->prepare('SELECT password FROM users WHERE username = :u LIMIT 1');
    $update = $pdo->prepare('UPDATE users SET password = :pwd, pwd_changed_at = :at WHERE username = :u');
    foreach ($passwords as $username => $plain) {
        $check->execute([':u' => $username]);
        $hash = (string)$check->fetchColumn();
        if ($hash !== '' && password_verify('Xhitsm@2026', $hash)) {
            $update->execute([
                ':pwd' => password_hash($plain, PASSWORD_DEFAULT),
                ':at' => date('Y-m-d H:i:s'),
                ':u' => $username,
            ]);
        }
    }
}
