<?php
require_once __DIR__ . '/includes/init.php';

$user = current_user();      // null for guests

// ---------- 1. Logged-in user: own numbers + games being played now ----------
$counts  = [];
$playing = [];
if ($user) {
    $stmt = $pdo->prepare('SELECT status, COUNT(*) FROM entries WHERE user_id = ? GROUP BY status');
    $stmt->execute([$user['id']]);
    $counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);        // e.g. ['playing' => 2, 'completed' => 3]

    $stmt = $pdo->prepare("SELECT e.id, e.status, e.started_at, e.hours, g.title, g.cover_path
                             FROM entries e
                             JOIN games g ON g.id = e.game_id
                            WHERE e.user_id = ? AND e.status = 'playing'
                            ORDER BY e.updated_at DESC
                            LIMIT 4");
    $stmt->execute([$user['id']]);
    $playing = $stmt->fetchAll();
}

// The two game lists below return the columns includes/game_card.php needs (same as catalog.php)

// ---------- 2. Best rated: same rule as admin/stats.php (at least 2 ratings) ----------
// JOIN + GROUP BY: one row per game; HAVING filters the groups after counting
$topRated = $pdo->query("SELECT g.id, g.title, g.release_year, g.cover_path,
                                (SELECT GROUP_CONCAT(gr.name ORDER BY gr.name SEPARATOR ', ')
                                   FROM game_genres gg JOIN genres gr ON gr.id = gg.genre_id
                                  WHERE gg.game_id = g.id) AS genre_names,
                                ROUND(AVG(e.rating), 1) AS avg_rating,
                                COUNT(e.rating)         AS rating_count
                           FROM games g
                           JOIN entries e ON e.game_id = g.id
                          GROUP BY g.id, g.title, g.release_year, g.cover_path
                         HAVING COUNT(e.rating) >= 2
                          ORDER BY avg_rating DESC, rating_count DESC, g.title ASC
                          LIMIT 4")->fetchAll();

// ---------- 3. Newest games in the catalog ----------
// id DESC breaks ties: games imported together have the same created_at
$newest = $pdo->query("SELECT g.id, g.title, g.release_year, g.cover_path,
                              (SELECT GROUP_CONCAT(gr.name ORDER BY gr.name SEPARATOR ', ')
                                 FROM game_genres gg JOIN genres gr ON gr.id = gg.genre_id
                                WHERE gg.game_id = g.id) AS genre_names,
                              (SELECT ROUND(AVG(e.rating), 1) FROM entries e WHERE e.game_id = g.id) AS avg_rating,
                              (SELECT COUNT(e.rating)         FROM entries e WHERE e.game_id = g.id) AS rating_count
                         FROM games g
                        ORDER BY g.created_at DESC, g.id DESC
                        LIMIT 4")->fetchAll();

// ---------- 4. Latest visible reviews (same rule as game.php: review_removed = 0) ----------
$reviews = $pdo->query('SELECT e.rating, e.review, e.created_at,
                               g.id AS game_id, g.title, u.username, u.is_public
                          FROM entries e
                          JOIN games g ON g.id = e.game_id
                          JOIN users u ON u.id = e.user_id
                         WHERE e.review IS NOT NULL
                           AND e.review_removed = 0
                         ORDER BY e.created_at DESC
                         LIMIT 3')->fetchAll();

$pageTitle = 'Početna';
require __DIR__ . '/includes/header.php';
?>

<?php if ($user): ?>
    <!-- ===== Logged-in user ===== -->
    <section class="profile-section">
        <h1>Zdravo, <?= e($user['username']) ?></h1>
        <ul class="profile-stats">
            <li><strong><?= array_sum($counts) ?></strong> <span class="meta">igara u biblioteci</span></li>
            <li><strong><?= $counts['playing'] ?? 0 ?></strong> <span class="meta">trenutno igrate</span></li>
            <li><strong><?= $counts['completed'] ?? 0 ?></strong> <span class="meta">završeno</span></li>
        </ul>
    </section>

    <section class="profile-section">
        <h2>Trenutno igrate</h2>
        <?php if (!$playing): ?>
            <div class="empty-state">
                <p>Trenutno ne igrate nijednu igru.</p>
                <a href="<?= url('catalog.php') ?>">Pronađite igru u katalogu</a>
            </div>
        <?php else: ?>
            <ul class="playing-list">
                <?php foreach ($playing as $p): ?>
                    <li>
                        <a class="entry-title" href="<?= url('entry_form.php?id=' . $p['id']) ?>">
                            <img class="entry-thumb" src="<?= e(cover_url($p['cover_path'])) ?>" alt="">
                            <?= e($p['title']) ?>
                        </a>
                        <p class="meta">
                            <span class="status status-<?= e($p['status']) ?>"><?= e(status_label($p['status'])) ?></span>
                            od <?= format_date($p['started_at']) ?>
                            <?php if ((float) $p['hours'] > 0): ?> · <?= e($p['hours']) ?> h<?php endif; ?>
                        </p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

<?php else: ?>
    <!-- ===== Guest ===== -->
    <section class="hero">
        <h1>GameBacklog</h1>
        <p class="hero-text">Pratite igre koje igrate, završavate i planirate – sve na jednom mestu.</p>
        <p class="hero-actions">
            <a class="btn" href="<?= url('register.php') ?>">Registruj se</a>
            <a class="btn btn-secondary" href="<?= url('catalog.php') ?>">Pregledaj katalog</a>
        </p>
    </section>

    <ul class="feature-list">
        <li>
            <h3>Vaša biblioteka</h3>
            <p>Dodajte igre i pratite status: na listi, igram, završeno ili odustao.</p>
        </li>
        <li>
            <h3>Recenzije</h3>
            <p>Ocenite igre od 1 do 10 i napišite šta mislite o njima.</p>
        </li>
        <li>
            <h3>Statistika</h3>
            <p>Pogledajte koliko ste sati odigrali, po žanrovima i po mesecima.</p>
        </li>
    </ul>
<?php endif; ?>

<!-- ===== Everyone ===== -->
<section class="profile-section">
    <div class="section-head">
        <h2>Najbolje ocenjene</h2>
        <a href="<?= url('catalog.php?sort=rating') ?>">Sve &raquo;</a>
    </div>
    <?php if (!$topRated): ?>
        <p class="meta">Nijedna igra još nema bar 2 ocene.</p>
    <?php else: ?>
        <ul class="game-grid">
            <?php foreach ($topRated as $game): ?>
                <?php require __DIR__ . '/includes/game_card.php'; ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="profile-section">
    <div class="section-head">
        <h2>Nedavno dodate u katalog</h2>
        <a href="<?= url('catalog.php') ?>">Katalog &raquo;</a>
    </div>
    <ul class="game-grid">
        <?php foreach ($newest as $game): ?>
            <?php require __DIR__ . '/includes/game_card.php'; ?>
        <?php endforeach; ?>
    </ul>
</section>

<section class="reviews">
    <h2>Najnovije recenzije</h2>
    <?php if (!$reviews): ?>
        <p class="meta">Još nema recenzija.</p>
    <?php endif; ?>
    <?php foreach ($reviews as $r): ?>
        <article class="review">
            <header class="review-header">
                <a href="<?= url('game.php?id=' . $r['game_id']) ?>"><strong><?= e($r['title']) ?></strong></a>
                <?php if ($r['is_public']): ?>
                    <a href="<?= url('profile.php?u=' . urlencode($r['username'])) ?>"><?= e($r['username']) ?></a>
                <?php else: ?>
                    <span><?= e($r['username']) ?></span>
                <?php endif; ?>
                <?php if ($r['rating'] !== null): ?>
                    <span class="rating">★ <?= $r['rating'] ?>/10</span>
                <?php endif; ?>
                <time datetime="<?= e(date('Y-m-d', strtotime($r['created_at']))) ?>"><?= format_date($r['created_at']) ?></time>
            </header>
            <p><?= e(excerpt($r['review'])) ?></p>
        </article>
    <?php endforeach; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
