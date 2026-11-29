<?php
// Pagination links. The page sets these before including this file:
//   $page        – current page number
//   $totalPages  – number of pages
//   $pagePath    – list page, e.g. 'catalog.php' or 'admin/games.php'
//   $pageFilters – active filters to keep in every link, e.g. ['q' => 'zelda']
if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Stranice">
        <?php if ($page > 1): ?>
            <a href="<?= e(page_url($pagePath, $pageFilters, $page - 1)) ?>">&laquo; Prethodna</a>
        <?php endif; ?>

        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <?php if ($p === $page): ?>
                <span class="current" aria-current="page"><?= $p ?></span>
            <?php else: ?>
                <a href="<?= e(page_url($pagePath, $pageFilters, $p)) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
            <a href="<?= e(page_url($pagePath, $pageFilters, $page + 1)) ?>">Sledeća &raquo;</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
