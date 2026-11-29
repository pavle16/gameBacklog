<?php
// One game card (catalog.php, index.php). Set $game before require – a row with:
//   id, title, release_year, cover_path, genre_names, avg_rating, rating_count
?>
<li class="game-card">
    <a href="<?= url('game.php?id=' . $game['id']) ?>" class="game-cover-link">
        <img class="game-cover" src="<?= e(cover_url($game['cover_path'])) ?>"
             alt="<?= e($game['title']) ?>" loading="lazy">
    </a>
    <h3><a href="<?= url('game.php?id=' . $game['id']) ?>"><?= e($game['title']) ?></a></h3>
    <p class="meta"><?= e($game['release_year'] ?? '—') ?></p>
    <?php if ($game['genre_names']): ?>
        <p class="meta"><?= e($game['genre_names']) ?></p>
    <?php endif; ?>
    <p class="rating">
        <?php if ($game['rating_count'] > 0): ?>
            ★ <?= e($game['avg_rating']) ?> <span class="meta">(<?= $game['rating_count'] ?>)</span>
        <?php else: ?>
            <span class="meta">Bez ocena</span>
        <?php endif; ?>
    </p>
</li>
