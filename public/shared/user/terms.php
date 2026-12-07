
<?php
require_once __DIR__ . '/../../../app/Support/system/navigation.php';

error_reporting(E_ALL);
?>





<?php if (session_status() === PHP_SESSION_NONE) {
    session_start();
} ?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>

  <title>ATIERA — Terms &amp; Conditions</title>
<link rel="icon" href="<?= app_url() ?>/picture/logo2.png">

<?php include __DIR__ . '/../../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= app_url() ?>/assets/css/legal.css">
</head>
<body class="legal-page">
  <a class="legal-skip-link" href="#legal-document">Skip to content</a>
  <div class="legal-masthead" id="top">
    <header class="legal-header">
      <a class="legal-brand" href="<?= app_url() ?>/" aria-label="ATIERA home">
        <img src="<?= app_url() ?>/picture/logo.png" alt="ATIERA Hotel and Restaurant">
      </a>
      <nav class="legal-nav" aria-label="Legal pages">
        <a href="privacy-policy.php">Privacy Policy</a>
        <a href="terms.php" aria-current="page">Terms &amp; Conditions</a>
      </nav>
    </header>
    <div class="legal-hero">
      <div class="legal-eyebrow">ATIERA Legal Center</div>
      <h1>Terms &amp; Conditions</h1>
      <p class="legal-hero-copy">The terms for using ATIERA’s public services, booking requests, accounts, and team workspace.</p>
      <div class="legal-updated"><span>Last updated</span><time datetime="2026-11-27">November 27, 2026</time></div>
    </div>
  </div>

  <div class="legal-content-wrap" id="legal-content">
    <div class="legal-layout">
      <aside class="legal-toc" aria-label="Terms and Conditions sections">
        <p class="legal-toc-title">On this page</p>
        <nav aria-label="Terms and Conditions contents">
          <a href="#using-services"><span>01</span><span>Using ATIERA services</span></a>
          <a href="#booking-requests"><span>02</span><span>Booking requests</span></a>
          <a href="#accounts"><span>03</span><span>Accounts and accurate information</span></a>
          <a href="#acceptable-use"><span>04</span><span>Acceptable use</span></a>
          <a href="#privacy-services"><span>05</span><span>Privacy and connected services</span></a>
          <a href="#availability"><span>06</span><span>Information and service availability</span></a>
          <a href="#staff-tools"><span>07</span><span>Staff tools and automated assistance</span></a>
          <a href="#updates-contact"><span>08</span><span>Updates and contact</span></a>
        </nav>
        <a class="legal-toc-switch" href="privacy-policy.php">Also see<br><strong>Privacy Policy →</strong></a>
      </aside>

      <main class="legal-document" id="legal-document" tabindex="-1">
        <div class="legal-intro">
          <p>These terms apply to ATIERA’s public hotel and restaurant website, room and table request services, careers portal, optional guest and applicant accounts, and the internal ATIERA workspace. Some services may also have booking, employment, application, event, supplier, or other separate terms that apply to that particular relationship.</p>
        </div>

    <h2 id="using-services">1. Using ATIERA services</h2>
    <p>Guests and customers may browse public information, submit room or table requests, provide feedback, and use optional accounts where available. Applicants may use the careers service to submit and track applications. Employees, suppliers, and other authorized users may use the workspace features assigned to them. You must use only the services and records you are authorized to access.</p>

    <h2 id="booking-requests">2. Booking requests</h2>
    <p>Submitting an online room or table form sends a request; it does not itself confirm a reservation, guarantee availability, or create an online charge. The hotel or restaurant will review the request and contact you to confirm, decline, or discuss the details. Any deposit, cancellation, no-show, event, or stay conditions will be communicated through the applicable booking confirmation or separate agreement. Check booking dates, guest counts, contact details, and special requests before submitting.</p>

    <h2 id="accounts">3. Accounts and accurate information</h2>
    <ul>
      <li>Provide accurate information and update it when it changes.</li>
      <li>Keep passwords and verification links private; tell ATIERA promptly if you suspect unauthorized account use.</li>
      <li>Guest accounts are optional. A verified guest account shows bookings associated with its verified email address; do not use another person’s email or account without permission.</li>
      <li>Staff and other workspace accounts are assigned for authorized work and may not be shared or used to access information outside your role.</li>
    </ul>

    <h2 id="acceptable-use">4. Acceptable use</h2>
    <p>Do not interfere with the services, bypass security, submit false or unlawful information, attempt to access another person’s account or records, upload harmful content, or use personal data you see in the workspace for an unrelated purpose. ATIERA may restrict access and investigate suspected misuse, subject to applicable law and employment procedures.</p>

    <h2 id="privacy-services">5. Privacy and connected services</h2>
    <p>Personal information is handled as described in the <a href="privacy-policy.php" class="underline">Privacy Policy</a> and applicable law, including the Data Privacy Act of 2012. Some features use external services for email, sign-in security, facial verification, staff AI assistance, maps, or staff notifications. Their processing is described in the Privacy Policy and may also be governed by those providers’ terms.</p>

    <h2 id="availability">6. Information and service availability</h2>
    <p>We try to keep service descriptions, prices, schedules, menus, and availability current, but they can change and may contain errors. A booking is subject to the details confirmed by ATIERA. Services may be unavailable during maintenance, updates, or technical interruptions. ATIERA may change or discontinue a feature when reasonably needed for operations, security, or legal compliance.</p>

    <h2 id="staff-tools">7. Staff tools and automated assistance</h2>
    <p>Internal tools are for work purposes and are governed by assigned permissions and applicable workplace policies. ATIERAbot provides assistance and may make mistakes; staff must check important answers and follow the approved human review and confirmation steps. It does not replace decisions by authorized people about hiring, pay, discipline, leave, bookings, or other matters.</p>

    <h2 id="updates-contact">8. Updates and contact</h2>
    <p>We may update these terms when services or requirements change. The version shown on this page applies from its stated update date, subject to any separate agreement or rights provided by law. For guest or customer questions, use ATIERA’s official hotel contact channels; applicants and employees may contact HR, and workspace access matters may be raised with the system administrator.</p>

        <footer class="legal-document-footer">
          <span>© 2026 ATIERA BSIT 4101 CLUSTER 1</span>
          <a href="#top">Back to top ↑</a>
        </footer>
      </main>
    </div>
  </div>
  <footer class="legal-site-footer">ATIERA Hotel &amp; Restaurant · Privacy and service information</footer>
</body>
</html>
