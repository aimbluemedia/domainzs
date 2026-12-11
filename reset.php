<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

ensure_password_resets_table($pdo);

/** Look up a valid (unused, unexpired) reset row for a raw token. */
$findReset = function (string $token) use ($pdo): ?array {
    if ($token === '') {
        return null;
    }
    $stmt = $pdo->prepare(
        'SELECT pr.id, pr.user_id, u.username
         FROM password_resets pr JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.used = 0 AND pr.expires_at >= NOW()
         LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    return $row ?: null;
};

$token = (string)($_GET['token'] ?? '');
$error = null;
$valid = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $token    = (string)($_POST['token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm'] ?? '');
    $valid    = $findReset($token);

    if ($valid === null) {
        $error = 'This reset link is invalid or has expired. Request a new one.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Those passwords don\'t match.';
    } else {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$valid['user_id']]);
        // Invalidate every outstanding token for this user.
        $pdo->prepare('UPDATE password_resets SET used = 1 WHERE user_id = ?')->execute([(int)$valid['user_id']]);
        flash('success', 'Your password has been reset — log in with your new password.');
        redirect('/login.php');
    }
} else {
    $valid = $findReset($token);
    if ($valid === null) {
        $error = 'This reset link is invalid or has expired. Request a new one.';
    }
}

layout_header('Reset password', 'public');
?>
<div class="auth-wrap">
    <h1>Choose a new password</h1>
    <div class="card">
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($valid !== null): ?>
            <p class="sub" style="margin-top:0">Setting a new password for <strong><?= e((string)$valid['username']) ?></strong>.</p>
            <form method="post" class="stack">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label for="password">New password (8+ characters)</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" autofocus required>
                <label for="confirm">Confirm new password</label>
                <input id="confirm" name="confirm" type="password" autocomplete="new-password" minlength="8" required>
                <button class="btn btn-primary" style="width:100%;margin-top:18px" type="submit">Reset password</button>
            </form>
        <?php else: ?>
            <p class="sub" style="text-align:center;margin-top:8px"><a href="/forgot.php">Request a new reset link</a></p>
        <?php endif; ?>
    </div>
</div>
<?php
layout_footer();
