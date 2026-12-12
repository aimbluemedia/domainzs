<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/layout.php';

$contact = setting('contact_email', 'support@domainzs.com');
layout_header('Contact', 'public');
?>
<div class="legal">
    <h1>Contact us</h1>
    <p>We'd love to hear from you — questions, feedback, account help, or press.</p>

    <div class="panel" style="max-width:520px">
        <h2 style="margin-top:0">Email</h2>
        <p><a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a></p>
        <p class="sub">We typically reply within one business day. For account or billing questions,
        include the email address on your account.</p>
    </div>

    <p class="sub" style="margin-top:18px">domainzs — a domain-discovery research tool. See our
    <a href="/privacy.php">Privacy Policy</a> and <a href="/terms.php">Terms of Service</a>.</p>
</div>
<?php
layout_footer();
