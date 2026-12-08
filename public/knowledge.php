<?php
/**
 * 星海运维服务平台 - 知识库（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$category = query_param('category');
$sort = query_param('sort');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(doc_no LIKE :kw OR title LIKE :kw OR summary LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($category !== '') {
    $where[] = 'category = :category';
    $params[':category'] = $category;
}

$orderBy = 'updated_at DESC, id DESC';
if ($sort === 'views') {
    $orderBy = 'views DESC, id DESC';
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM knowledge_docs' . $filterSql, $params);
$pager = pagination($total, 15);

$stmt = $pdo->prepare(
    'SELECT * FROM knowledge_docs' . $filterSql . ' ORDER BY ' . $orderBy . ' LIMIT :limit OFFSET :offset'
);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $pager['per'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pager['offset'], PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$categories = db_column($pdo, 'SELECT DISTINCT category FROM knowledge_docs ORDER BY category');

$totalViews = (int)db_scalar($pdo, 'SELECT COALESCE(SUM(views), 0) FROM knowledge_docs');

render_header('知识库', 'knowledge');
?>
<div class="kpi-row">
    <div class="kpi">
        <p class="kpi-label">筛选结果</p>
        <p class="kpi-value"><?= $total ?><span>篇</span></p>
        <p class="kpi-foot">文档按分类归档</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">累计浏览</p>
        <p class="kpi-value"><?= $totalViews ?><span>次</span></p>
        <p class="kpi-foot">团队知识沉淀</p>
    </div>
    <div class="kpi">
        <p class="kpi-label">库内分类</p>
        <p class="kpi-value"><?= count($categories) ?><span>类</span></p>
        <p class="kpi-foot">故障处置 / 操作手册 / 巡检标准 / 应急预案</p>
    </div>
</div>

<form class="toolbar" method="get" action="/knowledge.php">
    <div class="field">
        <label for="keyword">文档编号 / 标题 / 摘要</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 交换机 或 KB-2026">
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
        <label for="sort">排序</label>
        <select id="sort" name="sort">
            <option value="">按更新时间</option>
            <option value="views"<?= $sort === 'views' ? ' selected' : '' ?>>按浏览次数</option>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">筛选</button>
    <a class="btn btn-ghost" href="/knowledge.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>文档编号</th>
                <th>标题</th>
                <th>分类</th>
                <th>作者</th>
                <th>更新时间</th>
                <th style="text-align:right;">浏览次数</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="7">
                    <div class="empty"><strong>没有符合条件的文档</strong>请调整筛选条件后重试</div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/knowledge_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['doc_no']) ?></a></td>
                <td>
                    <a href="/knowledge_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['title']) ?></a>
                    <span class="sub"><?= e($row['summary']) ?></span>
                </td>
                <td><span class="badge info"><?= e($row['category']) ?></span></td>
                <td><?= e($row['author']) ?></td>
                <td class="muted"><?= e(cn_datetime($row['updated_at'])) ?></td>
                <td class="num"><?= (int)$row['views'] ?></td>
                <td><a href="/knowledge_detail.php?id=<?= (int)$row['id'] ?>">阅读</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php render_pager($pager, '篇文档', '文档内容仅限内部传阅'); ?>
<?php
render_footer();
