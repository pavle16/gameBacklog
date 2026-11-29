<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

const MAX_COVER_SIZE = 2 * 1024 * 1024;                  // 2 MB in bytes
const COVER_TYPES = [                                    // real file type (from finfo) => extension we save
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Selected checkbox IDs from the form, keeping only IDs that really exist in $allowedIds
function posted_ids(string $key, array $allowedIds): array {
    $posted = $_POST[$key] ?? [];
    if (!is_array($posted)) {
        return [];
    }
    $posted = array_map('intval', $posted);
    return array_values(array_intersect($allowedIds, $posted));
}

// ---------- 1. Add or edit? ----------
$id   = query_int('id');      // 0 = add a new game
$game = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT id, title, release_year, description, cover_path FROM games WHERE id = ?');
    $stmt->execute([$id]);
    $game = $stmt->fetch();
    if (!$game) {
        not_found('Igra ne postoji.');
    }
}
$isEdit = $game !== null;

// All genres and platforms for the checkboxes
$genres      = $pdo->query('SELECT id, name FROM genres ORDER BY name')->fetchAll();
$platforms   = $pdo->query('SELECT id, name FROM platforms ORDER BY name')->fetchAll();
$genreIds    = array_column($genres, 'id');       // e.g. [3, 1, 7, ...]
$platformIds = array_column($platforms, 'id');

// A too-big upload arrives as an EMPTY POST, so it is treated like a GET (saved/default values) + an error
$tooLarge = post_too_large();
$isPost   = $_SERVER['REQUEST_METHOD'] === 'POST' && !$tooLarge;

// ---------- 2. Current form values ----------
if ($isPost) {
    $values = [
        'title'        => post_str('title'),
        'release_year' => post_str('release_year'),
        'description'  => post_str('description'),
    ];
    $selectedGenres    = posted_ids('genres', $genreIds);
    $selectedPlatforms = posted_ids('platforms', $platformIds);
} elseif ($isEdit) {
    $values = [
        'title'        => $game['title'],
        'release_year' => (string) ($game['release_year'] ?? ''),
        'description'  => (string) ($game['description'] ?? ''),
    ];
    $stmt = $pdo->prepare('SELECT genre_id FROM game_genres WHERE game_id = ?');
    $stmt->execute([$game['id']]);
    $selectedGenres = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $pdo->prepare('SELECT platform_id FROM game_platforms WHERE game_id = ?');
    $stmt->execute([$game['id']]);
    $selectedPlatforms = $stmt->fetchAll(PDO::FETCH_COLUMN);
} else {
    $values = ['title' => '', 'release_year' => '', 'description' => ''];
    $selectedGenres    = [];
    $selectedPlatforms = [];
}

// ---------- 3. Validate and save ----------
$errors = [];

if ($tooLarge) {
    // Nothing is saved here, so skipping the CSRF check is safe – there is no token to check anyway
    $errors[] = 'Fajl je prevelik (maksimalno 2 MB).';
} elseif ($isPost) {
    verify_csrf();

    $maxYear = (int) date('Y') + 1;

    if ($values['title'] === '') {
        $errors[] = 'Naziv je obavezan.';
    } elseif (mb_strlen($values['title']) > 200) {
        $errors[] = 'Naziv može imati najviše 200 karaktera.';
    } else {
        // No duplicates in the catalog. The collation ignores case ("hades" = "Hades").
        // On edit, the game's own row is skipped (id <> ?), so saving without renaming still works.
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM games WHERE title = ? AND id <> ?');
        $stmt->execute([$values['title'], $isEdit ? $game['id'] : 0]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'Igra „' . $values['title'] . '“ već postoji u katalogu.';
        }
    }
    if ($values['release_year'] !== '') {
        $year = filter_var($values['release_year'], FILTER_VALIDATE_INT);
        if ($year === false || $year < 1970 || $year > $maxYear) {
            $errors[] = "Godina mora biti između 1970 i $maxYear.";
        }
    }

    // ----- Cover upload (optional) -----
    $file     = $_FILES['cover'] ?? null;
    $coverExt = null;                     // set only when a valid image was uploaded
    if ($file !== null && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['size'] > MAX_COVER_SIZE) {
            $errors[] = 'Omot može imati najviše 2 MB.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Otpremanje omota nije uspelo, pokušajte ponovo.';
        } else {
            // finfo reads the first bytes of the file itself – the name and the browser's "type" can be faked
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);
            if (!isset(COVER_TYPES[$mime])) {
                $errors[] = 'Omot mora biti slika u formatu JPG, PNG ili WEBP.';
            } else {
                $coverExt = COVER_TYPES[$mime];
            }
        }
    }

    // Save the new file only after everything else is valid, so failed forms leave no files behind
    $newCover = null;
    if (!$errors && $coverExt !== null) {
        $newCover = bin2hex(random_bytes(16)) . '.' . $coverExt;     // e.g. "3f9a...c1.jpg"
        if (!move_uploaded_file($file['tmp_name'], COVERS_DIR . '/' . $newCover)) {
            $errors[] = 'Omot nije moguće sačuvati na serveru.';
            $newCover = null;
        }
    }

    if (!$errors) {
        // Which cover does the game get? New upload > "Ukloni omot" > keep the old one
        $oldCover = $isEdit ? $game['cover_path'] : null;
        if ($newCover !== null) {
            $coverPath = $newCover;
        } elseif (isset($_POST['remove_cover'])) {
            $coverPath = null;
        } else {
            $coverPath = $oldCover;
        }

        $data = [
            $values['title'],
            $values['release_year'] === '' ? null : (int) $values['release_year'],
            empty_to_null($values['description']),
            $coverPath,
        ];

        // The game row and its genre/platform links are saved together: all or nothing
        $pdo->beginTransaction();
        try {
            if ($isEdit) {
                $gameId = $game['id'];
                $stmt = $pdo->prepare('UPDATE games SET title = ?, release_year = ?, description = ?, cover_path = ?
                                        WHERE id = ?');
                $stmt->execute([...$data, $gameId]);

                // Replace the links: remove the old ones, the selected ones are inserted below
                $pdo->prepare('DELETE FROM game_genres WHERE game_id = ?')->execute([$gameId]);
                $pdo->prepare('DELETE FROM game_platforms WHERE game_id = ?')->execute([$gameId]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO games (title, release_year, description, cover_path)
                                       VALUES (?, ?, ?, ?)');
                $stmt->execute($data);
                $gameId = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare('INSERT INTO game_genres (game_id, genre_id) VALUES (?, ?)');
            foreach ($selectedGenres as $genreId) {
                $stmt->execute([$gameId, $genreId]);
            }
            $stmt = $pdo->prepare('INSERT INTO game_platforms (game_id, platform_id) VALUES (?, ?)');
            foreach ($selectedPlatforms as $platformId) {
                $stmt->execute([$gameId, $platformId]);
            }

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();                  // undo every query since beginTransaction()
            delete_cover_file($newCover);      // the new file is not used by any game
            throw $e;                          // show the error (it is a bug, not a user mistake)
        }

        // Only after a successful commit: remove the old file if it was replaced or removed
        // (delete_cover_file() skips "seed-..." files – they belong to the repo, only cover_path is cleared)
        if ($oldCover !== null && $oldCover !== $coverPath) {
            delete_cover_file($oldCover);
        }

        flash('success', $isEdit ? 'Igra je sačuvana.' : 'Igra je dodata.');
        redirect('admin/games.php');
    }
}

$pageTitle = $isEdit ? 'Izmena igre: ' . $game['title'] : 'Nova igra';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= url('admin/games.php') ?>">&laquo; Igre</a></p>
<h1><?= $isEdit ? 'Izmena igre' : 'Nova igra' ?></h1>

<?php if ($errors): ?>
    <div class="flash flash-error">
        <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
        <?php if (!empty($_FILES['cover']['name'])): ?>
            <p>Ako ste izabrali sliku, izaberite je ponovo.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- enctype="multipart/form-data" is required for file uploads -->
<form method="post" enctype="multipart/form-data" class="form form-wide">
    <?= csrf_field() ?>

    <label>Naziv
        <input name="title" value="<?= e($values['title']) ?>" required maxlength="200">
    </label>

    <label>Godina izlaska <small>(opciono)</small>
        <input type="number" name="release_year" value="<?= e($values['release_year']) ?>"
               min="1970" max="<?= (int) date('Y') + 1 ?>">
    </label>

    <label>Opis
        <textarea name="description"><?= e($values['description']) ?></textarea>
    </label>

    <fieldset class="checkbox-group">
        <legend>Žanrovi</legend>
        <?php foreach ($genres as $g): ?>
            <label class="checkbox-label">
                <input type="checkbox" name="genres[]" value="<?= $g['id'] ?>"
                       <?= in_array($g['id'], $selectedGenres) ? 'checked' : '' ?>>
                <?= e($g['name']) ?>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <fieldset class="checkbox-group">
        <legend>Platforme</legend>
        <?php foreach ($platforms as $p): ?>
            <label class="checkbox-label">
                <input type="checkbox" name="platforms[]" value="<?= $p['id'] ?>"
                       <?= in_array($p['id'], $selectedPlatforms) ? 'checked' : '' ?>>
                <?= e($p['name']) ?>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <label>Omot <small>(JPG, PNG ili WEBP, najviše 2 MB)</small>
        <input type="file" name="cover" accept="image/jpeg,image/png,image/webp">
    </label>

    <?php if ($isEdit && $game['cover_path']): ?>
        <div class="cover-current">
            <img src="<?= e(cover_url($game['cover_path'])) ?>" alt="Trenutni omot">
            <label class="checkbox-label">
                <input type="checkbox" name="remove_cover" value="1"> Ukloni omot
            </label>
        </div>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit"><?= $isEdit ? 'Sačuvaj izmene' : 'Dodaj igru' ?></button>
        <a href="<?= url('admin/games.php') ?>">Odustani</a>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
