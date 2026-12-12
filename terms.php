<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

$contact = setting('contact_email', 'support@domainzs.com');
layout_header('Terms of Service', 'public');
?>
<div class="legal">
    <h1>Terms of Service</h1>
    <p class="sub">Last updated: <?= date('F j, Y') ?></p>

    <p>By creating an account or using domainzs, you agree to these terms. If you do not agree, please do not use the service.</p>

    <h2>What domainzs is</h2>
    <p>domainzs is a research tool that compiles publicly dropped and expired domain names and provides
    automated, AI-assisted scores and estimates to help you discover opportunities. It is an information
    service — we are not a domain registrar and we do not sell the dropped domains we list.</p>

    <h2>Estimates are not guarantees</h2>
    <p>All domain scores, estimated values (wholesale or end-user), and availability indicators are
    <strong>automated estimates</strong>, not verified appraisals, comparable sales, or guarantees. They may be
    inaccurate or out of date. A domain shown as available may already be registered by the time you check.
    <strong>Domain investing carries risk and we do not guarantee any profit, resale, or outcome.</strong>
    You are solely responsible for your own research and purchasing decisions.</p>

    <h2>Your account</h2>
    <ul>
        <li>Provide accurate information and keep your password secure.</li>
        <li>You are responsible for activity under your account.</li>
        <li>Don't abuse the service, scrape it at scale, attempt to bypass access limits, or use it unlawfully.</li>
    </ul>

    <h2>Memberships</h2>
    <p>Free and paid (Pro) memberships are offered. Paid features and pricing are described on the site and
    may change with notice. We may suspend or terminate accounts that violate these terms.</p>

    <h2>Limitation of liability</h2>
    <p>The service is provided "as is", without warranties of any kind. To the maximum extent permitted by law,
    domainzs is not liable for any losses arising from your use of the service or reliance on its estimates.</p>

    <h2>Changes</h2>
    <p>We may update these terms; continued use after changes means you accept them.</p>

    <h2>Contact</h2>
    <p>Questions? Email <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.</p>
</div>
<?php
layout_footer();
