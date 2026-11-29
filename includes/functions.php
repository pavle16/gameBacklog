<?php
// Escape output (XSS protection)
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// ---------- Reading the URL (?key=value) safely ----------
// A visitor can send ?q[]=x, which PHP turns into an array. These helpers always return
// the expected type, so pages never crash (TypeError) or misread the value.

// Trimmed string; missing or array -> $default
function query_str(string $key, string $default = ''): string {
    $value = $_GET[$key] ?? null;
    return is_string($value) ? trim($value) : $default;
}

// Whole number >= 1 (ids, page numbers); missing, array, "abc", "1.5", "-3", "0" -> $default
function query_int(string $key, int $default = 0): int {
    $value = filter_var(query_str($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? $default : $value;
}

// Build a URL inside the project: url('login.php') -> /gameBacklog/login.php
function url(string $path = ''): string {
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never {
    header('Location: ' . url($path));
    exit;
}

// Link to one page of a list, keeping the active filters:
// page_url('catalog.php', ['genre' => 3], 2) -> /gameBacklog/catalog.php?genre=3&page=2
function page_url(string $path, array $filters, int $page): string {
    return url($path) . '?' . http_build_query($filters + ['page' => $page]);
}

// ---------- CSRF protection ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

// True when a POST was bigger than post_max_size (php.ini). PHP then throws the whole body away,
// so $_POST and $_FILES are empty – even the CSRF token is missing. Check this BEFORE verify_csrf().
function post_too_large(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST'
        && empty($_POST)
        && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

function verify_csrf(): void {
    if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Nevažeći CSRF token.');
    }
}

// ---------- Flash messages (shown once, after a redirect) ----------
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function get_flashes(): array {
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

// Refill a form field after a failed submit
function old(string $key): string {
    return e($_POST[$key] ?? '');
}

// ---------- Games ----------

// cover_path stores only the file name (e.g. "witcher3.jpg"); NULL means no cover
function cover_url(?string $coverPath): string {
    return $coverPath
        ? url('public/uploads/covers/' . $coverPath)
        : url('public/img/placeholder.svg');
}

// Folder on disk where uploaded covers are saved
const COVERS_DIR = __DIR__ . '/../public/uploads/covers';

// Delete a cover file from disk (if there is one). basename() keeps the path inside COVERS_DIR.
function delete_cover_file(?string $fileName): void {
    if ($fileName) {
        $path = COVERS_DIR . '/' . basename($fileName);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

// The 3 values of the users.role ENUM => Serbian label. The keys are also the whitelist of valid roles.
const USER_ROLES = [
    'user'      => 'Korisnik',
    'moderator' => 'Moderator',
    'admin'     => 'Administrator',
];

// The 4 values of the entries.status ENUM, in display order
const ENTRY_STATUSES = ['backlog', 'playing', 'completed', 'dropped'];

// Serbian label for an entries.status value
function status_label(string $status): string {
    $labels = [
        'backlog'   => 'Na listi',
        'playing'   => 'Igram',
        'completed' => 'Završeno',
        'dropped'   => 'Odustao',
    ];
    return $labels[$status] ?? $status;
}

// Tabs for a library list: ['all' => 'Sve', 'backlog' => 'Na listi', ...]
// Also works as a whitelist: isset($tabs[$value]) means the value is allowed.
function status_tabs(): array {
    $tabs = ['all' => 'Sve'];
    foreach (ENTRY_STATUSES as $s) {
        $tabs[$s] = status_label($s);
    }
    return $tabs;
}

// ---------- Small helpers ----------

// Empty form value -> NULL in the database (instead of saving '')
function empty_to_null(string $value): ?string {
    return $value === '' ? null : $value;
}

// "2026-03-15" or "2026-03-15 18:20:00" -> "15.03.2026"; NULL -> "—"
function format_date(?string $date): string {
    return $date ? date('d.m.Y', strtotime($date)) : '—';
}

// Show a friendly 404 page and stop
function not_found(string $message = 'Tražena stranica ne postoji.'): never {
    http_response_code(404);
    $pageTitle = 'Nije pronađeno';
    require __DIR__ . '/header.php';
    echo '<h1>Nije pronađeno</h1>';
    echo '<div class="empty-state"><p>' . e($message) . '</p>';
    echo '<a href="' . url('catalog.php') . '">Nazad na katalog</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}
