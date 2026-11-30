
<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

error_reporting(E_ALL);
?>





<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>

  <title>ATIERA — Privacy Policy</title>
<link rel="icon" href="<?= hr3_url() ?>/picture/logo2.png">

<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= hr3_url() ?>/assets/css/legal.css">
</head>
<body class="legal-page">
  <a class="legal-skip-link" href="#legal-document">Skip to content</a>
  <div class="legal-masthead" id="top">
    <header class="legal-header">
      <a class="legal-brand" href="<?= hr3_url() ?>/" aria-label="ATIERA home">
        <img src="<?= hr3_url() ?>/picture/logo.png" alt="ATIERA Hotel and Restaurant">
      </a>
      <nav class="legal-nav" aria-label="Legal pages">
        <a href="privacyPolicy.php" aria-current="page">Privacy Policy</a>
        <a href="terms.php">Terms &amp; Conditions</a>
      </nav>
    </header>
    <div class="legal-hero">
      <div class="legal-eyebrow">ATIERA Legal Center</div>
      <h1>Privacy Policy</h1>
      <p class="legal-hero-copy">How we handle personal information across ATIERA’s hotel, restaurant, careers, and team services.</p>
      <div class="legal-updated"><span>Last updated</span><time datetime="2026-11-27">November 27, 2026</time></div>
    </div>
  </div>

  <div class="legal-content-wrap" id="legal-content">
    <div class="legal-layout">
      <aside class="legal-toc" aria-label="Privacy Policy sections">
        <p class="legal-toc-title">On this page</p>
        <nav aria-label="Privacy Policy contents">
          <a href="#personal-data"><span>01</span><span>Personal data we handle</span></a>
          <a href="#why-we-use-data"><span>02</span><span>Why we use the data</span></a>
          <a href="#who-receives-data"><span>03</span><span>Who may receive information</span></a>
          <a href="#booking-choices"><span>04</span><span>Booking and account choices</span></a>
          <a href="#retention-protection"><span>05</span><span>Retention and protection</span></a>
          <a href="#privacy-rights"><span>06</span><span>Your privacy rights</span></a>
          <a href="#contact-updates"><span>07</span><span>Contact and updates</span></a>
        </nav>
        <a class="legal-toc-switch" href="terms.php">Also see<br><strong>Terms &amp; Conditions →</strong></a>
      </aside>

      <main class="legal-document" id="legal-document" tabindex="-1">
        <div class="legal-intro">
          <p>This notice covers the ATIERA Hotel &amp; Restaurant workspace and public services, including the careers portal, hotel and restaurant booking website, guest accounts, and staff systems used for hotel operations, human resources, administration, finance, and logistics. It applies when you are an applicant, employee, guest, diner, event or business customer, supplier, visitor, or an authorized user of the workspace.</p>
        </div>

    <h2 id="personal-data">1. Personal data we handle</h2>
    <ul>
      <li><strong>Guests and customers:</strong> name, email, mobile number, booking dates, party size, room or restaurant requests, stay and service records, feedback, and messages you choose to send. A room or table request can be made without a customer account; a verified account can show requests associated with its email.</li>
      <li><strong>Applicants:</strong> contact details, application answers, employment history, interview and hiring records, resume and other files you submit, and pre-employment requirements when requested.</li>
      <li><strong>Employees and authorized users:</strong> account and contact details, job and department information, schedules, attendance, leave, performance, training, claims, payroll and benefit records, and government or financial details needed for employment administration.</li>
      <li><strong>Suppliers, business contacts and visitors:</strong> contact details and records needed to manage purchasing, invoices, contracts, deliveries, facilities, events, and visitor access.</li>
      <li><strong>System and security records:</strong> sign-in and audit events; the page a staff member has open right now (only the latest page is kept, it is replaced when they open another one and deleted when they sign out, and only management sees it on the Live Office); device or browser information, and information submitted to security checks. If facial verification is enabled, a face image may be sent to Face++ for comparison as part of that feature.</li>
      <li><strong>ATIERAbot:</strong> if an employee uses the AI assistant, the question, recent conversation and limited role-scoped information needed to answer it may be processed by Groq. The assistant’s staff interface explains what it sends.</li>
    </ul>

    <h2 id="why-we-use-data">2. Why we use the data</h2>
    <p>We use information to respond to booking and event requests; manage reservations, stays, dining, feedback and customer support; recruit and onboard staff; administer employment, payroll, scheduling, attendance, benefits and training; operate purchasing, finance, facilities and visitor services; protect accounts and prevent misuse; meet legal duties; and answer questions or resolve disputes. Processing is based on the lawful basis that applies to the activity, which may include fulfilling a request or agreement, a legal obligation, legitimate interests, or consent where required.</p>

    <h2 id="who-receives-data">3. Who may receive information</h2>
    <p>Access is limited to authorized ATIERA personnel and service providers who need the information for their assigned work. Depending on the feature used, information may be processed by email and hosting providers, Google reCAPTCHA for staff sign-in security, Face++ for enabled facial verification, Groq for the staff AI assistant, or Discord for staff notifications when that option is connected. A link you choose to open, such as Google Maps, is subject to that provider’s own privacy terms. We may also disclose information to public authorities or other parties where the law requires it or where needed to protect people, rights, or property. We do not sell personal information.</p>

    <h2 id="booking-choices">4. Booking and account choices</h2>
    <p>Online room and table submissions are requests. Staff confirm or decline them, and no online payment is taken through the booking request form. You can check a request using its reference number and booking email, or create a guest account and verify your email to see requests linked to it. Creating an account is optional and is not required to make a booking request.</p>

    <h2 id="retention-protection">5. Retention and protection</h2>
    <p>We keep each category of information for the period needed for its stated purpose, applicable legal and recordkeeping duties, security, and the handling of claims or disputes. Retention differs by record type; some system records have configurable limits, and rejected or withdrawn applicant records are configured for deletion after one year when the retention process is run. We use safeguards such as authenticated access, role and permission checks, restricted file access, and security logging. No online system can guarantee absolute security.</p>

    <h2 id="privacy-rights">6. Your privacy rights</h2>
    <p>Subject to the Data Privacy Act of 2012 and its rules, you may ask to be informed about processing, access or correct your information, object to certain processing, request erasure or blocking where allowed, request data portability where applicable, or raise a complaint. Some requests may be limited where the law permits or requires us to retain a record. We may need to verify your identity before responding.</p>

    <h2 id="contact-updates">7. Contact and updates</h2>
    <p>For a privacy request, use ATIERA’s official hotel contact channels and ask for the person responsible for privacy matters. Employees and applicants may also contact HR; guests may contact the hotel or restaurant using the contact details published on the official website. This notice may be updated as services, legal requirements, or data practices change.</p>

    <p class="legal-note">Before public production use, ATIERA should publish its legal operating entity, a direct Data Protection Officer or privacy contact, the applicable service-provider details, and a complete retention schedule.</p>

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
