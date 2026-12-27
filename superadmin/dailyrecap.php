<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;
use Domainzs\DailyRecap;

Auth::requireAdmin();

$engine = new DailyRecap($pdo, $config);

// Available recap dates = distinct drop dates.
$dates = $pdo->query('SELECT DISTINCT dropped_date FROM drops ORDER BY dropped_date DESC LIMIT 30')
    ->fetchAll(PDO::FETCH_COLUMN);
$latest = $dates[0] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'context') {
        set_setting('recap_context', trim((string)($_POST['recap_context'] ?? '')));
        flash('success', 'Saved your context — regenerate a recap to use it.');
        redirect('/superadmin/dailyrecap.php?date=' . urlencode((string)($_POST['date'] ?? $latest)));
    }
    if (($_POST['action'] ?? '') === 'kit_broadcast') {
        $d = (string)($_POST['date'] ?? $latest);
        $r = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $engine->stored($d) : null;
        if ($r === null) {
            flash('error', 'No recap for that date — generate one first.');
        } else {
            // force=true so the manual button isn't blocked by the once-per-date guard.
            [$ok, $msg] = kit_broadcast_recap_once($config, $d, $r['body'], true);
            flash($ok ? 'success' : 'error', 'Kit: ' . $msg);
        }
        redirect('/superadmin/dailyrecap.php?date=' . urlencode($d));
    }
    if (($_POST['action'] ?? '') === 'test_email') {
        $d = (string)($_POST['date'] ?? $latest);
        $r = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $engine->stored($d) : null;
        $mailer = new \Domainzs\Notifier($config);
        if (!$mailer->enabled()) {
            flash('error', 'Enable email and set a "To" address in Settings → Email first.');
        } elseif ($r === null) {
            flash('error', 'No recap for that date — generate one first.');
        } else {
            [$ok, $detail] = $mailer->sendRecapDigestVerbose($d, $r['body']);
            $to = mail_config($config)['to'];
            if ($ok && $mailer->usesSmtp()) {
                flash('success', "Test recap email sent to {$to} via authenticated SMTP. Check your inbox (and spam).");
            } elseif ($ok) {
                // mail() "succeeded" — but Hostinger silently drops it. Don't
                // give a false all-clear; steer the admin to SMTP.
                flash('error', "Handed to PHP mail() (no SMTP configured) — Hostinger usually DROPS this "
                    . "silently, which is why nothing arrives. Fill in SMTP in Settings → Email "
                    . '(smtp.hostinger.com, port 465 SSL, username = the full mailbox address, password = its mailbox password), then test again.');
            } else {
                // Show the SMTP transcript / reason so delivery can be debugged.
                flash('error', 'Send failed: ' . mb_substr($detail, 0, 600));
            }
        }
        redirect('/superadmin/dailyrecap.php?date=' . urlencode($d));
    }
    if (($_POST['action'] ?? '') === 'test_avail') {
        $d = (string)($_POST['date'] ?? $latest);
        $key = (string) setting('whoisfreaks_api_key', (string)($config['drops']['whoisfreaks_api_key'] ?? ''));
        if (trim($key) === '') {
            flash('error', 'No WhoisFreaks API key set (Settings → Drop feed → WhoisFreaks API key).');
        } else {
            $sample = (string)($_POST['sample'] ?? 'google.com') ?: 'google.com';
            $wf = new \Domainzs\WhoisFreaksClient($key, (string) setting('whoisfreaks_avail_url', ''));
            $status = $wf->checkOne($sample);
            $dbg = $wf->lastDebug ?? [];
            flash($status === 'unknown' ? 'error' : 'success',
                "WhoisFreaks test for {$sample} → {$status}. HTTP " . ($dbg['http'] ?? '?')
                . ' · ' . mb_substr((string)($dbg['body'] ?? '(no body)'), 0, 300));
        }
        redirect('/superadmin/dailyrecap.php?date=' . urlencode($d));
    }
    // Check availability only — fast (a few WhoisFreaks lookups, no AI), so it
    // runs inline even where exec() is disabled.
    if (($_POST['action'] ?? '') === 'refresh_avail') {
        $d = (string)($_POST['date'] ?? $latest);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            @set_time_limit(120);
            $n = $engine->refreshAvailability($d);
            flash($n < 0 ? 'error' : 'success', $n < 0
                ? 'No recap for that date yet — generate one first.'
                : "Checked availability for {$n} winners.");
        }
        redirect('/superadmin/dailyrecap.php?date=' . urlencode($d));
    }

    // Regenerate (full AI rebuild). This needs a background job — a detached
    // process, or a finish-request worker. Where NEITHER is available (this
    // host has exec() disabled), we do NOT run the multi-second AI build inline
    // (that 500s under the request timeout): we refresh availability instead
    // and point the admin at the daily cron for a full rebuild.
    $date = (string)($_POST['date'] ?? $latest);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $hasFinish = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
        if (spawn_background('bin/recap.php', ['--force', $date])) {
            set_setting('recap_generating_' . $date, (string) time());
            flash('info', "Regenerating the {$date} recap in the background — refresh in ~20–30 seconds.");
        } elseif ($hasFinish) {
            set_setting('recap_generating_' . $date, (string) time());
            $pdoRef = $pdo; $configRef = $config; $dateRef = $date;
            register_shutdown_function(function () use ($pdoRef, $configRef, $dateRef): void {
                if (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); }
                elseif (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
                @ignore_user_abort(true);
                @set_time_limit(300);
                try { (new DailyRecap($pdoRef, $configRef))->generate($dateRef); } catch (\Throwable $e) {}
                try { set_setting('recap_generating_' . $dateRef, '0'); } catch (\Throwable $e) {}
            });
            flash('info', "Regenerating the {$date} recap in the background — refresh in ~20–30 seconds.");
        } else {
            // No background path: just refresh availability (fast, safe inline).
            @set_time_limit(120);
            $n = $engine->refreshAvailability($date);
            flash('info', $n < 0
                ? "No recap for {$date} yet — it's built by your daily cron. Availability can't run until it exists."
                : "Availability refreshed ({$n} winners). Full AI rebuild runs on your daily cron (this host blocks in-page background jobs).");
        }
    }
    redirect('/superadmin/dailyrecap.php?date=' . urlencode($date));
}

$date  = (string)($_GET['date'] ?? $latest);
$recap = $date !== '' ? $engine->stored($date) : null; // view never generates (stays fast)
$b     = $recap['body'] ?? [];
$generating = $date !== '' && (int) setting('recap_generating_' . $date, '0') > time() - 120;

$stars = fn (int $n): string => str_repeat('★', max(0, min(5, $n))) . str_repeat('☆', 5 - max(0, min(5, $n)));

$avail = $b['availability'] ?? [];
$availBadge = function (string $domain) use ($avail): string {
    $s = $avail[strtolower($domain)] ?? 'unknown';
    return match ($s) {
        'available'  => '<span class="badge-st st-free">✅ Available</span>',
        'registered' => '<span class="badge-st st-taken">❌ Taken</span>',
        default      => '<span class="badge-st st-unknown">— unchecked</span>',
    };
};

layout_header('Daily Recap', 'admin');
?>
<h1>📊 Daily Recap</h1>
<p class="sub">An AI deep-dive on the day's dropped names — the standout pick, a ranked top 10, an overlooked sleeper,
and a build-a-business angle. Runs automatically after each daily fetch; regenerate any day here.</p>

<div class="scanpanel">
    <form class="inline-form" method="get">
        <div class="scanpanel-field">
            <label for="date">Recap date</label>
            <select id="date" name="date" onchange="this.form.submit()">
                <?php foreach ($dates as $d): ?>
                <option value="<?= e($d) ?>" <?= $d === $date ? 'selected' : '' ?>><?= e($d) ?><?= $d === $latest ? ' (latest)' : '' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <form class="inline-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <button class="btn btn-scan" type="submit"><?= $recap ? '♻️ Regenerate' : '✨ Generate recap' ?></button>
    </form>
    <?php if ($recap): ?>
    <form class="inline-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="refresh_avail">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <button class="btn btn-primary" type="submit" title="Re-check the winners' availability (fast, no AI)">✅ Check availability</button>
    </form>
    <form class="inline-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_email">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <button class="btn" type="submit">✉️ Send test email</button>
    </form>
    <form class="inline-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="kit_broadcast">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <button class="btn" type="submit" title="Create this recap as a Kit broadcast (draft or send, per Settings → Kit)">📣 Send to Kit</button>
    </form>
    <?php endif; ?>
    <form class="inline-form" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_avail">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <input type="hidden" name="sample" value="google.com">
        <button class="btn" type="submit" title="Check WhoisFreaks availability for one domain and show the raw result">🔍 Test availability</button>
    </form>
</div>
<?php if ($generating): ?>
<div class="flash flash-info">⏳ Generating the <?= e($date) ?> recap in the background… <a href="/superadmin/dailyrecap.php?date=<?= e($date) ?>">refresh</a> in ~20–30 seconds.</div>
<?php elseif ($recap && empty(array_filter($b['availability'] ?? [], fn ($v) => $v !== 'unknown'))): ?>
<div class="mock-note">Availability shows “unchecked” because this recap was built before the check ran (or the key wasn’t set).
Click <strong>♻️ Regenerate</strong> to run it now. Use <strong>🔍 Test availability</strong> first to confirm the WhoisFreaks key works.</div>
<?php endif; ?>

<?php if (!$dates): ?>
    <div class="empty">No drops yet — fetch a batch on the <a href="/superadmin/drops.php">Drops</a> page first.</div>
<?php elseif (!$recap): ?>
    <div class="empty"><?= $generating
        ? 'Generating the first recap for ' . e($date) . ' — refresh in a moment.'
        : 'No recap for ' . e($date) . ' yet — click <strong>Generate recap</strong> above.' ?></div>
<?php else: ?>

<?php if (!$recap['is_ai']): ?>
<div class="mock-note">Heuristic recap (no Anthropic API key set). Add one in
<a href="/superadmin/settings.php">Settings → AI</a> for a real deep-dive, then Regenerate.</div>
<?php endif; ?>

<?php if (!empty($b['intro'])): ?><p class="recap-intro"><?= e($b['intro']) ?></p><?php endif; ?>

<?php if (!empty($b['top_pick']['domain'])): $p = $b['top_pick']; ?>
<div class="panel recap-hero">
    <div class="recap-hero-head">
        <span class="recap-medal">🥇</span>
        <div>
            <div class="recap-hero-domain"><?= e($p['domain']) ?></div>
            <div class="recap-stars"><?= e($stars((int)($p['stars'] ?? 0))) ?> &nbsp;<?= $availBadge((string)$p['domain']) ?></div>
        </div>
    </div>
    <?php if (!empty($p['why'])): ?>
    <h3>Why it wins</h3>
    <ul class="recap-list"><?php foreach ((array)$p['why'] as $w): ?><li><?= e((string)$w) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (!empty($p['positioning'])): ?>
    <h3>Positioning</h3>
    <div class="recap-chips"><?php foreach ((array)$p['positioning'] as $pos): ?><span class="chip"><?= e((string)$pos) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <div class="recap-resale">
        <div><span class="rr-label">Wholesale</span><span class="rr-val"><?= e((string)($p['resale_wholesale'] ?? '—')) ?></span></div>
        <div><span class="rr-label">End user</span><span class="rr-val rr-hi"><?= e((string)($p['resale_enduser'] ?? '—')) ?></span></div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($b['top10'])): ?>
<div class="panel">
    <h2 style="margin-top:0">🏆 Top 10</h2>
    <div class="recap-top10">
        <?php foreach ((array)$b['top10'] as $i => $t): $dom = (string)($t['domain'] ?? '');
            $isAvail = ($avail[strtolower($dom)] ?? '') === 'available'; ?>
        <div class="rt-card<?= $isAvail ? ' rt-avail' : '' ?>">
            <span class="rt-rank"><?= $i + 1 ?></span>
            <div class="rt-body">
                <div class="rt-line">
                    <strong class="rt-domain"><?= e($dom) ?></strong>
                    <span class="rt-stars"><?= e($stars((int)($t['stars'] ?? 0))) ?></span>
                    <?= $availBadge($dom) ?>
                </div>
                <?php if (!empty($t['note'])): ?><div class="rt-note"><?= e((string)$t['note']) ?></div><?php endif; ?>
            </div>
            <?php if ($isAvail): ?>
            <a class="btn btn-sm rt-reg" target="_blank" rel="noopener"
               href="https://www.name.com/domain/search/<?= rawurlencode($dom) ?>">Register →</a>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($b['sleeper']['domain'])): ?>
<div class="panel">
    <h2 style="margin-top:0">💤 The sleeper</h2>
    <div class="recap-domain-lg"><?= e((string)$b['sleeper']['domain']) ?> &nbsp;<?= $availBadge((string)$b['sleeper']['domain']) ?></div>
    <p class="recap-under"><?= e((string)($b['sleeper']['why'] ?? '')) ?></p>
</div>
<?php endif; ?>

<?php if (!empty($b['builder_pick']['domain'])): $bp = $b['builder_pick']; ?>
<div class="panel">
    <h2 style="margin-top:0">🚀 Best to build on</h2>
    <div class="recap-domain-lg"><?= e((string)$bp['domain']) ?> &nbsp;<?= $availBadge((string)$bp['domain']) ?></div>
    <?php if (!empty($bp['why'])): ?>
    <ul class="recap-list recap-under"><?php foreach ((array)$bp['why'] as $w): ?><li><?= e((string)$w) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (!empty($bp['business_ideas'])): ?>
    <div class="recap-under"><span class="recap-sublabel">Business ideas</span>
    <div class="recap-chips"><?php foreach ((array)$bp['business_ideas'] as $idea): ?><span class="chip"><?= e((string)$idea) ?></span><?php endforeach; ?></div></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($b['verdict'])): ?>
<div class="panel recap-verdict"><h2 style="margin-top:0">✅ Verdict</h2><p><?= e((string)$b['verdict']) ?></p></div>
<?php endif; ?>

<?php endif; ?>

<details class="recap-context">
    <summary>⚙️ Personalise the recap (optional)</summary>
    <form method="post" class="stack" style="margin-top:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="context">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <label>About you / your business — the AI weaves this into the "build a business" pick</label>
        <textarea name="recap_context" rows="3" placeholder="e.g. I run SearchMonster, focused on AI search, SEO and marketing tools…"><?= e((string) setting('recap_context', '')) ?></textarea>
        <button class="btn btn-primary" style="margin-top:12px" type="submit">Save context</button>
    </form>
</details>
<?php
layout_footer();
