# GameBacklog – uni project (PHP + MariaDB, solo)

Course project: game library/backlog tracker. Plain PHP (no framework, no Composer),
MariaDB via XAMPP, HTML/CSS/vanilla JS. Chart.js from CDN for statistics only.
UI text is in Serbian (Latin script). Code, comments and variable names in English.

## Structure
- config/db.php – PDO ($pdo), loads config/config.local.php (gitignored)
- includes/init.php – every page starts with require_once of this (session, db, helpers, auth)
- includes/functions.php – e(), url(), redirect(), csrf_field(), verify_csrf(), flash(), old(),
  cover_url() (cover_path = file name in public/uploads/covers, NULL → placeholder), status_label(),
  USER_ROLES (role ENUM value => Serbian label; keys = whitelist of valid roles),
  USERNAME_REGEX (3–30 letters/digits/_; used by register, profile_edit and user_reset_name),
  ENTRY_STATUSES, status_tabs() (['all' => 'Sve', status => label...], also a whitelist for ?status=),
  empty_to_null(), format_date(), not_found() (404 page + exit),
  query_str($key, $default) / query_int($key, $default) – the only way pages read $_GET
  (arrays like ?q[]=x fall back to the default; query_int accepts whole numbers >= 1 only),
  post_str($key, $trim = true) – the only way to read TEXT fields from $_POST (array or missing -> '';
  pass false for passwords); ids use (int), checkboxes isset(); verify_csrf() also rejects a non-string token,
  page_url($path, $filters, $page), COVERS_DIR + delete_cover_file($fileName) (never deletes "seed-*" files),
  post_too_large() (POST over post_max_size arrives empty – check it BEFORE verify_csrf() on upload forms),
  MONTHS_SR, empty_months($n) (last $n months as ['2026-11' => 0, ...], oldest first – fill SQL results into it
  so charts have no gaps), month_label('2026-11') -> 'nov 2026', CHART_JS_URL (pinned Chart.js CDN version),
  excerpt($text, 150) – shortened text + "…" (mb_substr, so č/ć/š are never cut in half)
- includes/game_card.php – one catalog card (<li class="game-card">); set $game (id, title, release_year, cover_path,
  genre_names, avg_rating, rating_count) and require it inside <ul class="game-grid"> (catalog.php, index.php)
- includes/pagination.php – shared pagination links; set $page, $totalPages, $pagePath, $pageFilters, then require it
- includes/reset_name_form.php – "Resetuj ime" POST button; set $resetUser (id, username) and $resetFields
  (hidden fields for the way back: ['return' => 'profile'] or ['return' => 'reviews', 'tab' => ..., 'page' => ...])
- includes/footer.php loads public/js/app.js on every page (data-confirm="..." on a form = confirm() before submit);
  pages can set $pageScripts = [...] for extra scripts (project paths go through url(), https:// URLs are used as is)
- includes/auth.php – current_user(), is_logged_in(), has_role(), require_login(), require_role(), login_user()
- includes/header.php / footer.php – layout; pages set $pageTitle before including header.
  Nav for logged-in users: "Moja biblioteka", "Statistika" -> stats.php, username -> profile.php?u=<own username>,
  "Podešavanja" -> profile_edit.php. If current_user()['username_reset'] = 1, header shows a lasting notice
  (.flash-notice, not a flash) on every page until the user picks a new username.
- Root pages:
  - index.php – home page. Guest: hero ("Registruj se", "Pregledaj katalog") + 3 feature points. Logged in:
    "Zdravo, <username>" + library/playing/completed counts + "Trenutno igrate" (max 4 playing entries ->
    entry_form.php?id=). Everyone: "Najbolje ocenjene" (top 4, HAVING COUNT(rating) >= 2, same rule as admin stats),
    "Nedavno dodate u katalog" (4 newest by created_at DESC, id DESC – seed games share one created_at),
    "Najnovije recenzije" (3 latest with review_removed = 0, author linked only if is_public, text via excerpt())
  - register.php, login.php, logout.php (POST), profile_edit.php (settings;
    saving a DIFFERENT username sets username_reset = 0, saving only the email keeps it)
  - profile.php?u=username&status= – public profile, guests allowed. Privacy rule: if is_public = 0, only the
    owner and admins see it; everyone else gets username + "Ovaj profil je privatan." and nothing else is queried.
    Read-only library + reviews; NEVER select or show entries.notes except to their owner
    (entry_form.php and api/export.php)
    Moderators/admins see "Resetuj ime" on profiles of role 'user' (also on the private-profile view)
  - catalog.php (filters + pagination), game.php?id= (detail + reviews)
  - library.php?status= (own entries, tabs per status; export + "Statistika" buttons)
  - stats.php – "Moja statistika", require_login(), current user only: summary cards, per-status table,
    hours per genre (a game counts in each of its genres), bar chart of completed games per month (12 months)
  - entry_form.php?game_id= (add) / ?id= (edit own entry), entry_delete.php (POST, own entry only)
- admin/ – every page: require_once __DIR__ . '/../includes/init.php'; require_role('moderator', 'admin');
  (exception: users.php uses require_role('admin'))
  - moderation.php – dashboard (counts + links)
  - games.php – list, title search, pagination, delete forms (confirm shows how many entries cascade)
  - game_form.php (add) / ?id= (edit) – game + genre/platform links saved in ONE transaction;
    title must be unique (SELECT COUNT(*) ... WHERE title = ? AND id <> ?, case-insensitive by collation);
    cover upload: jpg/png/webp only (checked with finfo), max 2 MB, random file name, old file deleted
    after commit, "Ukloni omot" checkbox
  - game_delete.php – POST only; CASCADE removes entries + links; deletes the cover file
  - taxonomy.php – genres + platforms; hidden action add_/rename_/delete_genre|platform; table names
    only from the $types whitelist; names required, max 50, unique, valid UTF-8
  - reviews.php?tab=visible|removed – soft delete: sets review_removed 0/1, never deletes text
    (keeps updated_at unchanged); "Resetuj ime" next to authors with role 'user'
  - user_reset_name.php – POST only; resets an inappropriate username to korisnik_ + 6 random [a-z0-9]
    (random_int, must match USERNAME_REGEX, regenerated if taken), sets username_reset = 1.
    Server checks: target must exist, must not be yourself, role must be 'user' (also in the UPDATE's WHERE).
    Redirect is BUILT from whitelisted POST values (return=profile|reviews, tab whitelist, page int) –
    never redirect to a URL taken from POST or Referer (open redirect)
  - users.php?q=&role=&page= – ADMIN ONLY (require_role('admin')): user list, search, role filter, pagination,
    role change per row (POST + CSRF). Server checks: role must be a USER_ROLES key; no changing your own role
    (form hidden on own row + server check); last admin can never be demoted; redirect keeps the filters.
    Role changes apply on the user's next request because current_user() reads the role from the DB.
  - stats.php – "Statistika sistema" (moderator + admin): totals, users per role, line chart of registrations
    per month (12 months), top 10 most added, top 10 best rated (HAVING COUNT(rating) >= 2),
    reviews per week for 8 weeks (YEARWEEK(created_at, 1) = PHP date('oW'), weeks start on Monday)
- Charts: Chart.js from CHART_JS_URL + public/js/charts.js, loaded ONLY on the two stats pages via $pageScripts.
  At most one chart per page; data goes into <canvas data-chart="<?= e(json_encode($chart)) ?>">
  as {type, label, labels, values} – no API endpoint, no fetch()
- api/
  - export.php?format=csv|json – require_login(); exports ONLY the logged-in user's entries (user_id from the
    session, never from the URL), including their private notes. GET link, no CSRF (read-only).
    Bad/missing format -> 400 text/plain. Download name gamebacklog-<username>-<YYYY-MM-DD>.<ext>.
    CSV: UTF-8 BOM, ';' delimiter, Serbian headers, hours with decimal comma (for Serbian Excel).
    JSON: {"export": {username, exported_at, count}, "entries": [...]}, PRETTY_PRINT + UNESCAPED_UNICODE.
    Buttons "Izvezi CSV" / "Izvezi JSON" on library.php (shown when the library is not empty)
- public/css/style.css – all styles
- public/js/app.js – every page: data-confirm forms; public/js/entry_form.js – show/hide fields by status (UX only)
- public/img/placeholder.svg – cover when cover_path is NULL; public/uploads/covers/ – uploaded covers
  (.gitignore ignores the FILES covers/*, then re-includes .gitkeep and seed-* – a re-include only works when
  the folder itself is not ignored). seed-<id>-<slug>.jpg = committed seed covers from RAWG (600x400 crops).
  All cover frames in style.css use aspect-ratio: 3 / 2 to match (placeholder.svg is 600x400 too),
  set by the UPDATE statements at the end of seed.sql; game_form/game_delete only clear cover_path for them.
  Footer credit "Podaci i slike: RAWG" (https://rawg.io) is required by the RAWG terms.
- tools/fetch_seed_covers.php – one-time developer tool, NOT part of the app: CLI only (PHP_SAPI check, 404 in a
  browser); needs $config['rawg_key']; for games with cover_path NULL: RAWG search (page_size=1) ->
  background_image with "crop/600/400/" after "/media/" -> saves seed-<id>-<slug>.jpg, sets cover_path,
  prints a log line per game + UPDATE lines for seed.sql. Check "<- RAWG name" lines by hand
  (God of War matched the 2005 game; replaced manually with RAWG "god-of-war-2")
- sql/schema.sql, sql/seed.sql – schema + test data (all test users: password123)
- docs/vodic-kroz-kod.html – study guide for the defense (Serbian, print to PDF with Ctrl+P);
  update it when pages, queries or helpers change. docs/er-diagram.png – ER diagram

## Database
users(id, username, email, password_hash, role ENUM user/moderator/admin, is_public,
      username_reset TINYINT(1) DEFAULT 0 (1 = moderator reset the name), created_at)
games(id, title, release_year, description, cover_path, created_at)
genres(id, name), platforms(id, name), game_genres(game_id, genre_id), game_platforms(game_id, platform_id)
entries(id, user_id, game_id, status ENUM backlog/playing/completed/dropped, rating 1-10 NULL,
        review, review_removed, notes, started_at, finished_at, hours, created_at, updated_at)
        UNIQUE(user_id, game_id)

## Rules (always follow)
- PDO prepared statements for every query with user input – never concatenate input into SQL
- Escape every output of user data with e()
- Every POST form includes csrf_field(); every POST handler calls verify_csrf() first (before reading any field)
- Read $_GET only via query_str()/query_int() and POST text fields only via post_str()
- Protected pages call require_login() or require_role(...) at the top
- Check ownership: users can only modify their own entries/profile
- Pattern: process POST at top of file -> on success flash() + redirect() (PRG); on error re-render form with old() values
- Admins can do everything moderators can: use require_role('moderator', 'admin')
- Keep it simple and readable – I must be able to explain every line at the project defense
- Don't change schema.sql without telling me; give me ALTER statements if needed
- Reuse the existing CSS classes in public/css/style.css; add new ones there, no inline styles