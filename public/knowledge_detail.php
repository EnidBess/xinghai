<?php
/**
 * 星海运维服务平台 - 知识库文档详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM knowledge_docs WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    render_header('文档详情', 'knowledge');
    echo '<div class="empty"><strong>文档不存在</strong>该文档可能已下线或编号有误</div>';
    render_footer();
    exit;
}

// 记录浏览
$pdo->prepare('UPDATE knowledge_docs SET views = views + 1 WHERE id = :id')->execute([':id' => $id]);

$stmt = $pdo->prepare('SELECT id, doc_no, title, category FROM knowledge_docs WHERE category = :cat AND id <> :id ORDER BY updated_at DESC LIMIT 5');
$stmt->execute([':cat' => $doc['category'], ':id' => $id]);
$related = $stmt->fetchAll();

render_header('知识库 · ' . $doc['doc_no'], 'knowledge');
?>
<div class="crumb">
    <a href="/knowledge.php">知识库</a>
    <span>/</span>
    <span><?= e($doc['category']) ?></span>
</div>

<div class="article-layout">
    <article class="card article">
        <div class="article-head">
            <span class="badge info"><?= e($doc['category']) ?></span>
            <h2><?= e($doc['title']) ?></h2>
            <p class="article-meta">
                <span><?= e($doc['doc_no']) ?></span>
                <span>作者 <?= e($doc['author']) ?></span>
                <span>更新于 <?= e(cn_datetime($doc['updated_at'])) ?></span>
                <span>浏览 <?= (int)$doc['views'] + 1 ?> 次</span>
            </p>
            <p class="article-summary"><?= e($doc['summary']) ?></p>
        </div>
        <div class="article-body">
            <?php foreach (explode("\n\n", (string)$doc['content']) as $para): ?>
            <?php $para = trim($para); if ($para === '') { continue; } ?>
            <?php if (preg_match('/^[一二三四五六七八九十]+、/u', $para) === 1): ?>
            <h3><?= e($para) ?></h3>
            <?php else: ?>
            <p><?= nl2br(e($para)) ?></p>
            <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </article>

    <aside class="card article-side">
        <div class="card-head">
            <h2>同类文档</h2>
        </div>
        <ul class="feed">
            <?php if (!$related): ?>
            <li><span class="feed-main"><em>该分类暂无其他文档</em></span></li>
            <?php endif; ?>
            <?php foreach ($related as $row): ?>
            <li>
                <span class="feed-date"><?= e(substr((string)$row['doc_no'], -3)) ?></span>
                <span class="feed-main">
                    <strong><a href="/knowledge_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['title']) ?></a></strong>
                    <em><?= e($row['doc_no']) ?></em>
                </span>
            </li>
            <?php endforeach; ?>
        </ul>
    </aside>
</div>

<div class="actions">
    <a class="btn btn-ghost" href="/knowledge.php">返回知识库</a>
</div>
<?php
render_footer();
