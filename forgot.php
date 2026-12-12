<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

use Domainzs\Auth;
use Domainzs\Notifier;

if (Auth::check()) {
    redirect(Auth::isAdmin() ? '/superadmin/' : '/member/');
}

ensure_password_resets_table($pdo);

$done  = false;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = trim((string)($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'That email address doesn\'t look right.';
    } else {
        // Look up an active account for this email.
        $stmt = $pdo->prepare('SELECT id, username, email FROM users WHERE email = ? AND status = "active" LIMIT 1');
        $stmt->execute([$email]);
        if ($u = $stmt->fetch()) {
            // Clear this user's old tokens and any expired ones.
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? OR expires_at < NOW()')->execute([(int)$u['id']]);
            $token = bin2hex(random_bytes(32));
            // Expiry is computed by MySQL (NOW()), the same clock reset.php checks
            // against — avoids a PHP/MySQL timezone mismatch expiring it instantly.
            $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 1 HOUR)')
                ->execute([(int)$u['id'], hash('sha256', $token)]);
            $resetUrl = app_base_url($config) . '/reset.php?token=' . $token;
            try {
                (new Notifier($config))->sendPasswordReset((string)$u['email'], (string)$u['username'], $resetUrl);
            } catch (\Throwable $e) {
                // never reveal delivery details here
            }
        }
        // Always show the same message — don't reveal whether the email exists.
        $done = true;
    }
}

layout_header('Forgot password', 'public');
?>
<div class="auth-wrap">
    <h1>Reset your password</h1>
    <div class="card">
        <?php if ($done): ?>
            <div class="flash flash-success">If an account exists for that email, we've sent a reset link.
            Check your inbox (and spam) — the link expires in 1 hour.</div>
            <p class="sub" style="text-align:center;margin-top:16px"><a href="/login.php">Back to log in</a></p>
        <?php else: ?>
            <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <p class="sub" style="margin-top:0">Enter your account email and we'll send you a link to set a new password.</p>
            <form method="post" class="stack">
                <?= csrf_field() ?>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="<?= e((string)($_POST['email'] ?? '')) ?>" autocomplete="email" autofocus required>
                <button class="btn btn-primary" style="width:100%;margin-top:18px" type="submit">Send reset link</button>
            </form>
            <p class="sub" style="text-align:center;margin-top:16px">Remembered it? <a href="/login.php">Log in</a></p>
        <?php endif; ?>
    </div>
</div>
<?php
layout_footer();
