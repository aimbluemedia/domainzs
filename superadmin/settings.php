<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

use Domainzs\Auth;

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['action'] ?? '') === 'regen_cron_key') {
        set_setting('cron_key', bin2hex(random_bytes(16)));
        flash('success', 'New cron key generated — update your cron job URL.');
        redirect('/superadmin/settings.php');
    }
    if (($_POST['action'] ?? '') === 'run_now') {
        $stats = run_daily_pipeline($pdo, $config);
        $msg = "Daily job ran for {$stats['date']}: {$stats['matched']} matched, {$stats['added']} new"
            . ($stats['recap_pick'] ? ", recap top pick {$stats['recap_pick']}" : '')
            . (!empty($stats['error']) ? " — feed note: {$stats['error']}" : '') . '.';
        flash(!empty($stats['error']) && $stats['matched'] === 0 ? 'error' : 'success', $msg);
        redirect('/superadmin/settings.php');
    }
    if (($_POST['action'] ?? '') === 'kit_test') {
        [$ok, $msg] = \Domainzs\Kit::testConnection(kit_config($config));
        flash($ok ? 'success' : 'error', 'Kit: ' . $msg);
        redirect('/superadmin/settings.php');
    }
    if (($_POST['action'] ?? '') === 'kit_tags') {
        [$ok, $msg, $tags] = \Domainzs\Kit::tags(kit_config($config));
        if (!$ok) {
            flash('error', 'Kit: ' . $msg);
        } else {
            $list = array_map(fn ($t) => $t['name'] . ' (id ' . $t['id'] . ')', $tags);
            flash('info', $tags ? 'Kit tags — ' . implode(' · ', $list) : 'No tags found in your Kit account.');
        }
        redirect('/superadmin/settings.php');
    }
    if (($_POST['action'] ?? '') === 'kit_backfill') {
        \Domainzs\MailList::ensureColumns($pdo);
        $r = \Domainzs\MailList::backfill($pdo, 200);
        flash($r['failed'] > 0 ? 'error' : 'success',
            "Kit backfill: {$r['sent']} pushed, {$r['failed']} failed, {$r['skipped']} skipped."
            . ($r['errors'] ? ' ' . implode(' | ', $r['errors']) : ''));
        redirect('/superadmin/settings.php');
    }
    $fields = [
        'site_url', 'contact_email',
        'kit_api_key', 'kit_tag_id', 'kit_endpoint',
        'kit_broadcast', 'kit_send_after_minutes', 'kit_subject', 'kit_from_email',
        'hero_title', 'hero_subtitle', 'upgrade_note',
        'drops_provider', 'drops_url', 'drops_min_len', 'drops_max_len', 'drops_tlds', 'drops_max_keep', 'drops_day_offset',
        'whoisfreaks_api_key', 'whoisfreaks_url',
        'namecom_username', 'namecom_token',
        'moz_access_id', 'moz_secret_key', 'moz_max_per_fetch',
        'ai_api_key', 'ai_model', 'ai_max_per_fetch',
        'mail_enabled', 'mail_to', 'mail_from', 'mail_from_name',
        'mail_smtp_host', 'mail_smtp_port', 'mail_smtp_secure', 'mail_smtp_user', 'mail_smtp_pass',
        'free_daily_limit', 'welcome_bonus_count', 'welcome_bonus_hours',
    ];
    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            set_setting($field, trim((string)$_POST[$field]));
        }
    }
    // Checkboxes: absent when unchecked.
    set_setting('mail_enabled', empty($_POST['mail_enabled']) ? '0' : '1');
    set_setting('mail_recap', empty($_POST['mail_recap']) ? '0' : '1');
    set_setting('namecom_test', empty($_POST['namecom_test']) ? '0' : '1');
    set_setting('drops_no_hyphens', empty($_POST['drops_no_hyphens']) ? '0' : '1');
    set_setting('drops_no_digits', empty($_POST['drops_no_digits']) ? '0' : '1');
    if (isset($_POST['mail_from'])) { // main settings form
        set_setting('welcome_bonus_enabled', empty($_POST['welcome_bonus_enabled']) ? '0' : '1');
        set_setting('kit_enabled', empty($_POST['kit_enabled']) ? '0' : '1');
    }
    if (($_POST['action'] ?? '') === '' && isset($_POST['mail_from'])) {
        // Only touch auto_run when the main settings form is saved.
        set_setting('auto_run', empty($_POST['auto_run']) ? '0' : '1');
    }
    flash('success', 'Settings saved.');
    redirect('/superadmin/settings.php');
}

// Ensure a cron key exists so the URL is ready to copy on first visit.
$cronKey = (string) setting('cron_key', '');
if ($cronKey === '') {
    $cronKey = bin2hex(random_bytes(16));
    set_setting('cron_key', $cronKey);
}
$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cronUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'your-domain.com') . '/daily-run.php?key=' . $cronKey;
// Real server path to the endpoint, so the command cron is copy-paste ready.
$cronCmd  = '/usr/bin/php ' . APP_ROOT . '/daily-run.php ' . $cronKey . ' daily';

$drops   = drops_config($config);
$namecom = namecom_config($config);
$ai      = ai_config($config);
$mail    = mail_config($config);
$namecomOn = (new \Domainzs\NameComClient($namecom))->isConfigured();

layout_header('Settings', 'admin');
?>
<h1>Settings</h1>
<p class="sub">Saved to the database and immediately live — they override the defaults in config.php.</p>

<div class="panel">
    <h2 style="margin-top:0">⏰ Automation (cron)</h2>
    <p class="field-help" style="margin-top:0">Run this once a day to fetch the drop list, rate it, and build the Daily Recap.
    Two ways — pick one:</p>
    <label><strong>Option A — URL cron</strong> (easiest): call this URL once a day</label>
    <input class="copy-field" value="<?= e($cronUrl) ?>" readonly onclick="this.select()">
    <p class="field-help">In hPanel → Advanced → Cron Jobs, choose a "wget/URL" job (or paste
    <code>wget -q -O /dev/null "<?= e($cronUrl) ?>"</code> as a command). Keep this URL secret — the key protects it.</p>

    <label style="margin-top:14px"><strong>Option B — command cron</strong> (recommended — also does free RDAP availability): paste this exact command in hPanel → Cron Jobs</label>
    <input class="copy-field" value="<?= e($cronCmd) ?>" readonly onclick="this.select()">
    <p class="field-help">Schedule it once a day (e.g. minute 30, hour 6). The trailing <code>daily</code> is just a label.</p>

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="run_now">
            <button class="btn btn-scan" type="submit">▶️ Run the daily job now</button>
        </form>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="regen_cron_key">
            <button class="btn btn-sm" type="submit" onclick="return confirm('Generate a new key? Your old cron URL stops working until you update it.')">🔑 Regenerate key</button>
        </form>
    </div>
    <p class="field-help"><strong>▶️ Run now</strong> executes the whole pipeline immediately (fetch → rate → recap → email)
    and turns the Dashboard indicator green — a reliable manual trigger that needs no cron or URL.</p>
    <label class="checkbox" style="margin-top:10px"><input type="checkbox" name="auto_run" value="1" form="mainSettings" <?= setting('auto_run', '1') === '1' ? 'checked' : '' ?>>
        Auto-run the daily fetch from ordinary site visits (background, never slows a page)</label>
</div>

<div class="panel">
    <h2 style="margin-top:0">📣 Kit (ConvertKit) mailing list</h2>
    <p class="field-help" style="margin-top:0">When a member <strong>verifies their email</strong>, they're pushed to your Kit list and tagged,
    so your Kit broadcasts/automations can reach them. Paste a <strong>V4 API key</strong> from Kit → Settings → Developer.</p>
    <label>Kit API key (V4)</label>
    <input name="kit_api_key" type="password" value="<?= e(setting('kit_api_key', '')) ?>" autocomplete="new-password" placeholder="kit_xxx..." form="mainSettings">
    <div class="rf-row" style="margin-top:10px">
        <div><label>Tag ID to apply</label><input name="kit_tag_id" type="number" value="<?= e(setting('kit_tag_id', '27821773')) ?>" form="mainSettings"></div>
        <div class="rf-grow"><label>API base URL (optional — leave blank for Kit V4)</label><input name="kit_endpoint" value="<?= e(setting('kit_endpoint', '')) ?>" placeholder="https://api.kit.com/v4" form="mainSettings"></div>
    </div>
    <label class="checkbox" style="margin-top:10px"><input type="checkbox" name="kit_enabled" value="1" form="mainSettings" <?= setting('kit_enabled', '1') === '1' ? 'checked' : '' ?>>
        Push verified members to Kit (uncheck to pause the integration without losing the key)</label>

    <h3 style="margin:18px 0 4px;font-size:1rem">📣 Broadcast — email the daily recap to your Kit list</h3>
    <p class="field-help" style="margin-top:0">Each day's recap is turned into a Kit broadcast automatically. Choose whether it sits as a draft for you to review, or sends to subscribers on its own.</p>
    <div class="rf-row">
        <div>
            <label>Send mode</label>
            <select name="kit_broadcast" form="mainSettings">
                <?php $kbm = (string) setting('kit_broadcast', '0'); ?>
                <option value="0" <?= $kbm === '0' ? 'selected' : '' ?>>0 — Draft (review &amp; send in Kit)</option>
                <option value="1" <?= $kbm === '1' ? 'selected' : '' ?>>1 — Broadcast (send to subscribers automatically)</option>
            </select>
        </div>
        <div>
            <label>Send delay (minutes)</label>
            <input name="kit_send_after_minutes" type="number" min="0" value="<?= e(setting('kit_send_after_minutes', '0')) ?>" form="mainSettings">
        </div>
    </div>
    <p class="field-help" style="margin-top:4px">Delay applies only in Broadcast mode: <strong>0</strong> = send right after the recap is created, <strong>15</strong> = 15 minutes after. Drafts ignore it.</p>
    <label style="margin-top:10px">Subject (optional — tokens: <code>{pick}</code>, <code>{count}</code>, <code>{date}</code>)</label>
    <input name="kit_subject" value="<?= e(setting('kit_subject', '')) ?>" placeholder="Today's top dropped domains — {pick}" form="mainSettings">
    <label style="margin-top:10px">From email (optional — must be a verified Kit sending address)</label>
    <input name="kit_from_email" value="<?= e(setting('kit_from_email', '')) ?>" placeholder="daily@domainzs.com" form="mainSettings">

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="kit_test"><button class="btn btn-sm" type="submit">🔌 Test connection</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="kit_tags"><button class="btn btn-sm" type="submit">🏷️ List my tags (find the ID)</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="kit_backfill"><button class="btn btn-sm" type="submit" onclick="return confirm('Push all verified members who aren\'t on Kit yet?')">⤴️ Backfill verified members</button></form>
    </div>
    <?php $kitErr = (string) setting('kit_last_error', ''); if ($kitErr !== ''): ?>
    <p class="field-help" style="color:var(--red);margin-top:10px">Last Kit issue: <?= e($kitErr) ?></p>
    <?php endif; ?>
    <p class="field-help">Save the key with <strong>Save settings</strong> below first, then use <strong>Test connection</strong>. Your members tag is pre-filled (ID 27821773).</p>
</div>

<form method="post" class="stack" id="mainSettings">
    <?= csrf_field() ?>

    <div class="panel">
        <h2 style="margin-top:0">📡 Drop feed &amp; filter</h2>
        <div class="row">
            <div>
                <label>Provider</label>
                <select name="drops_provider">
                    <option value="mock" <?= !in_array($drops['provider'], ['url', 'whoisfreaks', 'whoisfreaks_free'], true) ? 'selected' : '' ?>>Mock (sample data)</option>
                    <option value="whoisfreaks_free" <?= $drops['provider'] === 'whoisfreaks_free' ? 'selected' : '' ?>>WhoisFreaks FREE daily list (no key)</option>
                    <option value="whoisfreaks" <?= $drops['provider'] === 'whoisfreaks' ? 'selected' : '' ?>>WhoisFreaks paid API</option>
                    <option value="url" <?= $drops['provider'] === 'url' ? 'selected' : '' ?>>URL feed (custom)</option>
                </select>
            </div>
            <div>
                <label>Min length</label>
                <input name="drops_min_len" type="number" min="1" max="63" value="<?= (int)$drops['min_len'] ?>">
            </div>
            <div>
                <label>Max length</label>
                <input name="drops_max_len" type="number" min="1" max="63" value="<?= (int)$drops['max_len'] ?>">
            </div>
            <div>
                <label>TLDs (comma-separated)</label>
                <input name="drops_tlds" value="<?= e($drops['tlds']) ?>" placeholder="com">
            </div>
            <div>
                <label>Max kept per fetch</label>
                <input name="drops_max_keep" type="number" min="10" max="10000" value="<?= (int)$drops['max_keep'] ?>">
            </div>
            <div>
                <label>Daily fetch pulls</label>
                <select name="drops_day_offset">
                    <option value="1" <?= (int)$drops['day_offset'] === 1 ? 'selected' : '' ?>>yesterday's list (last 24h — recommended)</option>
                    <option value="0" <?= (int)$drops['day_offset'] === 0 ? 'selected' : '' ?>>today's list</option>
                    <option value="2" <?= (int)$drops['day_offset'] === 2 ? 'selected' : '' ?>>2 days ago</option>
                </select>
            </div>
        </div>
        <div class="row" style="margin-top:12px">
            <label class="checkbox"><input type="checkbox" name="drops_no_hyphens" value="1" <?= !empty($drops['no_hyphens']) ? 'checked' : '' ?>> No hyphens (skip names containing "-")</label>
            <label class="checkbox"><input type="checkbox" name="drops_no_digits" value="1" <?= !empty($drops['no_digits']) ? 'checked' : '' ?>> No digits (skip names containing 0-9)</label>
        </div>
        <p class="field-help"><strong>WhoisFreaks FREE daily list</strong> needs no key — it pulls the ~10,000
        dropped/expired domains WhoisFreaks publishes each day (github.com/WhoisFreaks/daily-expired-and-dropped-domains).
        The paid API below covers the full ~400k/day.</p>
        <label>WhoisFreaks API key (used when provider is "WhoisFreaks paid API")</label>
        <input name="whoisfreaks_api_key" value="<?= e($drops['wf_api_key']) ?>" autocomplete="off"
               placeholder="from whoisfreaks.com → billing dashboard">
        <label>WhoisFreaks URL override (optional)</label>
        <input name="whoisfreaks_url" value="<?= e($drops['wf_url']) ?>"
               placeholder="only if your dashboard's download link differs — use {date} and {apiKey}">
        <p class="field-help">Default endpoint: <code>api.whoisfreaks.com/v1.0/whois/droppeddomains?whois=false&amp;date={date}&amp;apiKey=…</code>
        If WhoisFreaks gives you a different download link, paste it above with <code>{date}</code> and
        <code>{apiKey}</code> placeholders — no code change needed.</p>

        <label>Feed URL (used when provider is "URL feed")</label>
        <input name="drops_url" value="<?= e($drops['url']) ?>" placeholder="https://…/{date}.zip">
        <p class="field-help">Any URL returning one domain per line (txt/csv, zip/gzip supported). Date placeholders are
        replaced with the day being fetched: <code>{date}</code> → 2026-07-14 · <code>{date_ymd}</code> → 20260714 ·
        <code>{date_b64}</code> → base64 of "2026-07-14.zip" (the format WhoisDS links use).</p>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">🏷️ name.com API
            <?= $namecomOn ? '<span class="badge-st st-free">configured</span>' : '<span class="badge-st st-taken">not set</span>' ?></h2>
        <div class="row">
            <div>
                <label>name.com username</label>
                <input name="namecom_username" value="<?= e($namecom['username']) ?>" autocomplete="off">
            </div>
            <div class="rf-grow">
                <label>API token</label>
                <input name="namecom_token" type="password" value="<?= e($namecom['token']) ?>" autocomplete="new-password" placeholder="paste your API token">
            </div>
        </div>
        <label class="checkbox"><input type="checkbox" name="namecom_test" value="1" <?= $namecom['test'] ? 'checked' : '' ?>>
            Use the test environment (api.dev.name.com — needs its own token)</label>
        <p class="field-help">Create a token at <strong>name.com → Account → Settings → API tokens</strong>
        (https://www.name.com/account/settings/api). When configured, each fetch bulk-checks the top drops through
        name.com — live availability plus the real registration price shown on the drop board. Without it, the app
        falls back to free RDAP checks (no prices).</p>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">📈 Moz — Domain Authority &amp; links
            <?= (new \Domainzs\MozClient(moz_config($config)))->isConfigured()
                ? '<span class="badge-st st-free">configured</span>' : '<span class="badge-st st-taken">not set</span>' ?></h2>
        <div class="row">
            <div>
                <label>Moz Access ID</label>
                <input name="moz_access_id" value="<?= e(moz_config($config)['access_id']) ?>" autocomplete="off">
            </div>
            <div class="rf-grow">
                <label>Moz Secret Key</label>
                <input name="moz_secret_key" type="password" value="<?= e(moz_config($config)['secret_key']) ?>" autocomplete="new-password">
            </div>
            <div>
                <label>Max Moz-checked per fetch</label>
                <input name="moz_max_per_fetch" type="number" min="0" max="200" value="<?= (int)(setting('moz_max_per_fetch', '25') ?? 25) ?>">
            </div>
        </div>
        <p class="field-help">Free credentials at moz.com/products/api. When set, the top drops of each fetch get
        <strong>Domain Authority</strong>, Page Authority, and <strong>linking root domains</strong> — an expired name
        with real backlinks is worth far more than its spelling. The per-fetch cap keeps you inside Moz's free
        monthly quota.</p>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">🧠 AI rating (optional)</h2>
        <div class="row">
            <div class="rf-grow">
                <label>Anthropic API key</label>
                <input name="ai_api_key" value="<?= e($ai['api_key']) ?>" placeholder="sk-ant-… (blank = heuristic mock)">
            </div>
            <div>
                <label>Model</label>
                <input name="ai_model" value="<?= e($ai['model']) ?>">
            </div>
            <div>
                <label>Max AI-rated per fetch</label>
                <input name="ai_max_per_fetch" type="number" min="0" max="200" value="<?= (int)$ai['max_per_fetch'] ?>">
            </div>
        </div>
        <p class="field-help">Get a key at console.anthropic.com. With no key, the AI column uses heuristic comments so the UI still works.</p>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">✉️ Email</h2>
        <label class="checkbox"><input type="checkbox" name="mail_enabled" value="1" <?= $mail['enabled'] ? 'checked' : '' ?>> Send email notifications (offers + fetch digests)</label>
        <label class="checkbox"><input type="checkbox" name="mail_recap" value="1" <?= !empty($mail['recap']) ? 'checked' : '' ?>> Email the <strong>Daily Recap</strong> every morning (after the cron runs)</label>
        <div class="row">
            <div><label>To</label><input name="mail_to" type="email" value="<?= e($mail['to']) ?>"></div>
            <div><label>From</label><input name="mail_from" value="<?= e($mail['from']) ?>" placeholder="daily@domainzs.com"></div>
            <div><label>From name</label><input name="mail_from_name" value="<?= e($mail['from_name'] ?? 'domainzs') ?>"></div>
        </div>

        <h3 style="margin:18px 0 4px;font-size:1rem">📮 SMTP (recommended on Hostinger)</h3>
        <p class="field-help" style="margin-top:0">PHP <code>mail()</code> is often silently dropped on shared hosting.
        Send through your real mailbox instead — for the <code>daily@domainzs.com</code> account use host
        <code>smtp.hostinger.com</code>, port <code>465</code> (SSL), username = the full email, password = the mailbox password.</p>
        <div class="row">
            <div class="rf-grow"><label>SMTP host</label><input name="mail_smtp_host" value="<?= e($mail['smtp']['host'] ?? '') ?>" placeholder="smtp.hostinger.com"></div>
            <div><label>Port</label><input name="mail_smtp_port" type="number" value="<?= (int)($mail['smtp']['port'] ?? 465) ?>"></div>
            <div><label>Security</label>
                <select name="mail_smtp_secure">
                    <?php foreach (['ssl' => 'SSL (465)', 'tls' => 'STARTTLS (587)', 'none' => 'None'] as $v => $lbl): ?>
                    <option value="<?= $v ?>" <?= ($mail['smtp']['secure'] ?? 'ssl') === $v ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row">
            <div class="rf-grow"><label>SMTP username</label><input name="mail_smtp_user" value="<?= e($mail['smtp']['user'] ?? '') ?>" autocomplete="off" placeholder="daily@domainzs.com"></div>
            <div class="rf-grow"><label>SMTP password</label><input name="mail_smtp_pass" type="password" value="<?= e($mail['smtp']['pass'] ?? '') ?>" autocomplete="new-password"></div>
        </div>
        <p class="field-help">The morning recap email is sent once per day by the cron. Preview it now with
        <strong>Send test email</strong> on the <a href="/superadmin/dailyrecap.php">Daily Recap</a> page — it shows the exact SMTP result.</p>
    </div>

    <div class="panel">
        <h2 style="margin-top:0">🔗 Site URL</h2>
        <p class="sub" style="margin-top:0">Your public site address — used to build links in emails (welcome, reset, daily recap). Set this so email buttons always work, even when sent from cron.</p>
        <label>Site URL</label>
        <input name="site_url" value="<?= e(setting('site_url', '')) ?>" placeholder="https://domainzs.com">
        <label style="margin-top:12px">Public contact email (shown on Privacy / Terms / Contact pages)</label>
        <input name="contact_email" value="<?= e(setting('contact_email', '')) ?>" placeholder="support@domainzs.com">
    </div>

    <div class="panel">
        <h2 style="margin-top:0">🏠 Homepage copy</h2>
        <label>Hero title</label>
        <input name="hero_title" value="<?= e(setting('hero_title', 'The best dropped 9-letter .coms — found and rated for you, daily.')) ?>">
        <label>Hero subtitle</label>
        <input name="hero_subtitle" value="<?= e(setting('hero_subtitle', 'domainzs pulls every freshly dropped domain, keeps the 9-character .coms, and scores each one for brandability and resale value — so you only look at names worth registering.')) ?>">
        <label>Upgrade note (shown to free members on their Account page)</label>
        <input name="upgrade_note" value="<?= e(setting('upgrade_note', 'To upgrade: reply to your welcome email or contact the site owner — your account is activated the same day.')) ?>">
    </div>

    <div class="panel">
        <h2 style="margin-top:0">🚀 Growth &amp; activation</h2>
        <p class="sub" style="margin-top:0">Free member access limits and the new-member welcome bonus.</p>
        <label>Free daily domain limit (how many ranked drops a free member sees)</label>
        <input name="free_daily_limit" type="number" min="0" value="<?= e(setting('free_daily_limit', '3')) ?>">
        <label style="display:block;margin-top:14px">
            <input type="checkbox" name="welcome_bonus_enabled" <?= setting('welcome_bonus_enabled', '1') === '1' ? 'checked' : '' ?>>
            Offer a new-member welcome bonus
        </label>
        <div class="rf-row" style="margin-top:10px">
            <div><label>Bonus domains unlocked</label><input name="welcome_bonus_count" type="number" min="1" value="<?= e(setting('welcome_bonus_count', '25')) ?>"></div>
            <div><label>Bonus duration (hours)</label><input name="welcome_bonus_hours" type="number" min="1" value="<?= e(setting('welcome_bonus_hours', '24')) ?>"></div>
        </div>
    </div>

    <button class="btn btn-primary" type="submit">Save settings</button>
</form>
<?php
layout_footer();
