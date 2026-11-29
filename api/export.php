<?php
require_once __DIR__ . '/../includes/init.php';
require_login();

// Only reads data, never changes it -> a normal GET link, no CSRF token needed.
// The user ID comes from the session, never from the URL, so nobody can export someone else's library.
$user = current_user();

$format = query_str('format');
if ($format !== 'csv' && $format !== 'json') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Nepoznat format. Dozvoljeno: ?format=csv ili ?format=json');
}

// ---------- The user's entries (including private notes – it is their own data) ----------
$stmt = $pdo->prepare("
    SELECT g.title, g.release_year,
           (SELECT GROUP_CONCAT(gr.name ORDER BY gr.name SEPARATOR ', ')
              FROM game_genres gg JOIN genres gr ON gr.id = gg.genre_id
             WHERE gg.game_id = g.id)                                    AS genres,
           (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ')
              FROM game_platforms gp JOIN platforms p ON p.id = gp.platform_id
             WHERE gp.game_id = g.id)                                    AS platforms,
           e.status, e.rating, e.review, e.notes,
           e.started_at, e.finished_at, e.hours, e.created_at
      FROM entries e
      JOIN games g ON g.id = e.game_id
     WHERE e.user_id = ?
     ORDER BY e.created_at DESC");
$stmt->execute([$user['id']]);
$entries = $stmt->fetchAll();

// gamebacklog-jovan-2026-11-29.csv (usernames only contain a-z, 0-9 and _, so the name is safe in a header)
$fileName = 'gamebacklog-' . $user['username'] . '-' . date('Y-m-d') . '.' . $format;

header('Content-Disposition: attachment; filename="' . $fileName . '"');   // download instead of showing it
header('Cache-Control: no-store');                                          // personal data – don't cache

// ---------- CSV ----------
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');

    $out = fopen('php://output', 'w');       // write straight into the HTTP response
    fwrite($out, "\xEF\xBB\xBF");            // UTF-8 BOM: tells Excel the file is UTF-8 (č, ć, š, ž)

    // ';' because Excel with Serbian regional settings expects it (',' is the decimal separator there).
    // The last argument '' turns off PHP's non-standard backslash escaping.
    fputcsv($out, ['Igra', 'Godina', 'Žanrovi', 'Platforme', 'Status', 'Ocena', 'Recenzija', 'Beleške',
                   'Početak', 'Završetak', 'Sati', 'Dodato'], ';', '"', '');

    foreach ($entries as $e) {
        fputcsv($out, [
            $e['title'],
            $e['release_year'],
            $e['genres'],
            $e['platforms'],
            status_label($e['status']),
            $e['rating'],
            $e['review'],
            $e['notes'],
            $e['started_at'],
            $e['finished_at'],
            str_replace('.', ',', $e['hours']),     // "12.5" -> "12,5", otherwise Serbian Excel reads it as a date
            $e['created_at'],
        ], ';', '"', '');
    }
    fclose($out);
    exit;
}

// ---------- JSON ----------
header('Content-Type: application/json; charset=UTF-8');

$data = [
    'export' => [
        'username'    => $user['username'],
        'exported_at' => date('c'),          // e.g. 2026-11-29T17:05:00+01:00
        'count'       => count($entries),
    ],
    'entries' => [],
];
foreach ($entries as $e) {
    $data['entries'][] = [
        'title'        => $e['title'],
        'release_year' => $e['release_year'],
        'genres'       => $e['genres'],
        'platforms'    => $e['platforms'],
        'status'       => status_label($e['status']),
        'rating'       => $e['rating'],
        'review'       => $e['review'],
        'notes'        => $e['notes'],
        'started_at'   => $e['started_at'],
        'finished_at'  => $e['finished_at'],
        'hours'        => (float) $e['hours'],   // DECIMAL arrives as a string "12.5" -> number 12.5
        'added_at'     => $e['created_at'],
    ];
}

// PRETTY_PRINT = readable with indentation; UNESCAPED_UNICODE = "Završeno" instead of "Zavr\u0161eno"
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
