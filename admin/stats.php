<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

// ---------- 1. Users per role ----------
$roleCounts = $pdo->query('SELECT role, COUNT(*) FROM users GROUP BY role')
                  ->fetchAll(PDO::FETCH_KEY_PAIR);          // ['admin' => 1, 'moderator' => 1, 'user' => 4]
$userTotal  = array_sum($roleCounts);

// ---------- 2. Other totals (one query, one subquery per number) ----------
$totals = $pdo->query('SELECT
        (SELECT COUNT(*) FROM games)   AS games,
        (SELECT COUNT(*) FROM entries) AS entries,
        (SELECT COUNT(*) FROM entries WHERE review IS NOT NULL AND review_removed = 0) AS reviews_visible,
        (SELECT COUNT(*) FROM entries WHERE review IS NOT NULL AND review_removed = 1) AS reviews_removed
    ')->fetch();

// ---------- 3. Chart: new registrations per month, last 12 months ----------
$months = empty_months(12);
$stmt = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*)
                         FROM users
                        WHERE created_at >= ?
                        GROUP BY ym");
$stmt->execute([array_key_first($months) . '-01']);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $ym => $n) {
    if (isset($months[$ym])) {
        $months[$ym] = $n;
    }
}
$chart = [
    'type'   => 'line',
    'label'  => 'Nove registracije',
    'labels' => array_map('month_label', array_keys($months)),
    'values' => array_values($months),
];

// ---------- 4. Top 10 most added games ----------
// GROUP BY game: one row per game, COUNT(*) = how many libraries it is in
$mostAdded = $pdo->query('SELECT g.id, g.title, COUNT(*) AS entry_count
                            FROM entries e
                            JOIN games g ON g.id = e.game_id
                           GROUP BY g.id, g.title
                           ORDER BY entry_count DESC, g.title ASC
                           LIMIT 10')->fetchAll();

// ---------- 5. Top 10 best rated (at least 2 ratings) ----------
// WHERE filters rows BEFORE grouping, HAVING filters groups AFTER – "at least 2 ratings" is about the group
$bestRated = $pdo->query('SELECT g.id, g.title, ROUND(AVG(e.rating), 1) AS avg_rating, COUNT(e.rating) AS rating_count
                            FROM entries e
                            JOIN games g ON g.id = e.game_id
                           GROUP BY g.id, g.title
                          HAVING COUNT(e.rating) >= 2
                           ORDER BY avg_rating DESC, rating_count DESC, g.title ASC
                           LIMIT 10')->fetchAll();

// ---------- 6. Reviews per week, last 8 weeks ----------
// Weeks start on Monday. PHP's date('oW') gives the same number as MariaDB's YEARWEEK(date, 1), e.g. 202648.
$weeks  = [];                                                    // [202641 => ['start' => '05.10.2026', 'count' => 0], ...]
$monday = strtotime('monday this week');
for ($i = 7; $i >= 0; $i--) {
    $start = strtotime("-$i weeks", $monday);
    $weeks[(int) date('oW', $start)] = ['start' => date('d.m.Y', $start), 'count' => 0];
}
// There is no separate "review date" column – the entry's created_at is used (same as game.php)
$stmt = $pdo->prepare('SELECT YEARWEEK(created_at, 1) AS yw, COUNT(*)
                         FROM entries
                        WHERE review IS NOT NULL AND created_at >= ?
                        GROUP BY yw');
$stmt->execute([date('Y-m-d', strtotime('-7 weeks', $monday))]);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $yw => $n) {
    if (isset($weeks[$yw])) {
        $weeks[$yw]['count'] = $n;
    }
}

$pageTitle   = 'Statistika sistema';
$pageScripts = [CHART_JS_URL, 'public/js/charts.js'];
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= url('admin/moderation.php') ?>">&laquo; Moderacija</a></p>
<h1>Statistika sistema</h1>

<ul class="profile-stats">
    <li>
        <strong><?= $userTotal ?></strong> <span class="meta">korisnika</span>
        <small><?php foreach (USER_ROLES as $role => $label): ?><?= e($label) ?>: <?= $roleCounts[$role] ?? 0 ?><br><?php endforeach; ?></small>
    </li>
    <li><strong><?= $totals['games'] ?></strong> <span class="meta">igara</span></li>
    <li><strong><?= $totals['entries'] ?></strong> <span class="meta">unosa u bibliotekama</span></li>
    <li><strong><?= $totals['reviews_visible'] ?></strong> <span class="meta">vidljivih recenzija</span></li>
    <li><strong><?= $totals['reviews_removed'] ?></strong> <span class="meta">uklonjenih recenzija</span></li>
</ul>

<section class="profile-section">
    <h2>Nove registracije po mesecima</h2>
    <div class="chart-box">
        <canvas data-chart="<?= e(json_encode($chart)) ?>" role="img"
                aria-label="Broj novih korisnika po mesecima u poslednjih 12 meseci"></canvas>
    </div>
</section>

<div class="stats-columns">
    <section>
        <h2>Najčešće dodavane</h2>
        <table>
            <thead><tr><th>Igra</th><th class="num">U bibliotekama</th></tr></thead>
            <tbody>
            <?php foreach ($mostAdded as $g): ?>
                <tr>
                    <td><a href="<?= url('game.php?id=' . $g['id']) ?>"><?= e($g['title']) ?></a></td>
                    <td class="num"><?= $g['entry_count'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section>
        <h2>Najbolje ocenjene</h2>
        <?php if (!$bestRated): ?>
            <p class="meta">Nijedna igra još nema bar 2 ocene.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Igra</th><th class="num">Prosek</th><th class="num">Ocena</th></tr></thead>
                <tbody>
                <?php foreach ($bestRated as $g): ?>
                    <tr>
                        <td><a href="<?= url('game.php?id=' . $g['id']) ?>"><?= e($g['title']) ?></a></td>
                        <td class="num">★ <?= e($g['avg_rating']) ?></td>
                        <td class="num"><?= $g['rating_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p class="meta">Samo igre sa najmanje 2 ocene.</p>
    </section>
</div>

<section class="profile-section">
    <h2>Recenzije po nedeljama</h2>
    <table class="table-narrow">
        <thead><tr><th>Nedelja od</th><th class="num">Recenzija</th></tr></thead>
        <tbody>
        <?php foreach ($weeks as $w): ?>
            <tr><td><?= $w['start'] ?></td><td class="num"><?= $w['count'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
