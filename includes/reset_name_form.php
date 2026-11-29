<?php
// "Resetuj ime" button for moderators/admins (admin/reviews.php, profile.php). Set before require:
//   $resetUser   – the user whose name is reset: ['id' => 5, 'username' => 'jovan']
//   $resetFields – where to go back: ['return' => 'profile'] or ['return' => 'reviews', 'tab' => ..., 'page' => ...]
// The page shows it only for regular users; admin/user_reset_name.php checks everything again.
?>
<form method="post" action="<?= url('admin/user_reset_name.php') ?>" class="inline"
      data-confirm="Resetovati korisničko ime „<?= e($resetUser['username']) ?>“?">
    <?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= $resetUser['id'] ?>">
    <?php foreach ($resetFields as $name => $value): ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e((string) $value) ?>">
    <?php endforeach; ?>
    <button type="submit" class="btn-secondary btn-small">Resetuj ime</button>
</form>
