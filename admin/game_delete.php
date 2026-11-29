<?php
require_once __DIR__ . '/../includes/init.php';
require_role('moderator', 'admin');

// Deleting changes data -> POST only, with a CSRF token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metoda nije dozvoljena.');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);

// Read the title and cover first – after DELETE the row is gone
$stmt = $pdo->prepare('SELECT title, cover_path FROM games WHERE id = ?');
$stmt->execute([$id]);
$game = $stmt->fetch();

if (!$game) {
    flash('error', 'Igra nije pronađena.');
    redirect('admin/games.php');
}

// ON DELETE CASCADE also removes its entries, game_genres and game_platforms rows
$stmt = $pdo->prepare('DELETE FROM games WHERE id = ?');
$stmt->execute([$id]);

delete_cover_file($game['cover_path']);

flash('success', '„' . $game['title'] . '“ je obrisana.');
redirect('admin/games.php');
