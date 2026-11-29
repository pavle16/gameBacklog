<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

$perPage = 20;
$q    = query_str('q');
$page = query_int('page', 1);

// ---------- Search (same approach as catalog.php) ----------
$whereSql = '';
$params   = [];
if ($q !== '') {
    $whereSql = 'WHERE g.title LIKE ?';
    $params[] = '%' . addcslashes($q, '%_\\') . '%';
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM games g $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

// entry_count = how many library entries will be deleted together with the game (ON DELETE CASCADE)
$stmt = $pdo->prepare("SELECT g.id, g.title, g.release_year, g.cover_path,
                              (SELECT COUNT(*) FROM entries e WHERE e.game_id = g.id) AS entry_count
                         FROM games g
                         $whereSql
                        ORDER BY g.title ASC
                        LIMIT ? OFFSET ?");
$stmt->execute([...$params, $perPage, $offset]);
$games = $stmt->fetchAll();

$pageTitle = 'Igre – moderacija';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= url('admin/moderation.php') ?>">&laquo; Moderacija</a></p>
<h1>Igre</h1>

<div class="admin-toolbar">
    <form method="get" class="search-form">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Naziv igre">
        <button type="submit" class="btn-secondary">Traži</button>
        <?php if ($q !== ''): ?>
            <a href="<?= url('admin/games.php') ?>">Poništi</a>
        <?php endif; ?>
    </form>
    <a class="btn" href="<?= url('admin/game_form.php') ?>">Dodaj igru</a>
</div>

<p class="meta">Pronađeno igara: <?= $total ?></p>

<?php if (!$games): ?>
    <div class="empty-state"><p>Nema rezultata.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Igra</th><th>Godina</th><th>U bibliotekama</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($games as $g): ?>
                <tr>
                    <td>
                        <a class="entry-title" href="<?= url('game.php?id=' . $g['id']) ?>">
                            <img class="entry-thumb" src="<?= e(cover_url($g['cover_path'])) ?>" alt="">
                            <?= e($g['title']) ?>
                        </a>
                    </td>
                    <td><?= e($g['release_year'] ?? '—') ?></td>
                    <td><?= $g['entry_count'] ?></td>
                    <td>
                        <div class="row-actions">
                            <a class="btn btn-secondary btn-small" href="<?= url('admin/game_form.php?id=' . $g['id']) ?>">Izmeni</a>
                            <form method="post" action="<?= url('admin/game_delete.php') ?>"
                                  data-confirm="Obrisati „<?= e($g['title']) ?>“? Biće obrisano i <?= $g['entry_count'] ?> unosa iz biblioteka korisnika.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $g['id'] ?>">
                                <button type="submit" class="btn-danger btn-small">Obriši</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php
    $pagePath    = 'admin/games.php';
    $pageFilters = array_filter(['q' => $q]);
    require __DIR__ . '/../includes/pagination.php';
    ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
