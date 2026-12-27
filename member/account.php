<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;
use Domainzs\Prefs;

Auth::requireMember();
Auth::refresh($pdo);

$stmt = $pdo->prepare(
    'SELECT u.*, p.name AS plan_name, p.price_cents, p.bill_interval
     FROM users u LEFT JOIN plans p ON p.id = u.sub_plan_id WHERE u.id = ?'
);
$stmt->execute([Auth::userId()]);
$user  = $stmt->fetch();
$plans = $pdo->query('SELECT * FROM plans WHERE is_active = 1 AND price_cents > 0 ORDER BY sort')->fetchAll();
$isPro = Auth::isPro();
$prefs = Prefs::get($pdo, Auth::userId());

$EMAILS = [
    'daily_report' => ['Daily morning domain report', 'The full morning recap of the day\'s best drops · daily'],
    'high_score'   => ['Daily high-score opportunities', 'Just the standouts (score 75+) · daily'],
    'personalized' => ['Personalized recommendations', 'Domains matched to your interests · daily'],
    'keyword'      => ['Custom keyword alerts', 'Matches for your saved keywords · as they drop (Pro)'],
    'none'         => ['Dashboard only — no emails', 'Opt out of all email · never'],
];

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? 'password');

    if ($action === 'email_prefs') {
        $chosen = array_values(array_intersect(array_keys($EMAILS), (array)($_POST['email_prefs'] ?? [])));
        // "Dashboard only" is exclusive.
        if (in_array('none', $chosen, true)) { $chosen = ['none']; }
        Prefs::set($pdo, Auth::userId(), ['email_prefs' => $chosen]);
        // Sync Kit list membership with the choice (best-effort; records locally even if Kit is down).
        try {
            \Domainzs\MailList::ensureColumns($pdo);
            $em = (string)$user['email']; $un = (string)$user['username'];
            $st = \Domainzs\MailList::status($pdo, Auth::userId());
            if (in_array('none', $chosen, true)) {
                \Domainzs\MailList::pause($pdo, Auth::userId(), $em);
            } elseif (!$st['optout']) {
                $st['synced']
                    ? \Domainzs\MailList::resume($pdo, Auth::userId(), $em)
                    : \Domainzs\MailList::subscribe($pdo, Auth::userId(), $em, $un);
            }
        } catch (\Throwable $e) { /* never block the save */ }
        flash('success', 'Email preferences saved.');
        redirect('/member/account.php');
    }

    if ($action === 'email_unsub') {
        try {
            \Domainzs\MailList::ensureColumns($pdo);
            \Domainzs\MailList::unsubscribe($pdo, Auth::userId(), (string)$user['email']);
        } catch (\Throwable $e) { /* best effort */ }
        Prefs::set($pdo, Auth::userId(), ['email_prefs' => ['none']]);
        flash('success', 'You have been unsubscribed from all emails.');
        redirect('/member/account.php');
    }

    // Change password (default).
    $current = (string)($_POST['current'] ?? '');
    $new     = (string)($_POST['new'] ?? '');
    if (!password_verify($current, $user['password_hash'])) {
        $error = 'Current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $error = 'New password must be at least 8 characters.';
    } else {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), Auth::userId()]);
        flash('success', 'Password updated.');
        redirect('/member/account.php');
    }
}

layout_header('Account', 'member');
?>
<h1>Account</h1>
<p class="sub">Signed in as <strong><?= e($user['username']) ?></strong> · <?= e($user['email']) ?></p>

<div class="cards-2">
    <div class="panel">
        <h2 style="margin-top:0">Your plan</h2>
        <?php if ($isPro): ?>
            <p><span class="badge-st st-free">PRO</span> &nbsp;<strong><?= e($user['plan_name'] ?? 'Pro') ?></strong>
            <?php if ($user['sub_expires_at']): ?> · renews/expires <?= e(substr($user['sub_expires_at'], 0, 10)) ?><?php endif; ?></p>
            <p class="sub">You have the full drop board, favorites, and every rated name.</p>
        <?php else: ?>
            <p><span class="badge-st st-taken">FREE</span> &nbsp;Top 3 drops per day.</p>
            <?php foreach ($plans as $p): ?>
            <div class="upgrade-row">
                <div>
                    <strong><?= e($p['name']) ?></strong> — <?= money_cents((int)$p['price_cents']) ?>/<?= e($p['bill_interval']) ?>
                    <div class="sub" style="margin:0"><?= e($p['blurb']) ?></div>
                </div>
            </div>
            <?php endforeach; ?>
            <p class="sub" style="margin-top:14px"><?= e(setting('upgrade_note', 'To upgrade: reply to your welcome email or contact the site owner — your account is activated the same day.')) ?></p>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">Change password</h2>
        <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <label for="current">Current password</label>
            <input id="current" name="current" type="password" autocomplete="current-password" required>
            <label for="new">New password (8+ characters)</label>
            <input id="new" name="new" type="password" autocomplete="new-password" minlength="8" required>
            <button class="btn btn-primary" style="margin-top:14px" type="submit">Update password</button>
        </form>
    </div>
</div>

<div class="panel" id="email" style="margin-top:18px">
    <h2 style="margin-top:0">📧 Email settings</h2>
    <p class="sub" style="margin-top:0">Choose what lands in your inbox. Change this any time.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="email_prefs">
        <div class="ob-opts">
            <?php foreach ($EMAILS as $k => [$label, $desc]): ?>
            <label class="ob-opt ob-opt-row"><input type="checkbox" name="email_prefs[]" value="<?= e($k) ?>" <?= in_array($k, $prefs['email_prefs'], true) ? 'checked' : '' ?>>
                <span><strong><?= e($label) ?></strong><br><span class="sub-inline"><?= e($desc) ?></span></span></label>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-primary" style="margin-top:14px" type="submit">Save email preferences</button>
    </form>
    <?php $mlst = \Domainzs\MailList::status($pdo, Auth::userId()); ?>
    <p class="sub" style="margin-top:14px"><a href="/member/onboarding.php">Update your domain preferences →</a></p>
    <?php if ($mlst['optout']): ?>
        <p class="sub" style="margin-top:10px">You've unsubscribed from all emails. To receive them again you'll need to re-subscribe from a future email.</p>
    <?php else: ?>
        <form method="post" style="margin-top:10px" onsubmit="return confirm('Unsubscribe from ALL domainzs emails? This is permanent — you can\'t be re-added automatically.')">
            <?= csrf_field() ?><input type="hidden" name="action" value="email_unsub">
            <button class="btn btn-sm btn-danger" type="submit">Unsubscribe from all emails</button>
        </form>
    <?php endif; ?>
</div>
<?php
layout_footer();
