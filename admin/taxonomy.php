<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

// Genres and platforms work exactly the same way, so one description is used for both sections.
// Table names come ONLY from this array (a whitelist) – never from the form.
$types = [
    'genre' => [
        'table'  => 'genres',          // the list itself
        'link'   => 'game_genres',     // which games use it
        'column' => 'genre_id',
        'title'  => 'Žanrovi',
        'name'   => 'žanr',
        'anchor' => 'genres',
    ],
    'platform' => [
        'table'  => 'platforms',
        'link'   => 'game_platforms',
        'column' => 'platform_id',
        'title'  => 'Platforme',
        'name'   => 'platforma',
        'anchor' => 'platforms',
    ],
];

$errors  = ['genre' => [], 'platform' => []];
$newName = ['genre' => '', 'platform' => ''];     // refills the "add" field after an error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // "add_genre" -> operation "add", type "genre"
    $parts = explode('_', $_POST['action'] ?? '', 2);
    $op    = $parts[0];
    $type  = $parts[1] ?? '';

    if (isset($types[$type]) && in_array($op, ['add', 'rename', 'delete'], true)) {
        $t    = $types[$type];
        $id   = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');

        // ----- add / rename: validate the name -----
        if ($op === 'add' || $op === 'rename') {
            if ($name === '') {
                $errors[$type][] = 'Naziv je obavezan.';
            } elseif (!mb_check_encoding($name, 'UTF-8')) {
                // broken bytes would match nothing in the SELECT below, but become "?" on INSERT
                $errors[$type][] = 'Naziv sadrži neispravne znakove.';
            } elseif (mb_strlen($name) > 50) {
                $errors[$type][] = 'Naziv može imati najviše 50 karaktera.';
            } else {
                // Unique name (the column is UNIQUE too). On rename, ignore the row being renamed.
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$t['table']} WHERE name = ? AND id <> ?");
                $stmt->execute([$name, $id]);
                if ($stmt->fetchColumn() > 0) {
                    $errors[$type][] = "Naziv „{$name}“ već postoji.";
                }
            }
            if ($op === 'add') {
                $newName[$type] = $name;
            }
        }

        if (!$errors[$type]) {
            if ($op === 'add') {
                $stmt = $pdo->prepare("INSERT INTO {$t['table']} (name) VALUES (?)");
                $stmt->execute([$name]);
                flash('success', "Dodat {$t['name']}: {$name}.");
            } elseif ($op === 'rename') {
                $stmt = $pdo->prepare("UPDATE {$t['table']} SET name = ? WHERE id = ?");
                $stmt->execute([$name, $id]);
                flash('success', 'Naziv je promenjen.');
            } else {
                // ON DELETE CASCADE removes the links in game_genres / game_platforms; the games stay
                $stmt = $pdo->prepare("DELETE FROM {$t['table']} WHERE id = ?");
                $stmt->execute([$id]);
                flash('success', 'Obrisano.');
            }
            redirect('admin/taxonomy.php#' . $t['anchor']);
        }
    }
}

// ---------- Lists with "how many games use it" ----------
$lists = [];
foreach ($types as $type => $t) {
    $lists[$type] = $pdo->query("SELECT x.id, x.name,
                                        (SELECT COUNT(*) FROM {$t['link']} l WHERE l.{$t['column']} = x.id) AS game_count
                                   FROM {$t['table']} x
                                  ORDER BY x.name")->fetchAll();
}

$pageTitle = 'Žanrovi i platforme';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= url('admin/moderation.php') ?>">&laquo; Moderacija</a></p>
<h1>Žanrovi i platforme</h1>

<?php foreach ($types as $type => $t): ?>
    <section class="profile-section" id="<?= $t['anchor'] ?>">
        <h2><?= $t['title'] ?></h2>

        <?php if ($errors[$type]): ?>
            <div class="flash flash-error">
                <ul><?php foreach ($errors[$type] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_<?= $type ?>">
            <input name="name" value="<?= e($newName[$type]) ?>" required maxlength="50" placeholder="Novi <?= $t['name'] ?>">
            <button type="submit">Dodaj</button>
        </form>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Naziv</th><th>Igara</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($lists[$type] as $row): ?>
                    <tr>
                        <td>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="rename_<?= $type ?>">
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <input name="name" value="<?= e($row['name']) ?>" required maxlength="50">
                                <button type="submit" class="btn-secondary btn-small">Preimenuj</button>
                            </form>
                        </td>
                        <td><?= $row['game_count'] ?></td>
                        <td>
                            <form method="post"
                                  data-confirm="Obrisati „<?= e($row['name']) ?>“? Koristi ga <?= $row['game_count'] ?> igara – veze će biti uklonjene, igre ostaju.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_<?= $type ?>">
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <button type="submit" class="btn-danger btn-small">Obriši</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
