</main>
<footer class="site-footer">
    <p>GameBacklog &copy; <?= date('Y') ?></p>
</footer>
<script src="<?= url('public/js/app.js') ?>"></script>
<?php foreach ($pageScripts ?? [] as $script): ?>
    <?php // a full https:// address (CDN) is used as it is, a project path goes through url() ?>
    <script src="<?= str_starts_with($script, 'https://') ? e($script) : url($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
