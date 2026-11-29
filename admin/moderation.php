<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

// All counts in one query: each (SELECT COUNT(*) ...) is a separate subquery
$stats = $pdo->query('SELECT
        (SELECT COUNT(*) FROM games)     AS games,
        (SELECT COUNT(*) FROM genres)    AS genres,
        (SELECT COUNT(*) FROM platforms) AS platforms,
        (SELECT COUNT(*) FROM entries WHERE review IS NOT NULL AND review_removed = 0) AS reviews_visible,
        (SELECT COUNT(*) FROM entries WHERE review IS NOT NULL AND review_removed = 1) AS reviews_removed
    ')->fetch();

$pageTitle = 'Moderacija';
require __DIR__ . '/../includes/header.php';
?>
<h1>Moderacija</h1>

<ul class="dash-grid">
    <li>
        <a class="dash-card" href="<?= url('admin/games.php') ?>">
            <strong><?= $stats['games'] ?></strong> Igre
        </a>
    </li>
    <li>
        <a class="dash-card" href="<?= url('admin/taxonomy.php#genres') ?>">
            <strong><?= $stats['genres'] ?></strong> Žanrovi
        </a>
    </li>
    <li>
        <a class="dash-card" href="<?= url('admin/taxonomy.php#platforms') ?>">
            <strong><?= $stats['platforms'] ?></strong> Platforme
        </a>
    </li>
    <li>
        <a class="dash-card" href="<?= url('admin/reviews.php') ?>">
            <strong><?= $stats['reviews_visible'] ?></strong> Vidljive recenzije
        </a>
    </li>
    <li>
        <a class="dash-card" href="<?= url('admin/reviews.php?tab=removed') ?>">
            <strong><?= $stats['reviews_removed'] ?></strong> Uklonjene recenzije
        </a>
    </li>
</ul>

<p class="export-actions">
    <a class="btn" href="<?= url('admin/game_form.php') ?>">Dodaj igru</a>
    <a class="btn btn-secondary" href="<?= url('admin/stats.php') ?>">Statistika sistema</a>
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
