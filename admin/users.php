<?php
require_once __DIR__ . '/../includes/init.php';
require_role('admin');                 // admins only – moderators get 403

$perPage = 20;
$me      = current_user();

// ---------- 1. Filters from the URL ----------
$q    = query_str('q');
$role = query_str('role');
if (!isset(USER_ROLES[$role])) {
    $role = '';                        // unknown or empty -> all roles
}
$page = query_int('page', 1);

// Active filters: used for pagination links AND for the redirect after a role change
$filters = array_filter(['q' => $q, 'role' => $role]);

// ---------- 2. POST: change one user's role ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $userId  = (int) ($_POST['id'] ?? 0);
    $newRole = post_str('role');

    $stmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('error', 'Korisnik ne postoji.');
    } elseif (!isset(USER_ROLES[$newRole])) {
        flash('error', 'Nepoznata uloga.');
    } elseif ($target['id'] === $me['id']) {
        // The form is hidden on your own row, but a forged POST could still send it
        flash('error', 'Ne možete promeniti sopstvenu ulogu.');
    } elseif ($target['role'] === $newRole) {
        flash('success', "Uloga korisnika {$target['username']} je već " . USER_ROLES[$newRole] . '.');
    } else {
        // Never leave the site without an admin: count admins before demoting one
        $admins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

        if ($target['role'] === 'admin' && $admins <= 1) {
            flash('error', 'Poslednji administrator ne može biti uklonjen.');
        } else {
            $stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
            $stmt->execute([$newRole, $target['id']]);
            flash('success', "Uloga korisnika {$target['username']} promenjena: "
                . USER_ROLES[$target['role']] . ' → ' . USER_ROLES[$newRole]);
        }
    }

    // Back to the same list (the form posts to the current URL, so ?q=, ?role=, ?page= are still there)
    redirect('admin/users.php?' . http_build_query($filters + ['page' => $page]));
}

// ---------- 3. WHERE from the filters (same approach as catalog.php) ----------
$where  = [];
$params = [];
if ($q !== '') {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(u.username LIKE ? OR u.email LIKE ?)';
    $params[] = $like;
    $params[] = $like;
}
if ($role !== '') {
    $where[]  = 'u.role = ?';
    $params[] = $role;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$totalPages = max(1, (int) ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT u.id, u.username, u.email, u.role, u.is_public, u.created_at,
                              (SELECT COUNT(*) FROM entries e WHERE e.user_id = u.id) AS entry_count
                         FROM users u
                         $whereSql
                        ORDER BY u.username ASC
                        LIMIT ? OFFSET ?");
$stmt->execute([...$params, $perPage, $offset]);
$users = $stmt->fetchAll();

$pageTitle = 'Administracija korisnika';
require __DIR__ . '/../includes/header.php';
?>
<h1>Korisnici</h1>

<div class="admin-toolbar">
<form method="get" class="search-form">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Korisničko ime ili e-mail">
    <select name="role">
        <option value="">Sve uloge</option>
        <?php foreach (USER_ROLES as $value => $label): ?>
            <option value="<?= $value ?>" <?= $value === $role ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-secondary">Traži</button>
    <?php if ($filters): ?>
        <a href="<?= url('admin/users.php') ?>">Poništi</a>
    <?php endif; ?>
</form>
</div>

<p class="meta">Pronađeno korisnika: <?= $total ?></p>

<?php if (!$users): ?>
    <div class="empty-state"><p>Nema rezultata.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Korisnik</th><th>E-mail</th><th>Registrovan</th><th>Profil</th><th>Igara</th><th>Uloga</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><a href="<?= url('profile.php?u=' . urlencode($u['username'])) ?>"><?= e($u['username']) ?></a></td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= format_date($u['created_at']) ?></td>
                    <td><?= $u['is_public'] ? 'Javni' : 'Privatni' ?></td>
                    <td><?= $u['entry_count'] ?></td>
                    <td>
                        <?php if ($u['id'] === $me['id']): ?>
                            <?= e(USER_ROLES[$u['role']]) ?> <small>(vi)</small>
                        <?php else: ?>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <select name="role">
                                    <?php foreach (USER_ROLES as $value => $label): ?>
                                        <option value="<?= $value ?>" <?= $value === $u['role'] ? 'selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn-small">Sačuvaj</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php
    $pagePath    = 'admin/users.php';
    $pageFilters = $filters;
    require __DIR__ . '/../includes/pagination.php';
    ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
