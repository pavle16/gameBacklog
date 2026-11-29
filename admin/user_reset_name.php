<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

// Changes data -> POST only, with a CSRF token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metoda nije dozvoljena.');
}
verify_csrf();

$me     = current_user();
$userId = (int) ($_POST['user_id'] ?? 0);

$stmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = ?');
$stmt->execute([$userId]);
$target = $stmt->fetch();

// ---------- 1. Server checks (the button is hidden in these cases, but a POST can be forged) ----------
if (!$target) {
    flash('error', 'Korisnik ne postoji.');
} elseif ($target['id'] === $me['id']) {
    flash('error', 'Ne možete resetovati sopstveno korisničko ime.');
} elseif ($target['role'] !== 'user') {
    flash('error', 'Može se resetovati samo ime običnog korisnika (ne moderatora ili administratora).');
} else {
    // ---------- 2. New name: "korisnik_" + 6 random lowercase letters/digits, e.g. korisnik_k3x9qa ----------
    $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    do {
        $newName = 'korisnik_';
        for ($i = 0; $i < 6; $i++) {
            $newName .= $chars[random_int(0, strlen($chars) - 1)];   // random_int = cryptographically secure
        }
        $check->execute([$newName]);
        $taken = $check->fetchColumn() > 0;
    } while ($taken || !preg_match(USERNAME_REGEX, $newName));       // taken (very unlikely) -> try again

    // AND role = 'user' repeats the check in the query itself
    $stmt = $pdo->prepare("UPDATE users SET username = ?, username_reset = 1 WHERE id = ? AND role = 'user'");
    $stmt->execute([$newName, $target['id']]);

    flash('success', "Korisničko ime '{$target['username']}' promenjeno u '$newName'.");
    $target['username'] = $newName;   // the profile redirect below must use the new name
}

// ---------- 3. Go back. The address is BUILT here from whitelisted values, never copied from the POST. ----------
// Copying a URL from the form (or the Referer header) would be an open redirect: a link on another site could
// send the moderator's browser here and then on to any website, e.g. a fake login page.
$return = post_str('return');

if ($return === 'profile' && $target) {
    redirect('profile.php?u=' . urlencode($target['username']));
}

// Default: the reviews page, keeping the tab and page number if they are valid
$tab  = in_array(post_str('tab'), ['visible', 'removed'], true) ? post_str('tab') : 'visible';
$page = filter_var(post_str('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
redirect('admin/reviews.php?' . http_build_query(['tab' => $tab, 'page' => $page]));
