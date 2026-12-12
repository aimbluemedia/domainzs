<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;
use Domainzs\Prefs;

Auth::requireMember();
Auth::refresh($pdo);

$uid   = Auth::userId();
$isPro = Auth::isPro();
$g     = growth_config();
$prefs = Prefs::get($pdo, $uid);

// ---- Actions (favorite, welcome bonus, dismiss checklist) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $dropId = (int)($_POST['drop_id'] ?? 0);
    if ($action === 'fav' && $dropId > 0) {
        $pdo->prepare('INSERT IGNORE INTO favorites (user_id, drop_id) VALUES (?, ?)')->execute([$uid, $dropId]);
        flash('success', 'Saved to your favorites.');
    } elseif ($action === 'unfav' && $dropId > 0) {
        $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND drop_id = ?')->execute([$uid, $dropId]);
    } elseif ($action === 'activate_bonus') {
        $b = bonus_state($prefs, $g);
        if ($b['eligible']) {
            Prefs::set($pdo, $uid, [
                'bonus_started_at' => date('Y-m-d H:i:s'),
                'bonus_expires_at' => date('Y-m-d H:i:s', time() + $g['bonus_hours'] * 3600),
            ]);
            flash('success', "Welcome bonus unlocked — {$g['bonus_count']} domains for the next {$g['bonus_hours']} hours!");
        }
    } elseif ($action === 'dismiss_checklist') {
        Prefs::set($pdo, $uid, ['checklist_dismissed' => 1]);
    }
    redirect('/member/');
}

// ---- Data ----
$limit = member_view_limit($isPro, $prefs, $g);
$b     = bonus_state($prefs, $g);

$latestDate = (string)($pdo->query('SELECT MAX(dropped_date) FROM drops')->fetchColumn() ?: '');
$todayCount = $highScore = $topScore = 0;
$accessible = [];
if ($latestDate !== '') {
    $s = $pdo->prepare('SELECT COUNT(*), COALESCE(MAX(score),0), COALESCE(SUM(score>=75),0) FROM drops WHERE dropped_date = ?');
    $s->execute([$latestDate]);
    [$todayCount, $topScore, $highScore] = array_map('intval', $s->fetch(PDO::FETCH_NUM));
    $s = $pdo->prepare('SELECT * FROM drops WHERE dropped_date = ? ORDER BY score DESC, len ASC LIMIT ' . (int)$limit);
    $s->execute([$latestDate]);
    $accessible = $s->fetchAll();
}
$featured = $accessible[0] ?? null;

// Favorite ids for star state.
$favIds = [];
$fs = $pdo->prepare('SELECT drop_id FROM favorites WHERE user_id = ?');
$fs->execute([$uid]);
foreach ($fs->fetchAll(PDO::FETCH_COLUMN) as $id) { $favIds[(int)$id] = true; }
$favCount = count($favIds);

// Personalized recommendations (length-based interests are the reliably
// classifiable ones today; others need classification data we don't yet store).
$lenConds = [];
if (in_array('four', $prefs['interests'], true))  { $lenConds[] = 'len = 4'; }
if (in_array('five', $prefs['interests'], true))  { $lenConds[] = 'len = 5'; }
if (in_array('short', $prefs['interests'], true)) { $lenConds[] = 'len <= 6'; }
$recs = []; $recReason = '';
if ($latestDate !== '' && $lenConds) {
    $recReason = 'Matches your preferred domain length';
    $rs = $pdo->prepare('SELECT * FROM drops WHERE dropped_date = ? AND (' . implode(' OR ', $lenConds) . ')
                         ORDER BY score DESC LIMIT ' . (int)min($limit, 6));
    $rs->execute([$latestDate]);
    $recs = $rs->fetchAll();
}
$matchCount = $recs ? count($recs) : 0;

// ---- Getting Started checklist ----
$hasEmailPref = !empty($prefs['email_prefs']);
$tasks = [
    ['done' => true,                            'label' => 'Verify your email address',          'href' => null],
    ['done' => (bool)$prefs['onboarding_done'], 'label' => 'Complete your domain preferences',   'href' => '/member/onboarding.php'],
    ['done' => (bool)$prefs['drops_viewed'],    'label' => "Explore today's domain drops",       'href' => '/member/drops.php'],
    ['done' => $favCount > 0,                    'label' => 'Save your first favorite domain',    'href' => '/member/drops.php'],
    ['done' => $hasEmailPref,                    'label' => 'Configure your daily domain report', 'href' => '/member/account.php'],
];
$doneCount     = count(array_filter($tasks, fn ($t) => $t['done']));
$allDone        = $doneCount === count($tasks);
$showChecklist  = !$prefs['checklist_dismissed'] && !$allDone;

$esc = fn ($s) => e((string)$s);
$sc  = fn (int $v) => '<span class="scorepill sc-' . e(score_class($v)) . '">' . $v . '</span>';
$countdown = function (int $secs): string {
    $h = intdiv($secs, 3600); $m = intdiv($secs % 3600, 60);
    return $h > 0 ? "{$h}h {$m}m" : "{$m}m";
};

layout_header('Dashboard', 'member');
?>
<div class="dash-head">
    <div>
        <h1>Discover Your Next Domain Opportunity</h1>
        <p class="sub">Hey <strong><?= $esc(Auth::username()) ?></strong> · <?= date('l, M j') ?>
            <?php if ($latestDate !== ''): ?> · latest batch <strong><?= $esc($latestDate) ?></strong><?php endif; ?>
            · <span class="badge-st <?= $isPro ? 'st-free' : 'st-taken' ?>"><?= $isPro ? 'PRO' : 'FREE' ?></span></p>
    </div>
    <a class="btn btn-scan" href="/member/drops.php">Open the drop board →</a>
</div>

<?php if ($showChecklist): ?>
<div class="panel gs-card">
    <div class="panel-head">
        <div><h2 style="margin:0">🚀 Start Your Domain Journey</h2>
            <p class="sub" style="margin:4px 0 0">Complete these steps to get the most out of your membership.</p></div>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="dismiss_checklist">
            <button class="btn btn-sm" type="submit" title="Dismiss">✕</button></form>
    </div>
    <div class="gs-bar"><span style="width:<?= (int)round($doneCount / count($tasks) * 100) ?>%"></span></div>
    <p class="sub" style="margin:8px 0 12px"><?= $doneCount ?>/<?= count($tasks) ?> complete</p>
    <ul class="gs-list">
        <?php foreach ($tasks as $t): ?>
        <li class="<?= $t['done'] ? 'gs-done' : '' ?>">
            <span class="gs-tick"><?= $t['done'] ? '✓' : '' ?></span>
            <?php if ($t['href'] && !$t['done']): ?><a href="<?= $esc($t['href']) ?>"><?= $esc($t['label']) ?></a>
            <?php else: ?><?= $esc($t['label']) ?><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php if (!$isPro && $b['active']): ?>
<div class="panel bonus-card bonus-live">
    <div>
        <div class="bonus-eyebrow">🎁 Welcome bonus active</div>
        <h2 style="margin:4px 0">You've unlocked <?= (int)$b['count'] ?> premium domain discoveries</h2>
        <p class="sub" style="margin:0">Expires in <strong><?= $countdown($b['seconds_left']) ?></strong> — explore them below before they lock.</p>
    </div>
    <a class="btn btn-primary btn-lg" href="/member/drops.php">Explore my domains →</a>
</div>
<?php elseif (!$isPro && $b['eligible']): ?>
<div class="panel bonus-card">
    <div>
        <div class="bonus-eyebrow">🎁 Your welcome bonus is ready</div>
        <h2 style="margin:4px 0">Unlock <?= (int)$b['count'] ?> premium domain discoveries, FREE</h2>
        <p class="sub" style="margin:0">Explore <?= (int)$b['count'] ?> AI-rated opportunities, estimated valuations and analysis — no credit card. Lasts <?= (int)$g['bonus_hours'] ?> hours.</p>
    </div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="activate_bonus">
        <button class="btn btn-primary btn-lg" type="submit">Unlock My <?= (int)$b['count'] ?> Domains</button></form>
</div>
<?php endif; ?>

<!-- Stat cards -->
<div class="statx-grid">
    <a class="statx" href="/member/drops.php"><span class="statx-num"><?= number_format($todayCount) ?></span><span class="statx-label">Domains analyzed today</span></a>
    <a class="statx" href="/member/drops.php?min=75"><span class="statx-num"><?= number_format($highScore) ?></span><span class="statx-label">High-score domains (75+)</span></a>
    <div class="statx"><span class="statx-num"><?= $topScore ?: '—' ?></span><span class="statx-label">Highest domain score</span></div>
    <div class="statx"><span class="statx-num"><?= $matchCount ?: '—' ?></span><span class="statx-label">Your personalized matches</span></div>
    <a class="statx" href="/member/favorites.php"><span class="statx-num"><?= number_format($favCount) ?></span><span class="statx-label">Your saved favorites</span></a>
    <a class="statx" href="/member/account.php"><span class="statx-num statx-plan <?= $isPro ? 'is-pro' : '' ?>"><?= $isPro ? 'PRO' : 'FREE' ?></span><span class="statx-label">Membership plan</span></a>
</div>

<?php if ($featured): $fid = (int)$featured['id']; $notes = json_decode((string)$featured['score_notes'], true) ?: []; ?>
<!-- Featured domain of the day -->
<div class="panel feat-card">
    <div class="feat-main">
        <div class="feat-eyebrow">⭐ Featured domain of the day</div>
        <div class="feat-dom"><?= $esc($featured['domain']) ?></div>
        <div class="feat-meta">
            <?= $sc((int)$featured['score']) ?>
            <span class="feat-chip"><?= (int)$featured['len'] ?> chars</span>
            <span class="feat-chip">.<?= $esc($featured['tld']) ?></span>
            <span class="feat-chip"><?= $featured['availability'] === 'available' ? '✅ available' : ($featured['availability'] === 'registered' ? '❌ taken' : '• unverified') ?></span>
        </div>
        <?php if ($notes): ?><p class="feat-why"><strong>Why it scores:</strong> <?= $esc(implode(' · ', array_slice($notes, 0, 4))) ?></p><?php endif; ?>
        <?php if ($featured['ai_comment']): ?><p class="feat-ai"><strong>AI analysis:</strong> <?= $esc($featured['ai_comment']) ?></p><?php endif; ?>
        <div class="feat-actions">
            <?php if (isset($favIds[$fid])): ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="unfav"><input type="hidden" name="drop_id" value="<?= $fid ?>"><button class="btn btn-sm" type="submit">★ Saved</button></form>
            <?php else: ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="fav"><input type="hidden" name="drop_id" value="<?= $fid ?>"><button class="btn btn-sm btn-primary" type="submit">☆ Save to favorites</button></form>
            <?php endif; ?>
            <a class="btn btn-sm" href="/member/drops.php">View full board →</a>
        </div>
    </div>
    <div class="feat-val">
        <div class="feat-val-row"><span>Estimated value (AI)</span><b><?= $featured['est_value'] ? '~$' . number_format((float)$featured['est_value']) : '—' ?></b></div>
        <?php if (($featured['moz_da'] ?? null) !== null): ?><div class="feat-val-row"><span>Domain Authority</span><b><?= (int)$featured['moz_da'] ?></b></div><?php endif; ?>
        <p class="feat-disclaimer">All valuations are AI estimates — not guaranteed sale prices or verified comps.</p>
    </div>
</div>
<?php endif; ?>

<!-- Recommended for you -->
<?php if ($prefs['onboarding_done'] || $recs): ?>
<div class="panel">
    <div class="panel-head"><h2 style="margin:0">✨ Recommended for you</h2><a class="btn btn-sm" href="/member/onboarding.php">Update preferences</a></div>
    <?php if ($recs): ?>
    <p class="sub" style="margin:0 0 10px"><?= $esc($recReason) ?></p>
    <div class="rec-grid">
        <?php foreach ($recs as $d): ?>
        <div class="rec-card">
            <div class="rec-top"><strong><?= $esc($d['domain']) ?></strong><?= $sc((int)$d['score']) ?></div>
            <div class="sub-inline"><?= (int)$d['len'] ?> chars<?= $d['est_value'] ? ' · ~$' . number_format((float)$d['est_value']) : '' ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty">No personalized matches in today's batch yet. <a href="/member/onboarding.php">Add more interests</a> or <a href="/member/drops.php">explore all domains →</a></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Today's top discoveries -->
<div class="panel">
    <div class="panel-head"><h2 style="margin:0">🔥 Today's top discoveries</h2><a class="btn btn-sm" href="/member/drops.php">Full drop board →</a></div>
    <?php if (!$accessible): ?>
        <div class="empty">No drops yet — the first fetch hasn't run. Check back soon!</div>
    <?php else: ?>
    <table class="disc-table">
        <tr><th>Domain</th><th>Score</th><th>Len</th><th>Est.</th><th>Avail.</th><th>AI</th><th></th></tr>
        <?php foreach ($accessible as $d): $id = (int)$d['id']; ?>
        <tr>
            <td><strong><?= $esc($d['domain']) ?></strong></td>
            <td><?= $sc((int)$d['score']) ?></td>
            <td><?= (int)$d['len'] ?></td>
            <td><?= $d['est_value'] ? '~$' . number_format((float)$d['est_value']) : '—' ?></td>
            <td><?= $d['availability'] === 'available' ? '✅' : ($d['availability'] === 'registered' ? '❌' : '—') ?></td>
            <td class="notes-cell"><?= $d['ai_comment'] ? $esc($d['ai_comment']) : '—' ?></td>
            <td><form method="post" class="inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= isset($favIds[$id]) ? 'unfav' : 'fav' ?>">
                <input type="hidden" name="drop_id" value="<?= $id ?>">
                <button class="btn btn-sm <?= isset($favIds[$id]) ? '' : 'btn-primary' ?>" type="submit" title="<?= isset($favIds[$id]) ? 'Saved' : 'Save' ?>"><?= isset($favIds[$id]) ? '★' : '☆' ?></button>
            </form></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <?php if (!$isPro && $todayCount > count($accessible)): $locked = $todayCount - count($accessible); ?>
    <div class="upx">
        <div class="upx-bar"><span style="width:<?= (int)round(count($accessible) / max(1, $todayCount) * 100) ?>%"></span></div>
        <p class="upx-lead"><strong><?= number_format($locked) ?> more domain opportunities are waiting.</strong>
            You've unlocked <?= count($accessible) ?> of today's <?= number_format($todayCount) ?> rated domains.</p>
        <a class="btn btn-primary btn-lg" href="/member/account.php">Unlock all <?= number_format($todayCount) ?> domains →</a>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
layout_footer();
