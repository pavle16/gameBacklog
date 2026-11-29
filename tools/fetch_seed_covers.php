<?php
// One-time DEVELOPER tool (not part of the app): downloads covers from the RAWG API for games without one.
// Run from the project folder:   php tools/fetch_seed_covers.php
// Needs 'rawg_key' in config/config.local.php (free key from https://rawg.io/apidocs).

// A browser must never be able to run this (it writes files and changes the database)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/db.php';          // gives $config and $pdo (no session, no HTML layout)
require __DIR__ . '/../includes/functions.php'; // COVERS_DIR

$key = $config['rawg_key'] ?? '';
if ($key === '') {
    exit("Missing 'rawg_key' in config/config.local.php\n");
}

// GET a URL with curl. Returns the body, or null on any error (network error, HTTP status other than 200).
function http_get(string $url): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,     // return the body instead of printing it
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_USERAGENT      => 'GameBacklog student project',
    ]);
    $body   = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($body !== false && $status === 200) ? $body : null;
}

// "The Witcher 3: Wild Hunt" -> "the-witcher-3-wild-hunt"
function slugify(string $title): string {
    $slug = strtolower($title);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);   // everything except a-z and 0-9 becomes "-"
    return trim(substr($slug, 0, 40), '-');              // short file names, no "-" at the ends
}

$games = $pdo->query('SELECT id, title FROM games WHERE cover_path IS NULL ORDER BY id')->fetchAll();
echo count($games) . " games without a cover\n\n";

$updates  = [];   // SQL lines for seed.sql
$problems = [];   // games to fix by hand
$finfo    = new finfo(FILEINFO_MIME_TYPE);
$save     = $pdo->prepare('UPDATE games SET cover_path = ? WHERE id = ?');

foreach ($games as $game) {
    $label = "#{$game['id']} {$game['title']}";

    // 1. Search RAWG – the first result is usually the right game (checked by comparing names below)
    $json = http_get('https://api.rawg.io/api/games?' . http_build_query([
        'key'       => $key,
        'search'    => $game['title'],
        'page_size' => 1,
    ]));
    $result = $json !== null ? (json_decode($json, true)['results'][0] ?? null) : null;

    if ($json === null) {
        echo "SEARCH FAILED  $label\n";
        $problems[] = "$label (search failed)";
        continue;
    }
    if (!$result || empty($result['background_image'])) {
        echo "NOT FOUND      $label\n";
        $problems[] = "$label (not found)";
        continue;
    }

    // 2. Smaller image: RAWG resizes when "crop/600/400/" is inserted after "/media/" (~50–100 KB instead of MBs)
    $imageUrl = preg_replace('#/media/#', '/media/crop/600/400/', $result['background_image'], 1);
    $image    = http_get($imageUrl);
    if ($image === null) {
        echo "DOWNLOAD FAILED $label\n";
        $problems[] = "$label (download failed)";
        continue;
    }
    if ($finfo->buffer($image) !== 'image/jpeg') {
        echo "NOT A JPEG     $label\n";
        $problems[] = "$label (not a JPEG)";
        continue;
    }

    // 3. Save the file and remember it in the database
    $fileName = 'seed-' . $game['id'] . '-' . slugify($game['title']) . '.jpg';
    file_put_contents(COVERS_DIR . '/' . $fileName, $image);
    $save->execute([$fileName, $game['id']]);
    $updates[] = "UPDATE games SET cover_path = '$fileName' WHERE id = {$game['id']};";

    // A different name means RAWG may have returned another game (e.g. a sequel) – worth a look
    $check = strcasecmp($result['name'], $game['title']) === 0 ? '' : "   <- RAWG name: {$result['name']}";
    if ($check !== '') {
        $problems[] = "$label (check: RAWG returned \"{$result['name']}\")";
    }
    printf("FOUND          %-40s %3d KB%s\n", $label, strlen($image) / 1024, $check);

    usleep(250000);   // 0.25 s pause – be polite to the free API
}

echo "\n-- Paste into the end of sql/seed.sql:\n";
echo implode("\n", $updates), "\n";

if ($problems) {
    echo "\nCheck by hand:\n- " . implode("\n- ", $problems) . "\n";
}
