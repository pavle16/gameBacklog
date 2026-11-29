<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$user = current_user();

// ---------- 1. Games per status (also gives total, completed and backlog) ----------
$stmt = $pdo->prepare('SELECT status, COUNT(*) FROM entries WHERE user_id = ? GROUP BY status');
$stmt->execute([$user['id']]);
$counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);           // e.g. ['backlog' => 2, 'completed' => 3]

$total     = array_sum($counts);
$completed = $counts['completed'] ?? 0;
$backlog   = $counts['backlog'] ?? 0;

// ---------- 2. Total hours and average rating ----------
// AVG skips NULL ratings; COALESCE turns "no rows" (NULL) into 0 hours
$stmt = $pdo->prepare('SELECT COALESCE(SUM(hours), 0) AS hours, ROUND(AVG(rating), 1) AS avg_rating
                         FROM entries WHERE user_id = ?');
$stmt->execute([$user['id']]);
$summary = $stmt->fetch();

// Backlog : completed – never divide by zero
if ($completed > 0) {
    $ratio = number_format($backlog / $completed, 1, ',', '');        // 0.666 -> "0,7"
} else {
    $ratio = '—';
}

// ---------- 3. Hours per genre ----------
// A game with 2 genres adds its hours to BOTH genres (one row per game–genre pair)
$stmt = $pdo->prepare('SELECT gr.name, SUM(e.hours) AS hours, COUNT(*) AS games
                         FROM entries e
                         JOIN game_genres gg ON gg.game_id = e.game_id
                         JOIN genres gr ON gr.id = gg.genre_id
                        WHERE e.user_id = ?
                        GROUP BY gr.id, gr.name
                       HAVING SUM(e.hours) > 0
                        ORDER BY hours DESC, gr.name ASC');
$stmt->execute([$user['id']]);
$genreHours = $stmt->fetchAll();

// ---------- 4. Chart: completed games per month, last 12 months ----------
$months    = empty_months(12);                                   // ['2025-12' => 0, ..., '2026-11' => 0]
$firstDay  = array_key_first($months) . '-01';                   // '2025-12-01'

$stmt = $pdo->prepare("SELECT DATE_FORMAT(finished_at, '%Y-%m') AS ym, COUNT(*)
                         FROM entries
                        WHERE user_id = ? AND status = 'completed' AND finished_at >= ?
                        GROUP BY ym");
$stmt->execute([$user['id'], $firstDay]);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $ym => $n) {
    if (isset($months[$ym])) {
        $months[$ym] = $n;                                        // the rest stay 0
    }
}

$chart = [
    'type'   => 'bar',
    'label'  => 'Završene igre',
    'labels' => array_map('month_label', array_keys($months)),  // ['dec 2025', ..., 'nov 2026']
    'values' => array_values($months),
];

$pageTitle = 'Moja statistika';
if ($total > 0) {
    $pageScripts = [CHART_JS_URL, 'public/js/charts.js'];       // Chart.js only on statistics pages
}
require __DIR__ . '/includes/header.php';
?>
<h1>Moja statistika</h1>

<?php if ($total === 0): ?>
    <div class="empty-state">
        <p>Još nema podataka za statistiku.</p>
        <a href="<?= url('catalog.php') ?>">Dodajte prve igre iz kataloga</a>
    </div>
<?php else: ?>
    <ul class="profile-stats">
        <li><strong><?= $total ?></strong> <span class="meta">igara</span></li>
        <li><strong><?= e($summary['hours']) ?></strong> <span class="meta">sati</span></li>
        <li><strong><?= $summary['avg_rating'] !== null ? e($summary['avg_rating']) : '—' ?></strong> <span class="meta">prosečna ocena</span></li>
        <li><strong><?= $completed ?></strong> <span class="meta">završeno</span></li>
        <li><strong><?= $backlog ?></strong> <span class="meta">na listi</span></li>
        <li><strong><?= $ratio ?></strong> <span class="meta">na listi po završenoj</span></li>
    </ul>

    <section class="profile-section">
        <h2>Završene igre po mesecima</h2>
        <div class="chart-box">
            <canvas data-chart="<?= e(json_encode($chart)) ?>" role="img"
                    aria-label="Broj završenih igara po mesecima u poslednjih 12 meseci"></canvas>
        </div>
    </section>

    <div class="stats-columns">
        <section>
            <h2>Po statusu</h2>
            <table>
                <thead><tr><th>Status</th><th class="num">Igara</th></tr></thead>
                <tbody>
                <?php foreach (ENTRY_STATUSES as $s): ?>
                    <tr>
                        <td><span class="status status-<?= $s ?>"><?= e(status_label($s)) ?></span></td>
                        <td class="num"><?= $counts[$s] ?? 0 ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section>
            <h2>Sati po žanru</h2>
            <?php if (!$genreHours): ?>
                <p class="meta">Još nema odigranih sati.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>Žanr</th><th class="num">Igara</th><th class="num">Sati</th></tr></thead>
                    <tbody>
                    <?php foreach ($genreHours as $g): ?>
                        <tr>
                            <td><?= e($g['name']) ?></td>
                            <td class="num"><?= $g['games'] ?></td>
                            <td class="num"><?= e($g['hours']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="meta">Igra sa više žanrova računa se u svakom od njih.</p>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
