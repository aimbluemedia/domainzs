<?php
declare(strict_types=1);

/**
 * Admin login — a dedicated entry point for the /superadmin area.
 * requireAdmin() sends unauthenticated/non-admin visitors here.
 */

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;

$next = isset($_GET['next']) ? (string)$_GET['next'] : '/superadmin/';
// Only honour same-site, admin-area redirects.
if ($next === '' || !str_starts_with($next, '/superadmin')) {
    $next = '/superadmin/';
}

if (Auth::isAdmin()) {
    redirect($next);
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $login = trim((string)($_POST['login'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');
    if (Auth::attempt($pdo, $login, $pass)) {
        if (Auth::isAdmin()) {
            redirect($next);
        }
        // Valid account, but not an admin — don't leave them half-logged-in here.
        Auth::logout();
        $error = 'That account isn\'t an admin. Use the member login instead.';
    } else {
        $error = 'Invalid login or password.';
    }
    usleep(400000);
}

layout_header('Admin login', 'public');
?>
<div class="auth-wrap">
    <h1>🔑 Admin login</h1>
    <div class="card">
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if (Auth::check() && !Auth::isAdmin()): ?>
            <div class="flash flash-info">You're signed in as a member. Enter admin credentials below, or go to your
            <a href="/member/">member dashboard</a>.</div>
        <?php endif; ?>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <label for="login">Admin username or email</label>
            <input id="login" name="login" autocomplete="username" autofocus required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="btn btn-primary" style="width:100%;margin-top:18px" type="submit">Log in to admin</button>
        </form>
        <p class="sub" style="text-align:center;margin-top:16px"><a href="/forgot.php">Forgot your password?</a></p>
    </div>
</div>
<?php
layout_footer();
