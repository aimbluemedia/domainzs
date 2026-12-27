<?php
declare(strict_types=1);

/**
 * Consume an email-verification token: mark the account verified, then send
 * them into the members area.
 */

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

use Domainzs\Auth;
use Domainzs\Notifier;
use Domainzs\MailList;

ensure_email_verifications_table($pdo);
MailList::ensureColumns($pdo);

$token = (string)($_GET['token'] ?? '');
$ok    = false;

if ($token !== '') {
    $stmt = $pdo->prepare(
        'SELECT ev.id, ev.user_id, u.email, u.username
         FROM email_verifications ev JOIN users u ON u.id = ev.user_id
         WHERE ev.token_hash = ? AND ev.expires_at >= NOW() LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    if ($row = $stmt->fetch()) {
        $pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
            ->execute([(int)$row['user_id']]);
        $pdo->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([(int)$row['user_id']]);
        $ok = true;

        // If this is the logged-in user, flip their session flag now.
        if (Auth::check() && Auth::userId() === (int)$row['user_id']) {
            Auth::setVerified(true);
        }
        // Welcome email now that they're confirmed (best-effort).
        try { (new Notifier($config))->sendWelcome((string)$row['email'], (string)$row['username']); } catch (\Throwable $e) {}

        // Push the now-confirmed address onto the Kit list + apply the tag.
        // Swallowed on purpose — Kit being down must not block the account.
        try {
            MailList::subscribe($pdo, (int)$row['user_id'], (string)$row['email'], (string)$row['username']);
        } catch (\Throwable $e) {
            try { set_setting('kit_last_error', date('M j, g:ia') . ' — signup push failed: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
        }
    }
}

if ($ok && Auth::check()) {
    flash('success', 'Email verified — welcome to domainzs! 🎉');
    // New members go through the onboarding wizard first.
    redirect(Auth::isAdmin() ? '/superadmin/' : '/member/onboarding.php');
}

layout_header('Email verification', 'public');
?>
<div class="auth-wrap">
    <h1><?= $ok ? '✅ Email verified' : '⚠️ Link invalid or expired' ?></h1>
    <div class="card">
        <?php if ($ok): ?>
            <div class="flash flash-success">Your email is verified. You can log in now.</div>
            <p class="sub" style="text-align:center;margin-top:10px"><a href="/member/">Go to your dashboard</a></p>
        <?php else: ?>
            <p>This verification link is invalid or has expired (links last 7 days).</p>
            <p class="sub" style="text-align:center;margin-top:10px">
                <a href="/login.php">Log in</a> and we'll let you resend a fresh link.
            </p>
        <?php endif; ?>
    </div>
</div>
<?php
layout_footer();
