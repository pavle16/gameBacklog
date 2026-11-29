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
  ENTRY_STATUSES, status_tabs() (['all' => 'Sve', status => label...], also a whitelist for ?status=),
  empty_to_null(), format_date(), not_found() (404 page + exit),
  query_str($key, $default) / query_int($key, $default) – the only way pages read $_GET
  (arrays like ?q[]=x fall back to the default; query_int accepts whole numbers >= 1 only),
  page_url($path, $filters, $page), COVERS_DIR + delete_cover_file($fileName),
  post_too_large() (POST over post_max_size arrives empty – check it BEFORE verify_csrf() on upload forms)
- includes/pagination.php – shared pagination links; set $page, $totalPages, $pagePath, $pageFilters, then require it
- includes/footer.php loads public/js/app.js on every page (data-confirm="..." on a form = confirm() before submit);
  pages can set $pageScripts = [...] for extra scripts
- includes/auth.php – current_user(), is_logged_in(), has_role(), require_login(), require_role(), login_user()
- includes/header.php / footer.php – layout; pages set $pageTitle before including header.
  Nav for logged-in users: username -> profile.php?u=<own username>, "Podešavanja" -> profile_edit.php
- Root pages:
  - index.php, register.php, login.php, logout.php (POST), profile_edit.php (settings)
  - profile.php?u=username&status= – public profile, guests allowed. Privacy rule: if is_public = 0, only the
    owner and admins see it; everyone else gets username + "Ovaj profil je privatan." and nothing else is queried.
    Read-only library + reviews; NEVER select or show entries.notes outside entry_form.php
  - catalog.php (filters + pagination), game.php?id= (detail + reviews)
  - library.php?status= (own entries, tabs per status)
  - entry_form.php?game_id= (add) / ?id= (edit own entry), entry_delete.php (POST, own entry only)
- admin/ – every page: require_once __DIR__ . '/../includes/init.php'; require_role('moderator', 'admin');
  (exception: users.php uses require_role('admin'))
  - moderation.php – dashboard (counts + links)
  - games.php – list, title search, pagination, delete forms (confirm shows how many entries cascade)
  - game_form.php (add) / ?id= (edit) – game + genre/platform links saved in ONE transaction;
    cover upload: jpg/png/webp only (checked with finfo), max 2 MB, random file name, old file deleted
    after commit, "Ukloni omot" checkbox
  - game_delete.php – POST only; CASCADE removes entries + links; deletes the cover file
  - taxonomy.php – genres + platforms; hidden action add_/rename_/delete_genre|platform; table names
    only from the $types whitelist; names required, max 50, unique, valid UTF-8
  - reviews.php?tab=visible|removed – soft delete: sets review_removed 0/1, never deletes text
    (keeps updated_at unchanged)
  - users.php?q=&role=&page= – ADMIN ONLY (require_role('admin')): user list, search, role filter, pagination,
    role change per row (POST + CSRF). Server checks: role must be a USER_ROLES key; no changing your own role
    (form hidden on own row + server check); last admin can never be demoted; redirect keeps the filters.
    Role changes apply on the user's next request because current_user() reads the role from the DB.
- api/ – JSON endpoints (stats, export) – not built yet
- public/css/style.css – all styles
- public/js/app.js – every page: data-confirm forms; public/js/entry_form.js – show/hide fields by status (UX only)
- public/img/placeholder.svg – cover when cover_path is NULL; public/uploads/covers/ – uploaded covers
  (contents gitignored, only .gitkeep is committed so the folder exists after a clone)
- sql/schema.sql, sql/seed.sql – schema + test data (all test users: password123)
- docs/vodic-kroz-kod.html – study guide for the defense (Serbian, print to PDF with Ctrl+P);
  update it when pages, queries or helpers change. docs/er-diagram.png – ER diagram

## Database
users(id, username, email, password_hash, role ENUM user/moderator/admin, is_public, created_at)
games(id, title, release_year, description, cover_path, created_at)
genres(id, name), platforms(id, name), game_genres(game_id, genre_id), game_platforms(game_id, platform_id)
entries(id, user_id, game_id, status ENUM backlog/playing/completed/dropped, rating 1-10 NULL,
        review, review_removed, notes, started_at, finished_at, hours, created_at, updated_at)
        UNIQUE(user_id, game_id)

## Rules (always follow)
- PDO prepared statements for every query with user input – never concatenate input into SQL
- Escape every output of user data with e()
- Every POST form includes csrf_field(); every POST handler calls verify_csrf() first
- Protected pages call require_login() or require_role(...) at the top
- Check ownership: users can only modify their own entries/profile
- Pattern: process POST at top of file -> on success flash() + redirect() (PRG); on error re-render form with old() values
- Admins can do everything moderators can: use require_role('moderator', 'admin')
- Keep it simple and readable – I must be able to explain every line at the project defense
- Don't change schema.sql without telling me; give me ALTER statements if needed
- Reuse the existing CSS classes in public/css/style.css; add new ones there, no inline styles