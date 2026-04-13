<?php
/**
 * SETUP SCRIPT — Run once to insert users with hashed passwords.
 * DELETE this file from server after running!
 *
 * URL: https://www.silverwebbuzz.com/swbbm/setup.php
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

$swbPassword    = 'Swb@1109';
$vihangPassword = 'Vihang@1109';

$swbHash    = password_hash($swbPassword, PASSWORD_BCRYPT);
$vihangHash = password_hash($vihangPassword, PASSWORD_BCRYPT);

// Check if users already exist
$existing = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

if ($existing > 0) {
    // Update passwords if users exist
    $pdo->prepare("UPDATE users SET password = ? WHERE username = 'swb'")->execute([$swbHash]);
    $pdo->prepare("UPDATE users SET password = ? WHERE username = 'vihang'")->execute([$vihangHash]);
    $action = 'updated';
} else {
    // Insert fresh
    $pdo->prepare("INSERT INTO users (name, username, password) VALUES (?, ?, ?)")
        ->execute(['Silverwebbuzz (Bhavik)', 'swb', $swbHash]);
    $pdo->prepare("INSERT INTO users (name, username, password) VALUES (?, ?, ?)")
        ->execute(['Vihang (Bird Morning)', 'vihang', $vihangHash]);
    $action = 'created';
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Setup</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:500px">
    <div class="card shadow">
        <div class="card-body text-center p-4">
            <h4 class="text-success mb-3">&#10003; Setup Complete</h4>
            <p>Users have been <strong><?= $action ?></strong> successfully.</p>
            <hr>
            <table class="table table-sm text-start">
                <thead><tr><th>Username</th><th>Password</th></tr></thead>
                <tbody>
                    <tr><td><strong>swb</strong></td><td><?= htmlspecialchars($swbPassword) ?></td></tr>
                    <tr><td><strong>vihang</strong></td><td><?= htmlspecialchars($vihangPassword) ?></td></tr>
                </tbody>
            </table>
            <div class="alert alert-danger mt-3 text-start small">
                <strong>&#9888; IMPORTANT:</strong> Delete <code>setup.php</code> from your server immediately after this step!
            </div>
            <a href="https://www.silverwebbuzz.com/swbbm/login.php" class="btn btn-dark mt-2 w-100">
                Go to Login &rarr;
            </a>
        </div>
    </div>
</div>
</body>
</html>
