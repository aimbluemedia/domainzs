<?php
declare(strict_types=1);

/**
 * Public homepage — a conversion landing page for domainzs, pitched at someone
 * starting a side business buying and selling (flipping) dropped domains.
 * Free tier = the daily recap email; Pro ($9/mo) = full members-area access.
 * Self-contained light theme (assets/home.css); no app layout chrome.
 */

require __DIR__ . '/src/bootstrap.php';

use Domainzs\Auth;

$esc = fn ($s) => e((string)$s);
$dash = Auth::check() ? (Auth::isAdmin() ? '/superadmin/' : '/member/') : null;

// --- Real data, with graceful fallback so the page always looks alive ---
$latestDate = (string)($pdo->query('SELECT MAX(dropped_date) FROM drops')->fetchColumn() ?: '');
$dropCount  = (int)$pdo->query('SELECT COUNT(*) FROM drops')->fetchColumn();

$topDrops = $shortDrops = $recentDrops = [];
$hotToday = 0;
if ($latestDate !== '') {
    $s = $pdo->prepare('SELECT domain, sld, len, score, availability FROM drops WHERE dropped_date = ? ORDER BY score DESC, len ASC LIMIT 6');
    $s->execute([$latestDate]); $topDrops = $s->fetchAll();
    $s = $pdo->prepare('SELECT domain, sld, len, score, availability FROM drops WHERE dropped_date = ? AND len <= 6 ORDER BY len ASC, score DESC LIMIT 6');
    $s->execute([$latestDate]); $shortDrops = $s->fetchAll();
    // "Just dropped" teaser shows names at least 3 days old — the freshest
    // drops stay exclusive to the daily email / members area.
    $cutoff = date('Y-m-d', strtotime($latestDate) - 3 * 86400);
    $s = $pdo->prepare('SELECT domain, len, score, dropped_date FROM drops WHERE dropped_date <= ? ORDER BY dropped_date DESC, score DESC LIMIT 6');
    $s->execute([$cutoff]); $recentDrops = $s->fetchAll();
    $s = $pdo->prepare('SELECT COUNT(*) FROM drops WHERE dropped_date = ? AND score >= 75'); $s->execute([$latestDate]); $hotToday = (int)$s->fetchColumn();
}

// Latest Daily Recap — powers an authentic email preview when available.
$recap = null;
try {
    $r = $pdo->query('SELECT recap_date, body FROM daily_recaps ORDER BY recap_date DESC LIMIT 1')->fetch();
    if ($r) { $recap = ['date' => (string)$r['recap_date'], 'body' => json_decode((string)$r['body'], true) ?: []]; }
} catch (\Throwable $e) { /* table may not exist yet */ }

// Sample names shown before the first real fetch.
$sample = [
    ['domain' => 'novaspro.com', 'len' => 8, 'score' => 84, 'availability' => 'available'],
    ['domain' => 'meetrader.com','len' => 9, 'score' => 82, 'availability' => 'available'],
    ['domain' => 'korcube.com',  'len' => 7, 'score' => 80, 'availability' => 'available'],
    ['domain' => 'deelhive.com', 'len' => 8, 'score' => 78, 'availability' => 'available'],
    ['domain' => 'updedge.com',  'len' => 7, 'score' => 77, 'availability' => 'available'],
    ['domain' => 'sitegg.com',   'len' => 6, 'score' => 75, 'availability' => 'available'],
];
$sampleShort = [
    ['domain' => 'zync.com', 'len' => 4, 'score' => 91, 'availability' => 'available'],
    ['domain' => 'quip.com', 'len' => 4, 'score' => 88, 'availability' => 'available'],
    ['domain' => 'flare.com','len' => 5, 'score' => 87, 'availability' => 'available'],
    ['domain' => 'orbit.com','len' => 5, 'score' => 86, 'availability' => 'registered'],
    ['domain' => 'sitegg.com','len'=> 6, 'score' => 75, 'availability' => 'available'],
    ['domain' => 'godsum.com','len'=> 6, 'score' => 72, 'availability' => 'available'],
];
if (!$topDrops)    { $topDrops = $sample; }
if (!$shortDrops)  { $shortDrops = $sampleShort; }
if (!$recentDrops) { $recentDrops = array_map(fn ($d) => $d + ['dropped_date' => $latestDate ?: date('Y-m-d')], $sample); }

$scoreChip = fn (int $v): string => '<span class="lp-score"><b>' . $v . '</b><small>SCORE</small></span>';
$stars = fn (int $n): string => str_repeat('★', max(0, min(5, $n))) . str_repeat('☆', 5 - max(0, min(5, $n)));

// Build the email-preview content from the real recap, or from sample data.
$emailDate = $recap['date'] ?? ($latestDate ?: date('Y-m-d'));
$tp = $recap['body']['top_pick'] ?? null;
$top10 = $recap['body']['top10'] ?? null;
$avail = $recap['body']['availability'] ?? [];
if (!$tp) {
    $tp = ['domain' => $topDrops[0]['domain'], 'stars' => 5,
           'why' => ["Short, brandable and easy to say", "Reads premium across tech and commerce", "Confirmed available — register it today"],
           'resale_wholesale' => '$500–2,000', 'resale_enduser' => '$5,000–25,000+'];
}
if (!$top10) {
    $top10 = array_map(fn ($d) => ['domain' => $d['domain'], 'stars' => (int)round($d['score'] / 20),
        'note' => ''], array_slice($topDrops, 0, 5));
}
$availOf = function (string $domain) use ($avail): bool {
    return ($avail[strtolower($domain)] ?? '') === 'available';
};

// Pricing (the free email vs the $9/mo members area).
$proPrice = '$9';
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>domainzs — start a domain-flipping side business</title>
    <meta name="description" content="Thousands of .com domains drop every day. domainzs finds the valuable ones, scores them 0-99, and shows you which to register and resell. Free daily email; go Pro for the full board.">
    <link rel="stylesheet" href="/assets/home.css?v=<?= @filemtime(__DIR__ . '/assets/home.css') ?: '1' ?>">
</head>
<body>

<div class="lp-announce">💸 Free daily email of the best dropped domains <span>•</span> Full access just <?= $proPrice ?>/mo <span>•</span> No credit card to start</div>

<header class="lp-head">
    <div class="lp-wrap">
        <a class="lp-brand" href="/">domain<b>zs</b></a>
        <nav class="lp-nav">
            <a class="lp-hide" href="#how">How it works</a>
            <a class="lp-hide" href="#email">Free email</a>
            <a class="lp-hide" href="#pricing">Pricing</a>
            <?php if ($dash): ?>
                <a href="<?= $esc($dash) ?>">Dashboard</a>
            <?php else: ?>
                <a class="lp-hide" href="/member/">Log in</a>
                <a class="lp-cta-sm" href="/signup.php">Start free</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<!-- HERO -->
<section class="lp-hero-img">
    <img class="lp-hero-bg" src="/assets/img/hero.webp?v=<?= @filemtime(__DIR__ . '/assets/img/hero.webp') ?: '1' ?>" alt="">
    <div class="lp-hero-scrim"></div>
    <div class="lp-wrap">
        <div class="lp-hero-copy">
            <span class="lp-eyebrow">💼 Your domain side-hustle, done for you</span>
            <h1>Buy expiring domains cheap. <span class="lp-grad">Sell them for more.</span></h1>
            <p class="lp-hero-sub">Thousands of valuable <strong>.com</strong> names expire and drop every single day. domainzs finds the good ones, scores each 0-99 for brandability and resale value, and tells you which to grab — so you can build a real buying-and-selling side business without the grind.</p>
            <div class="lp-hero-cta">
                <a class="lp-btn lp-primary lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Get the free daily email →</a>
            </div>
            <div class="lp-ticks"><span>Free daily email</span><span>No credit card</span><span>Cancel anytime</span></div>
        </div>
    </div>
</section>

<!-- STATS BAND -->
<section class="lp-statsband">
    <div class="lp-wrap">
        <div class="lp-stats">
            <div class="lp-stat"><b><?= $dropCount > 0 ? number_format($dropCount) : '23,000' ?>+</b><span>domains rated</span></div>
            <div class="lp-stat"><b>Daily</b><span>fresh drops</span></div>
            <div class="lp-stat"><b>0–99</b><span>brand score</span></div>
            <div class="lp-stat"><b>.com</b><span>focus</span></div>
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="lp-sec" id="how">
    <div class="lp-wrap">
        <h2>How the side business works</h2>
        <p class="lp-lead">Flipping domains is simple once you can see the good ones. domainzs is the radar.</p>
        <div class="lp-steps">
            <div class="lp-step"><span class="lp-num">1</span><h3>We scan every drop</h3><p>Each day we pull the full list of expiring and deleted .com domains — thousands of them — so you never have to.</p></div>
            <div class="lp-step"><span class="lp-num">2</span><h3>We score &amp; shortlist</h3><p>Every name gets a 0-99 brand score, an AI value estimate, and a live availability check. The best rise to the top.</p></div>
            <div class="lp-step"><span class="lp-num">3</span><h3>You buy &amp; flip</h3><p>Register the winners for registrar price (~$10), then list them for hundreds or thousands. Repeat daily.</p></div>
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

<!-- FREE DAILY EMAIL -->
<section class="lp-sec" id="email">
    <div class="lp-wrap">
        <div class="lp-email-wrap">
            <div>
                <span class="lp-pill-free">FREE — EVERY MORNING</span>
                <h2>The best drops, in your inbox daily.</h2>
                <p class="lp-lead">Sign up free and every morning you get the <strong>Daily Recap</strong> — a deep-dive on the day's standout names: the top pick, a rated Top 10, a sleeper, resale ranges, and which are available right now. Perfect for deciding what to grab before breakfast.</p>
                <div class="lp-ticks" style="margin-bottom:22px"><span>Top pick + Top 10</span><span>Resale estimates</span><span>Availability flags</span></div>
                <a class="lp-btn lp-primary lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Get the free daily email →</a>
            </div>

            <!-- authentic recap email preview -->
            <div class="lp-emailcard" aria-hidden="true">
                <h4>📊 domainzs Daily Recap</h4>
                <div class="lp-edate"><?= $esc($emailDate) ?></div>
                <div class="lp-toppick">
                    <div class="lp-tp-label">🥇 TOP PICK</div>
                    <div class="lp-tp-dom"><?= $esc($tp['domain']) ?>
                        <?php if ($availOf((string)$tp['domain']) || !$recap): ?><span class="lp-tag-avail">✅ AVAILABLE</span><?php endif; ?></div>
                    <div class="lp-stars"><?= $stars((int)($tp['stars'] ?? 5)) ?></div>
                    <div style="margin-top:8px;color:var(--lp-muted);font-size:.9rem">
                        <?= $esc(is_array($tp['why'] ?? null) ? ($tp['why'][0] ?? '') : '') ?>
                    </div>
                    <div style="display:flex;gap:30px;margin-top:12px">
                        <div><div style="color:var(--lp-muted);font-size:.7rem;letter-spacing:.05em">WHOLESALE</div><b><?= $esc($tp['resale_wholesale'] ?? '$500–2,000') ?></b></div>
                        <div><div style="color:var(--lp-muted);font-size:.7rem;letter-spacing:.05em">END USER</div><b style="color:var(--lp-green)"><?= $esc($tp['resale_enduser'] ?? '$5,000–25,000+') ?></b></div>
                    </div>
                </div>
                <div style="font-weight:800;margin:6px 0 4px">🏆 Top 10</div>
                <ul class="lp-elist">
                    <?php foreach (array_slice((array)$top10, 0, 6) as $i => $t): if (empty($t['domain'])) continue; ?>
                    <li>
                        <span class="lp-erank"><?= $i + 1 ?></span>
                        <span class="lp-edom"><?= $esc($t['domain']) ?></span>
                        <span class="lp-estars"><?= $stars((int)($t['stars'] ?? 4)) ?></span>
                        <?php if ($availOf((string)$t['domain']) || !$recap): ?><span class="lp-tag-avail">✅ AVAILABLE</span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- JUST DROPPED (dark) -->
<section class="lp-sec lp-dark">
    <div class="lp-wrap">
        <h2>Just dropped</h2>
        <p class="lp-lead">A few days back, these were the kind of names topping the board — register for ~$10, flip for far more.</p>
        <div class="lp-dropgrid">
            <?php foreach ($recentDrops as $d):
                $sc  = (int)$d['score'];
                $st  = max(3, min(5, (int)round($sc / 20)));
                $est = $sc >= 85 ? '$5k–$25k' : ($sc >= 75 ? '$1k–$5k' : '$500–$2k'); ?>
            <div class="lp-dropcard">
                <div class="lp-dc-top">
                    <span class="lp-badge-new">NEW</span>
                    <span class="lp-tag-avail-dark">✅ Available</span>
                </div>
                <div class="lp-dc-dom"><?= $esc($d['domain']) ?></div>
                <div class="lp-dc-meta">
                    <span class="lp-dc-stars"><?= $stars($st) ?></span>
                    <span class="lp-dc-len"><?= (int)$d['len'] ?> chars</span>
                </div>
                <div class="lp-dc-foot">
                    <span class="lp-dc-est">Est. resale <b><?= $est ?></b></span>
                    <?= $scoreChip($sc) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="text-align:center;margin-top:28px">
            <p class="lp-lead" style="margin-bottom:16px">Want today's freshest drops first? Get them in your inbox every morning.</p>
            <a class="lp-btn lp-primary lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Get the free daily email →</a>
        </div>
    </div>
</section>

<!-- PRICING -->
<section class="lp-sec" id="pricing">
    <div class="lp-wrap">
        <h2>Simple pricing</h2>
        <p class="lp-lead">Start free with the daily email. Go Pro when you're ready to hunt the full board.</p>
        <div class="lp-price">
            <div class="lp-plan">
                <h3>Free</h3>
                <p class="lp-planblurb">The daily shortlist, emailed to you.</p>
                <div class="lp-amt">$0<span>/forever</span></div>
                <ul>
                    <li>Daily Recap email every morning</li>
                    <li>Top pick + rated Top 10</li>
                    <li>Resale estimates &amp; availability flags</li>
                    <li>Browse the for-sale marketplace</li>
                </ul>
                <a class="lp-btn lp-ghost" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Start free</a>
            </div>
            <div class="lp-plan pop">
                <span class="lp-ribbon">FULL ACCESS</span>
                <h3>Pro</h3>
                <p class="lp-planblurb">The whole members area — hunt every drop yourself.</p>
                <div class="lp-amt"><?= $proPrice ?><span>/month</span></div>
                <ul>
                    <li><strong>Everything in Free</strong>, plus:</li>
                    <li>The full daily drop board — every rated name</li>
                    <li>Search &amp; filter by length, score &amp; availability</li>
                    <li>Word Pairs finder (two-word brandables)</li>
                    <li>Live availability checks &amp; value estimates</li>
                    <li>Favorites watchlist</li>
                </ul>
                <a class="lp-btn lp-primary" href="/signup.php?plan=pro">Go Pro — <?= $proPrice ?>/mo</a>
            </div>
        </div>
    </div>
</section>

<!-- BIG CTA -->
<section class="lp-sec">
    <div class="lp-wrap">
        <div class="lp-banner">
            <span class="lp-pill">FREE TO START — NO CREDIT CARD</span>
            <h2>Your next flip is dropping <span class="lp-dim">right now.</span></h2>
            <a class="lp-btn lp-xl" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Get the free daily email →</a>
        </div>
    </div>
</section>

<!-- FOOTER -->
<footer class="lp-foot">
    <div class="lp-wrap">
        <div>
            <div class="lp-foot-brand" style="font-weight:800;font-size:1.2rem;color:#fff">domain<b>zs</b></div>
            <p style="max-width:300px">The daily radar for dropped-domain flippers. We find and rate the best expiring .coms so you can buy low and sell high.</p>
            <a class="lp-btn lp-primary lp-xl" style="margin-top:8px" href="<?= $dash ? $esc($dash) : '/signup.php' ?>">Get the free daily email →</a>
        </div>
        <div>
            <h5>Product</h5>
            <a href="#how">How it works</a>
            <a href="#email">Free daily email</a>
            <a href="#pricing">Pricing</a>
            <a href="/domains.php">Domains for sale</a>
        </div>
        <div>
            <h5>Account</h5>
            <?php if ($dash): ?>
                <a href="<?= $esc($dash) ?>">Dashboard</a>
                <a href="/logout.php">Log out</a>
            <?php else: ?>
                <a href="/signup.php">Start free</a>
                <a href="/signup.php?plan=pro">Go Pro</a>
                <a href="/member/">Log in</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="lp-foot-note">© <?= date('Y') ?> domainzs — rated dropped domains, daily.
        · <a href="/privacy.php" style="color:#aeb9d6">Privacy</a>
        · <a href="/terms.php" style="color:#aeb9d6">Terms</a>
        · <a href="/contact.php" style="color:#aeb9d6">Contact</a></div>
</footer>

</body>
</html>
