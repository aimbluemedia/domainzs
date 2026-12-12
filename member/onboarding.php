<?php
declare(strict_types=1);

/**
 * New-member onboarding wizard (5 steps). Launched after email verification.
 * Per-step answers save to member_prefs; progress is resumable; Skip is allowed.
 */

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;
use Domainzs\Prefs;

Auth::requireMember();
$uid   = Auth::userId();
$prefs = Prefs::get($pdo, $uid);

if ($prefs['onboarding_done']) {
    redirect('/member/');
}

$GOALS = [
    'flip'      => ['💸', 'Buy and flip domains for profit'],
    'portfolio' => ['📈', 'Build a domain investment portfolio'],
    'business'  => ['🏢', 'Find a domain for my business'],
    'projects'  => ['🚀', 'Find domains for future projects'],
    'expired'   => ['🔄', 'Discover expired domain opportunities'],
    'learn'     => ['🎓', 'Learn how domain investing works'],
];
$INTERESTS = [
    'short'      => 'Short & brandable',
    'oneword'    => 'One-word domains',
    'twoword'    => 'Two-word domains',
    'ai_tech'    => 'AI & technology',
    'biz_fin'    => 'Business & finance',
    'local'      => 'Local business',
    'health'     => 'Health & wellness',
    'realestate' => 'Real estate',
    'ecommerce'  => 'Ecommerce',
    'keyword'    => 'Exact-match keyword',
    'four'       => 'Four-letter domains',
    'five'       => 'Five-letter domains',
    'all'        => 'All valuable domains',
];
$BUDGETS = [
    'u25'    => 'Under $25',
    '25_100' => '$25–$100',
    '100_500'=> '$100–$500',
    '500_1k' => '$500–$1,000',
    '1k_plus'=> '$1,000+',
    'all'    => 'Show me everything',
];
$EMAILS = [
    'daily_report' => ['Daily morning domain report', 'The full morning recap of the day\'s best drops · daily'],
    'high_score'   => ['Daily high-score opportunities', 'Just the standouts (score 75+) · daily'],
    'personalized' => ['Personalized recommendations', 'Domains matched to your interests · daily'],
    'keyword'      => ['Custom keyword alerts', 'Matches for your saved keywords · as they drop (Pro)'],
    'none'         => ['Dashboard only — no emails', 'Opt out of all email · never'],
];

$step = max(1, min(5, (int)($_GET['step'] ?? ($prefs['onboarding_step'] ?: 1))));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? 'next');
    $step   = max(1, min(5, (int)($_POST['step'] ?? 1)));

    if ($action === 'skip') {
        Prefs::set($pdo, $uid, ['onboarding_done' => 1, 'onboarding_skipped' => 1]);
        flash('info', 'You can set your preferences any time from Account.');
        redirect('/member/');
    }

    // Persist the current step's answers.
    if ($step === 2) {
        Prefs::set($pdo, $uid, ['goals' => array_values(array_intersect(array_keys($GOALS), (array)($_POST['goals'] ?? [])))]);
    } elseif ($step === 3) {
        Prefs::set($pdo, $uid, ['interests' => array_values(array_intersect(array_keys($INTERESTS), (array)($_POST['interests'] ?? [])))]);
    } elseif ($step === 4) {
        $b = (string)($_POST['budget'] ?? '');
        Prefs::set($pdo, $uid, ['budget' => isset($BUDGETS[$b]) ? $b : '']);
    } elseif ($step === 5) {
        Prefs::set($pdo, $uid, ['email_prefs' => array_values(array_intersect(array_keys($EMAILS), (array)($_POST['email_prefs'] ?? [])))]);
    }

    if ($action === 'back') {
        $next = max(1, $step - 1);
    } elseif ($action === 'finish' || $step >= 5) {
        Prefs::set($pdo, $uid, ['onboarding_done' => 1, 'onboarding_step' => 5]);
        flash('success', 'You\'re all set — here are your domain opportunities! 🎉');
        redirect('/member/');
    } else {
        $next = $step + 1;
    }
    Prefs::set($pdo, $uid, ['onboarding_step' => $next]);
    redirect('/member/onboarding.php?step=' . $next);
}

// Live stats for step 1.
$latestDate = (string)($pdo->query('SELECT MAX(dropped_date) FROM drops')->fetchColumn() ?: '');
$analyzed = 0; $topScore = 0;
if ($latestDate !== '') {
    $s = $pdo->prepare('SELECT COUNT(*), COALESCE(MAX(score),0) FROM drops WHERE dropped_date = ?');
    $s->execute([$latestDate]);
    [$analyzed, $topScore] = array_map('intval', $s->fetch(PDO::FETCH_NUM));
}

$esc = fn ($s) => e((string)$s);
$pct = (int)round(($step / 5) * 100);
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Welcome to domainzs — quick setup</title>
    <link rel="stylesheet" href="/assets/style.css?v=<?= @filemtime(APP_ROOT . '/assets/style.css') ?: '1' ?>">
</head>
<body class="ob-body">
<div class="ob-shell">
    <div class="ob-card">
        <div class="ob-top">
            <span class="brand">🌐 domain<span>zs</span></span>
            <form method="post" class="inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="skip"><input type="hidden" name="step" value="<?= $step ?>">
                <button class="ob-skip" type="submit">Skip for now</button>
            </form>
        </div>
        <div class="ob-steps">
            <?php for ($i = 1; $i <= 5; $i++): ?>
            <span class="ob-dot <?= $i < $step ? 'done' : ($i === $step ? 'active' : '') ?>"></span>
            <?php endfor; ?>
        </div>
        <div class="ob-bar"><span style="width:<?= $pct ?>%"></span></div>
        <p class="ob-stepno">Step <?= $step ?> of 5</p>

        <form method="post" class="ob-form">
            <?= csrf_field() ?>
            <input type="hidden" name="step" value="<?= $step ?>">

            <?php if ($step === 1): ?>
                <h1>Your Next Great Domain Is Waiting.</h1>
                <p class="ob-lead">Discover hundreds of AI-rated dropped domain names every morning. Find hidden
                opportunities, uncover potential resale value, and build your domain portfolio without spending hours searching.</p>
                <div class="ob-stats">
                    <div class="ob-stat"><b><?= $analyzed > 0 ? number_format($analyzed) : '—' ?></b><span>Domains analyzed in the latest batch</span></div>
                    <div class="ob-stat"><b><?= $topScore > 0 ? $topScore : '—' ?></b><span>Highest domain score today</span></div>
                    <div class="ob-stat"><b>Daily</b><span>Fresh discoveries every morning</span></div>
                </div>
                <div class="ob-nav"><span></span><button class="btn btn-primary btn-lg" name="action" value="next" type="submit">Let's Get Started →</button></div>

            <?php elseif ($step === 2): ?>
                <h1>What brings you to domainzs?</h1>
                <p class="ob-lead">Pick everything that applies — we'll tailor your experience.</p>
                <div class="ob-opts ob-opts-2">
                    <?php foreach ($GOALS as $k => [$ic, $label]): ?>
                    <label class="ob-opt"><input type="checkbox" name="goals[]" value="<?= $esc($k) ?>" <?= in_array($k, $prefs['goals'], true) ? 'checked' : '' ?>>
                        <span class="ob-ic"><?= $ic ?></span><span><?= $esc($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="ob-nav"><button class="btn btn-lg" name="action" value="back" type="submit">← Back</button><button class="btn btn-primary btn-lg" name="action" value="next" type="submit">Continue →</button></div>

            <?php elseif ($step === 3): ?>
                <h1>What types of domains interest you?</h1>
                <p class="ob-lead">Select as many as you like — this powers your personalized recommendations.</p>
                <div class="ob-chips">
                    <?php foreach ($INTERESTS as $k => $label): ?>
                    <label class="ob-chip"><input type="checkbox" name="interests[]" value="<?= $esc($k) ?>" <?= in_array($k, $prefs['interests'], true) ? 'checked' : '' ?>><span><?= $esc($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="ob-nav"><button class="btn btn-lg" name="action" value="back" type="submit">← Back</button><button class="btn btn-primary btn-lg" name="action" value="next" type="submit">Continue →</button></div>

            <?php elseif ($step === 4): ?>
                <h1>What's your domain buying budget?</h1>
                <p class="ob-lead">We'll factor this into acquisition recommendations where pricing is known. (This is the cost to acquire — not estimated resale value.)</p>
                <div class="ob-opts ob-opts-2">
                    <?php foreach ($BUDGETS as $k => $label): ?>
                    <label class="ob-opt ob-opt-radio"><input type="radio" name="budget" value="<?= $esc($k) ?>" <?= $prefs['budget'] === $k ? 'checked' : '' ?>><span><?= $esc($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="ob-nav"><button class="btn btn-lg" name="action" value="back" type="submit">← Back</button><button class="btn btn-primary btn-lg" name="action" value="next" type="submit">Continue →</button></div>

            <?php elseif ($step === 5): ?>
                <h1>Never miss a great domain.</h1>
                <p class="ob-lead">Choose what lands in your inbox. You can change this any time in Account → Email settings.</p>
                <div class="ob-opts">
                    <?php foreach ($EMAILS as $k => [$label, $desc]): ?>
                    <label class="ob-opt ob-opt-row"><input type="checkbox" name="email_prefs[]" value="<?= $esc($k) ?>" <?= in_array($k, $prefs['email_prefs'], true) ? 'checked' : '' ?>>
                        <span><strong><?= $esc($label) ?></strong><br><span class="sub-inline"><?= $esc($desc) ?></span></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="ob-nav"><button class="btn btn-lg" name="action" value="back" type="submit">← Back</button><button class="btn btn-primary btn-lg" name="action" value="finish" type="submit">Show My Domain Opportunities →</button></div>
            <?php endif; ?>
        </form>
    </div>
</div>
</body>
</html>
