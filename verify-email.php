<?php
declare(strict_types=1);

/**
 * "Verify your email" gate. requireMember() sends unverified members here.
 * Lets them resend the verification link; already-verified users (and admins)
 * are bounced to their dashboard.
 */

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

use Domainzs\Auth;

Auth::requireMember(); // logged-in check only — this page is excluded from the gate

if (Auth::isAdmin() || Auth::isVerified()) {
    redirect(Auth::isAdmin() ? '/superadmin/' : '/member/');
}

$resent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'resend') {
        send_email_verification($pdo, $config, Auth::userId(), Auth::email(), Auth::username());
        $resent = true;
    }
}

layout_header('Verify your email', 'public');
?>
<div class="auth-wrap">
    <h1>📧 Verify your email</h1>
    <div class="card">
        <?php if ($resent): ?>
            <div class="flash flash-success">Sent! Check <strong><?= e(Auth::email()) ?></strong> for a new verification link.</div>
        <?php endif; ?>
        <p>You're almost in. We sent a verification link to <strong><?= e(Auth::email()) ?></strong>.
        Click it to activate your account and unlock the drop board.</p>
        <p class="sub">Didn't get it? Check your spam folder, or resend below. The link is valid for 7 days.</p>
        <form method="post" class="stack" style="margin-top:10px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resend">
            <button class="btn btn-primary" style="width:100%" type="submit">Resend verification email</button>
        </form>
        <p class="sub" style="text-align:center;margin-top:16px"><a href="/logout.php">Log out</a></p>
    </div>
</div>
<?php
layout_footer();
