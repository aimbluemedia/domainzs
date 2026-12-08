<?php
declare(strict_types=1);

/**
 * Public homepage — a MonsterList-style landing page that pitches domainzs as
 * a free-to-join way to get first access to freshly dropped, AI-rated domains.
 * Self-contained (its own light theme in assets/home.css); does not use the
 * app's dark layout chrome.
 */

require __DIR__ . '/src/bootstrap.php';

use Domainzs\Auth;

$esc = fn ($s) => e((string)$s);
$dash = Auth::check() ? (Auth::isAdmin() ? '/superadmin/' : '/member/') : null;

// --- Real data (with graceful fallback so the page always looks alive) ---
$latestDate = (string)($pdo->query('SELECT MAX(dropped_date) FROM drops')->fetchColumn() ?: '');
$dropCount  = (int)$pdo->query('SELECT COUNT(*) FROM drops')->fetchColumn();

$topDrops = $shortDrops = $recentDrops = [];
$hotToday = 0; $todayCount = 0;
if ($latestDate !== '') {
    $s = $pdo->prepare('SELECT domain, sld, len, score, availability FROM drops WHERE dropped_date = ? ORDER BY score DESC, len ASC LIMIT 6');
    $s->execute([$latestDate]); $topDrops = $s->fetchAll();

    $s = $pdo->prepare('SELECT domain, sld, len, score, availability FROM drops WHERE dropped_date = ? AND len <= 6 ORDER BY len ASC, score DESC LIMIT 6');
    $s->execute([$latestDate]); $shortDrops = $s->fetchAll();

    $recentDrops = $pdo->query('SELECT domain, len, score, dropped_date FROM drops ORDER BY dropped_date DESC, score DESC LIMIT 6')->fetchAll();

    $s = $pdo->prepare('SELECT COUNT(*) FROM drops WHERE dropped_date = ?'); $s->execute([$latestDate]); $todayCount = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT COUNT(*) FROM drops WHERE dropped_date = ? AND score >= 75'); $s->execute([$latestDate]); $hotToday = (int)$s->fetchColumn();
}

// Sample names shown before the first real fetch — keeps the page compelling.
$sample = [
    ['domain' => 'voltget.com',   'sld' => 'voltget',   'len' => 7, 'score' => 86, 'availability' => 'available'],
    ['domain' => 'jeeppup.com',   'sld' => 'jeeppup',   'len' => 7, 'score' => 81, 'availability' => 'available'],
    ['domain' => 'snapfox.com',   'sld' => 'snapfox',   'len' => 7, 'score' => 88, 'availability' => 'available'],
    ['domain' => 'brightbay.com', 'sld' => 'brightbay', 'len' => 9, 'score' => 79, 'availability' => 'available'],
    ['domain' => 'zync.com',      'sld' => 'zync',      'len' => 4, 'score' => 91, 'availability' => 'registered'],
    ['domain' => 'cloudbank.com', 'sld' => 'cloudbank', 'len' => 9, 'score' => 84, 'availability' => 'available'],
];
$sampleShort = [
    ['domain' => 'zync.com',  'sld' => 'zync',  'len' => 4, 'score' => 91, 'availability' => 'available'],
    ['domain' => 'bolt.com',  'sld' => 'bolt',  'len' => 4, 'score' => 88, 'availability' => 'registered'],
    ['domain' => 'nova.com',  'sld' => 'nova',  'len' => 4, 'score' => 90, 'availability' => 'registered'],
    ['domain' => 'quip.com',  'sld' => 'quip',  'len' => 4, 'score' => 85, 'availability' => 'available'],
    ['domain' => 'flare.com', 'sld' => 'flare', 'len' => 5, 'score' => 87, 'availability' => 'available'],
    ['domain' => 'orbit.com', 'sld' => 'orbit', 'len' => 5, 'score' => 86, 'availability' => 'registered'],
];
if (!$topDrops)    { $topDrops = $sample; }
if (!$shortDrops)  { $shortDrops = $sampleShort; }
if (!$recentDrops) { $recentDrops = array_map(fn ($d) => $d + ['dropped_date' => $latestDate ?: date('Y-m-d')], $sample); }

$scoreChip = function (int $v): string {
    return '<span class="lp-score"><b>' . $v . '</b><small>SCORE</small></span>';
};
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>domainzs — just-dropped domains, rated &amp; free to grab</title>
    <meta name="description" content="Thousands of great .com domains drop every day. domainzs finds them, scores each 0-99 for brandability, and hands members the shortlist - free to join.">
    <link rel="stylesheet" href="/assets/home.css?v=<?= @filemtime(__DIR__ . '/assets/home.css') ?: '1' ?>">
</head>
<body>

<div class="lp-announce">🚀 100% FREE to join <span>•</span> New domains drop every single day <span>•</span> No credit card, ever</div>

<header class="lp-head">
    <div class="lp-wrap">
        <a class="lp-brand" href="/">domain<b>zs</b></a>
        <nav class="lp-nav">
            <a class="lp-hide" href="#drops">Today's drops</a>
            <a class="lp-hide" href="#how">How it works</a>
            <a class="lp-hide" href="/domains.php">For sale</a>
            <?php if ($dash): ?>
                <a href="<?= $esc($dash) ?>">Dashboard</a>
            <?php else: ?>
                <a class="lp-hide" href="/login.php">Log in</a>
                <a class="lp-cta-sm" href="/signup.php">Join FREE</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<!-- HERO -->
<section class="lp-hero">
    <div class="lp-wrap">
        <div>
            <span class="lp-eyebrow">💎 A new kind of business opportunity</span>
            <h1>Grab the best <span class="lp-grad">dropped domains</span> before anyone else.</h1>
            <p class="lp-hero-sub">Thousands of great <strong>.com</strong> names expire and drop every day. domainzs hunts them down, scores each one 0-99 for brandability and resale value, and hands members the shortlist — register the winners or flip them.</p>
            <div class="lp-hero-cta">
                <a class="lp-btn lp-primary lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Join FREE Now →</a>
                <a class="lp-btn lp-ghost lp-xl" href="#drops">See today's drops</a>
            </div>
            <div class="lp-ticks"><span>Free forever</span><span>No credit card</span><span>New drops daily</span></div>
            <p class="lp-trust">Sourced daily from <b>live drop feeds</b> · verified with <b>RDAP</b> · scored by <b>AI</b></p>
        </div>

        <!-- live board mock -->
        <div class="lp-mock" aria-hidden="true">
            <div class="lp-mock-head"><b>📡 Today's drop board</b><span class="lp-live">LIVE</span></div>
            <?php foreach (array_slice($topDrops, 0, 5) as $d): ?>
            <div class="lp-row">
                <span class="lp-dom"><?= $esc($d['domain']) ?></span>
                <span class="lp-meta">
                    <span class="lp-len"><?= (int)$d['len'] ?></span>
                    <?php if (($d['availability'] ?? '') === 'available'): ?><span class="lp-avail">✅</span><?php endif; ?>
                    <?= $scoreChip((int)$d['score']) ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- WHAT MEMBERS GET -->
<section class="lp-sec-tight">
    <div class="lp-wrap">
        <div class="lp-feats">
            <div class="lp-feat"><span class="fi">📡</span><h4>Every drop, daily</h4><p>The full deleted-domain list, filtered to the .coms worth your time.</p></div>
            <div class="lp-feat"><span class="fi">🧠</span><h4>Scored 0-99</h4><p>Brandability, real words and patterns — plus an AI second opinion.</p></div>
            <div class="lp-feat"><span class="fi">🔗</span><h4>Word pairs</h4><p>Two-word names like volt+get surfaced automatically.</p></div>
            <div class="lp-feat"><span class="fi">✅</span><h4>Availability</h4><p>Live checks so you only chase names you can actually register.</p></div>
            <div class="lp-feat"><span class="fi">📊</span><h4>Daily recap</h4><p>A morning deep-dive on the day's best — emailed to you.</p></div>
            <div class="lp-feat"><span class="fi">⭐</span><h4>Watchlist</h4><p>Favorite the keepers and track them over time.</p></div>
        </div>
    </div>
</section>

<!-- TODAY'S TOP DROPS -->
<section class="lp-sec" id="drops" style="background:var(--lp-soft)">
    <div class="lp-wrap">
        <div class="lp-seehead">
            <h2>Today's top-rated drops</h2>
            <a href="<?= $dash ? $esc($dash) : '/signup.php' ?>">See the full board →</a>
        </div>
        <div class="lp-grid">
            <?php foreach ($topDrops as $d): ?>
            <div class="lp-card">
                <div class="lp-card-main">
                    <div class="lp-card-dom"><?= $esc($d['domain']) ?></div>
                    <div class="lp-card-sub"><?= (int)$d['len'] ?> characters<?= ($d['availability'] ?? '') === 'available' ? ' · ✅ available' : '' ?></div>
                </div>
                <?= $scoreChip((int)$d['score']) ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if ($dropCount > 0): ?>
        <p style="text-align:center;color:var(--lp-muted);margin-top:22px">
            <strong><?= number_format($dropCount) ?></strong> domains rated so far<?= $hotToday > 0 ? ' · <strong>' . $hotToday . '</strong> hot names in today\'s batch' : '' ?>.
        </p>
        <?php endif; ?>
    </div>
</section>

<!-- SHORT & BRANDABLE -->
<section class="lp-sec">
    <div class="lp-wrap">
        <div class="lp-seehead">
            <h2>Short &amp; brandable</h2>
            <a href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Browse by length →</a>
        </div>
        <div class="lp-grid">
            <?php foreach ($shortDrops as $d): ?>
            <div class="lp-card">
                <div class="lp-card-main">
                    <div class="lp-card-dom"><?= $esc($d['domain']) ?></div>
                    <div class="lp-card-sub"><?= (int)$d['len'] ?>-letter .com</div>
                </div>
                <?= $scoreChip((int)$d['score']) ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- JUST DROPPED (dark) -->
<section class="lp-sec lp-dark">
    <div class="lp-wrap">
        <h2>Just dropped</h2>
        <p class="lp-lead">Fresh off the latest feed — the kind of names members see first.</p>
        <div class="lp-droplist">
            <?php foreach ($recentDrops as $d): ?>
            <div class="lp-drop">
                <span class="lp-badge-new">NEW</span>
                <span>
                    <span class="lp-dom"><?= $esc($d['domain']) ?></span>
                    <span class="lp-dsub"> · <?= (int)$d['len'] ?> chars · dropped <?= $esc($d['dropped_date']) ?></span>
                </span>
                <span class="lp-meta"><?= $scoreChip((int)$d['score']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <p style="text-align:center;margin-top:28px">
            <a class="lp-btn lp-primary lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Join FREE to see them all →</a>
        </p>
    </div>
</section>

<!-- BROWSE CHIPS -->
<section class="lp-sec-tight" id="how">
    <div class="lp-wrap">
        <h2 style="text-align:center">Hunt your way</h2>
        <p class="lp-lead" style="text-align:center;color:var(--lp-muted);max-width:560px;margin:0 auto 28px">Filter the daily board by length or style — then favorite the keepers.</p>
        <div class="lp-chips">
            <?php foreach ([3,4,5,6,7,8,9] as $n): ?>
            <a class="lp-chip" href="<?= $dash ? $esc($dash) . 'drops.php?len=' . $n : '/signup.php' ?>"><?= $n ?> letters</a>
            <?php endforeach; ?>
            <a class="lp-chip" href="<?= $dash ? $esc($dash) . 'compounds.php' : '/signup.php' ?>">Word pairs</a>
            <a class="lp-chip" href="<?= $dash ? $esc($dash) . 'drops.php?avail=available' : '/signup.php' ?>">Available now</a>
            <a class="lp-chip" href="<?= $dash ? $esc($dash) . 'drops.php?min=85' : '/signup.php' ?>">🔥 Top scores</a>
        </div>
    </div>
</section>

<!-- BIG CTA -->
<section class="lp-sec">
    <div class="lp-wrap">
        <div class="lp-banner">
            <span class="lp-pill">100% FREE — NO CREDIT CARD, EVER</span>
            <h2>Your next domain is dropping <span class="lp-dim">right now.</span></h2>
            <a class="lp-btn lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Join FREE Now →</a>
        </div>
    </div>
</section>

<!-- TOOLKIT (dark) -->
<section class="lp-sec lp-dark">
    <div class="lp-wrap">
        <h2>One free account. The whole hunting kit.</h2>
        <p class="lp-lead">Everything you need to find and claim great domains before the crowd.</p>
        <div class="lp-kit">
            <div class="lp-kit-card"><span class="fi">📡</span><h4>Daily Drops</h4><p>The full filtered list of freshly dropped .coms, every day.</p></div>
            <div class="lp-kit-card"><span class="fi">🧠</span><h4>Brand Score</h4><p>Every name rated 0-99, with AI value estimates on the best.</p></div>
            <div class="lp-kit-card"><span class="fi">🔗</span><h4>Word Pairs</h4><p>Two real words fused into one brandable name, auto-detected.</p></div>
            <div class="lp-kit-card"><span class="fi">✅</span><h4>Availability</h4><p>Live registration checks so you never chase a taken name.</p></div>
            <div class="lp-kit-card"><span class="fi">📊</span><h4>Daily Recap</h4><p>A morning deep-dive on the day's best, emailed to your inbox.</p></div>
            <div class="lp-kit-card"><span class="fi">💰</span><h4>Marketplace</h4><p>Browse hand-picked names already registered and for sale.</p></div>
        </div>
    </div>
</section>

<!-- FOOTER -->
<footer class="lp-foot">
    <div class="lp-wrap">
        <div>
            <div class="lp-foot-brand" style="font-weight:800;font-size:1.2rem;color:#fff">domain<b>zs</b></div>
            <p style="max-width:300px">Freshly dropped domains, found and rated for you every day. Free to join — claim the winners before anyone else.</p>
            <a class="lp-btn lp-primary" style="margin-top:8px" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Join FREE Now</a>
        </div>
        <div>
            <h5>Explore</h5>
            <a href="#drops">Today's drops</a>
            <a href="#how">How it works</a>
            <a href="/domains.php">Domains for sale</a>
        </div>
        <div>
            <h5>Account</h5>
            <?php if ($dash): ?>
                <a href="<?= $esc($dash) ?>">Dashboard</a>
                <a href="/logout.php">Log out</a>
            <?php else: ?>
                <a href="/signup.php">Join free</a>
                <a href="/login.php">Log in</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="lp-foot-note">© <?= date('Y') ?> domainzs — rated dropped domains, daily.</div>
</footer>

</body>
</html>
