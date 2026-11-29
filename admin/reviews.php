<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

$perPage = 20;

// Tab -> value of review_removed. Also a whitelist for ?tab=.
$tabs = [
    'visible' => ['label' => 'Vidljive',  'removed' => 0],
    'removed' => ['label' => 'Uklonjene', 'removed' => 1],
];
$tab = query_str('tab', 'visible');
if (!isset($tabs[$tab])) {
    $tab = 'visible';
}
$page = query_int('page', 1);

// ---------- POST: hide or restore one review (soft delete – the text stays in the database) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $entryId = (int) ($_POST['id'] ?? 0);
    $action  = post_str('action');

    if ($action === 'hide' || $action === 'restore') {
        $removed = $action === 'hide' ? 1 : 0;
        // "updated_at = updated_at" keeps the old time, so moderation doesn't reorder the user's library
        $stmt = $pdo->prepare('UPDATE entries SET review_removed = ?, updated_at = updated_at
                                WHERE id = ? AND review IS NOT NULL');
        $stmt->execute([$removed, $entryId]);
        flash('success', $removed ? 'Recenzija je uklonjena.' : 'Recenzija je vraćena.');
    }
    // Back to the same tab and page (the form posts to the current URL, so ?tab= and ?page= are still there)
    redirect('admin/reviews.php?' . http_build_query(['tab' => $tab, 'page' => $page]));
}

// ---------- Counts for both tabs ----------
$counts = $pdo->query('SELECT review_removed, COUNT(*) FROM entries
                        WHERE review IS NOT NULL
                        GROUP BY review_removed')->fetchAll(PDO::FETCH_KEY_PAIR);   // [0 => 9, 1 => 1]

$total      = $counts[$tabs[$tab]['removed']] ?? 0;
$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

// ---------- Reviews of the selected tab, newest first ----------
$stmt = $pdo->prepare('SELECT e.id, e.rating, e.review, e.created_at, e.review_removed,
                              g.id AS game_id, g.title, u.id AS user_id, u.username, u.role, u.is_public
                         FROM entries e
                         JOIN games g ON g.id = e.game_id
                         JOIN users u ON u.id = e.user_id
                        WHERE e.review IS NOT NULL
                          AND e.review_removed = ?
                        ORDER BY e.created_at DESC
                        LIMIT ? OFFSET ?');
$stmt->execute([$tabs[$tab]['removed'], $perPage, $offset]);
$reviews = $stmt->fetchAll();

$pageTitle = 'Recenzije – moderacija';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= url('admin/moderation.php') ?>">&laquo; Moderacija</a></p>
<h1>Recenzije</h1>

<ul class="tabs">
    <?php foreach ($tabs as $key => $t): ?>
        <li>
            <a href="<?= url('admin/reviews.php?tab=' . $key) ?>" class="<?= $key === $tab ? 'active' : '' ?>">
                <?= $t['label'] ?> <span class="count"><?= $counts[$t['removed']] ?? 0 ?></span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (!$reviews): ?>
    <div class="empty-state"><p>Nema recenzija u ovoj kategoriji.</p></div>
<?php endif; ?>

<?php foreach ($reviews as $r): ?>
    <article class="review <?= $r['review_removed'] ? 'review-removed' : '' ?>">
        <header class="review-header">
            <a href="<?= url('game.php?id=' . $r['game_id']) ?>"><strong><?= e($r['title']) ?></strong></a>
            <?php if ($r['is_public']): ?>
                <a href="<?= url('profile.php?u=' . urlencode($r['username'])) ?>"><?= e($r['username']) ?></a>
            <?php else: ?>
                <span><?= e($r['username']) ?></span>
            <?php endif; ?>
            <?php if ($r['role'] === 'user'): ?>
                <?php
                // Only regular users' names can be reset; afterwards come back to this tab and page
                $resetUser   = ['id' => $r['user_id'], 'username' => $r['username']];
                $resetFields = ['return' => 'reviews', 'tab' => $tab, 'page' => $page];
                require __DIR__ . '/../includes/reset_name_form.php';
                ?>
            <?php endif; ?>
            <?php if ($r['rating'] !== null): ?>
                <span class="rating">★ <?= $r['rating'] ?>/10</span>
            <?php endif; ?>
            <time datetime="<?= e(date('Y-m-d', strtotime($r['created_at']))) ?>"><?= format_date($r['created_at']) ?></time>
            <span class="meta"><?= $r['review_removed'] ? 'Uklonjena' : 'Vidljiva' ?></span>
        </header>
        <p><?= nl2br(e($r['review'])) ?></p>

        <form method="post" class="review-actions">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $r['id'] ?>">
            <?php if ($r['review_removed']): ?>
                <input type="hidden" name="action" value="restore">
                <button type="submit" class="btn-secondary btn-small">Vrati</button>
            <?php else: ?>
                <input type="hidden" name="action" value="hide">
                <button type="submit" class="btn-danger btn-small">Ukloni</button>
            <?php endif; ?>
        </form>
    </article>
<?php endforeach; ?>

<?php
$pagePath    = 'admin/reviews.php';
$pageFilters = ['tab' => $tab];
require __DIR__ . '/../includes/pagination.php';
?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
