<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

$contact = setting('contact_email', 'support@domainzs.com');
layout_header('Privacy Policy', 'public');
?>
<div class="legal">
    <h1>Privacy Policy</h1>
    <p class="sub">Last updated: <?= date('F j, Y') ?></p>

    <p>domainzs ("we", "us") operates a domain-discovery service that analyzes and rates publicly
    dropped and expired domain names. This policy explains what information we collect and how we use it.</p>

    <h2>Information we collect</h2>
    <ul>
        <li><strong>Account information</strong> — the username and email address you provide when you register, and a securely hashed password (we never store your password in plain text).</li>
        <li><strong>Preferences</strong> — your onboarding answers (goals, domain interests, budget) and email settings, used to personalize your dashboard.</li>
        <li><strong>Usage</strong> — basic activity such as domains you favorite and features you use, to provide the service and improve it.</li>
    </ul>

    <h2>How we use it</h2>
    <ul>
        <li>To provide and personalize the service (your dashboard, favorites, and recommendations).</li>
        <li>To send the emails you opt into (the daily domain report, account and security emails). You can change your email preferences any time in your account, or unsubscribe.</li>
        <li>To secure your account and prevent abuse.</li>
    </ul>

    <h2>Cookies</h2>
    <p>We use a single, essential session cookie to keep you signed in. We do not sell your data or use it for third-party advertising.</p>

    <h2>Service providers</h2>
    <p>We use third parties only to run the service — for example an email delivery provider to send your emails, and public domain-data sources to compile the drop list. These providers process data only to perform their function.</p>

    <h2>Data retention &amp; deletion</h2>
    <p>You can delete your account at any time by contacting us, and we will remove your personal information. We retain data only as long as needed to provide the service.</p>

    <h2>Security</h2>
    <p>Passwords are hashed, pages are served over HTTPS, and sensitive configuration is kept out of public reach. No method of transmission is 100% secure, but we take reasonable measures to protect your information.</p>

    <h2>Contact</h2>
    <p>Questions about this policy? Email <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.</p>
</div>
<?php
layout_footer();
