<?php
/**
 * Approve a sign-in (profile menu): let a new browser sign in to YOUR account, from a browser where you are signed in.
 *   Quick sign-in: type the 6-character code the new browser shows (shared/user/generate-quick-code.php).
 *   QR sign-in:    scan the QR code it shows with this phone's camera (shared/user/generate-qr-login.php).
 * Either way you first see "Is this you?" with the other browser's details (browser, IP address, how long ago),
 * then Approve or Deny. The new browser then signs in once (quick-login-redirect.php / qr-login-redirect.php).
 * Wrong codes are limited per session, so codes cannot be guessed from here.
 */
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/login-security.php';

require_once APP_ROOT . '/app/Support/system/db.php';
$db = hr_db(); // the shared connection (the sign-in helpers take a mysqli)
$me = (string) $_SESSION['user_id'];
$myName = (string) ($_SESSION['username'] ?? 'your account');

const QUICK_REVIEW_SECONDS = 120;
const QUICK_LOOKUP_LIMIT = 10; // wrong codes or QR scans per 10 minutes

/** The request waiting for Approve / Deny, or null. ['type' => 'code'|'qr', 'id', 'at']. */
function quick_review(): ?array
{
    $review = $_SESSION['quick_review'] ?? null;
    if (!is_array($review) || $review['at'] < time() - QUICK_REVIEW_SECONDS) {
        unset($_SESSION['quick_review']);
        return null;
    }
    return $review;
}

function quick_lookup_blocked(): bool
{
    $misses = array_filter($_SESSION['quick_misses'] ?? [], static fn ($t) => $t > time() - 600);
    $_SESSION['quick_misses'] = array_values($misses);
    return count($misses) >= QUICK_LOOKUP_LIMIT;
}

function quick_miss(): void
{
    $_SESSION['quick_misses'][] = time();
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'lookup_code' || $action === 'lookup_qr') {
            unset($_SESSION['quick_review']);
            if (quick_lookup_blocked()) {
                hr_flash('danger', 'Too many codes that did not match. Wait 10 minutes and try again.');
            } elseif ($action === 'lookup_code') {
                $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', hr_in('code')));
                $row = strlen($code) === 6 ? app_auth_one($db, 'SELECT id FROM quick_login_codes
                    WHERE code_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [hash('sha256', $code)]) : null;
                if ($row) {
                    $_SESSION['quick_review'] = ['type' => 'code', 'id' => $row['id'], 'at' => time()];
                } else {
                    quick_miss();
                    hr_flash('danger', 'That code is wrong or expired. Codes work for 2 minutes: ask for a new one on the other screen.');
                }
            } else {
                $payload = trim(hr_in('payload'));
                $token = str_starts_with($payload, 'HR3QRLOGIN:') ? substr($payload, strlen('HR3QRLOGIN:')) : '';
                $row = preg_match('/^[a-f0-9]{32}$/', $token) ? app_auth_one($db, 'SELECT id FROM qr_login_tokens
                    WHERE qr_token_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [hash('sha256', $token)]) : null;
                if ($row) {
                    $_SESSION['quick_review'] = ['type' => 'qr', 'id' => $row['id'], 'at' => time()];
                } else {
                    quick_miss();
                    hr_flash('danger', 'That QR code is not an ATIERA sign-in code, or it expired. Make a new one on the other screen.');
                }
            }
        } elseif ($action === 'approve' || $action === 'deny') {
            $review = quick_review();
            unset($_SESSION['quick_review']);
            if (!$review) {
                hr_flash('warning', 'That request expired. Ask for a new code on the other screen.');
            } else {
                $table = $review['type'] === 'qr' ? 'qr_login_tokens' : 'quick_login_codes';
                $changed = $action === 'approve'
                    ? app_auth_exec($db, "UPDATE $table SET used = 1, user_id = ?, approved_at = NOW()
                                           WHERE id = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW()", [$me, $review['id']])
                    : app_auth_exec($db, "UPDATE $table SET denied_at = NOW() WHERE id = ? AND used = 0 AND denied_at IS NULL", [$review['id']]);
                if (!$changed) {
                    hr_flash('warning', 'That request expired or was already answered.');
                } elseif ($action === 'approve') {
                    app_audit('auth.quick_signin.approved', ['module' => 'auth', 'target_user_id' => $me,
                        'description' => 'Approved a ' . ($review['type'] === 'qr' ? 'QR' : 'Quick') . ' sign-in for another browser']);
                    hr_flash('success', 'Approved. The other screen signs in to your account now.');
                } else {
                    app_audit('auth.quick_signin.denied', ['module' => 'auth', 'target_user_id' => $me,
                        'description' => 'Denied a ' . ($review['type'] === 'qr' ? 'QR' : 'Quick') . ' sign-in request']);
                    hr_flash('info', 'Denied. The other screen was told no.');
                }
            }
        }
    } catch (Throwable $error) {
        error_log('Approve a sign-in failed: ' . $error->getMessage());
        hr_flash('danger', 'Something went wrong. Please try again.');
    }
    hr_redirect(hr_self());
}

$review = quick_review();
$request = null;
if ($review) {
    $table = $review['type'] === 'qr' ? 'qr_login_tokens' : 'quick_login_codes';
    $request = app_auth_one($db, "SELECT requester_ip, requester_user_agent, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age,
                                         GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS left_seconds
                                    FROM $table WHERE id = ? AND used = 0 AND denied_at IS NULL AND expires_at > NOW()", [$review['id']]);
    if (!$request) {
        unset($_SESSION['quick_review']);
        $review = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Approve a sign-in'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Approve a sign-in'); ?>

<?php if ($review && $request): ?>
<section class="hr-card" style="max-width:640px">
  <div class="hr-card-title">Is this you? <small>Only approve if you are in front of that screen right now</small></div>
  <p>Approving signs in <strong>your account (<?= hr_e($myName) ?>)</strong> on:</p>
  <dl class="hr-kv">
    <dt>Browser</dt><dd><?= hr_e(app_auth_device_label((string) $request['requester_user_agent'])) ?></dd>
    <dt>IP address</dt><dd><?= hr_e($request['requester_ip'] ?: 'Unknown') ?><?= $request['requester_ip'] === app_auth_ip() ? ' <span class="hr-badge hr-badge-success">same network as this device</span>' : '' ?></dd>
    <dt>Asked</dt><dd><?= (int) $request['age'] ?> seconds ago · <?= $review['type'] === 'qr' ? 'QR code' : 'Quick sign-in code' ?></dd>
  </dl>
  <p class="hr-muted">If someone sent you this code or QR and asked you to approve it, press Deny: they are trying to get into your account.</p>
  <div class="hr-actions">
    <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><button class="ui-button ui-button-primary" name="action" value="approve" type="submit">Approve</button></form>
    <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><button class="ui-button ui-button-danger" name="action" value="deny" type="submit">Deny</button></form>
  </div>
  <p class="hr-muted">This question expires in <?= min((int) $request['left_seconds'], QUICK_REVIEW_SECONDS - (time() - $review['at'])) ?> seconds.</p>
</section>
<?php else: ?>
<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">Enter a code <small>The other screen shows it after "Quick sign in"</small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="lookup_code">
      <label class="hr-field"><span>6-character code</span>
        <input name="code" maxlength="6" required autocomplete="one-time-code" autocapitalize="characters" spellcheck="false"
               style="font-family:ui-monospace,monospace;font-size:1.4rem;letter-spacing:.4em;text-transform:uppercase" placeholder="ABC234"></label>
      <button class="ui-button ui-button-primary" type="submit">Continue</button>
    </form>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Scan QR code <small>The other screen shows it after "QR sign in"</small></div>
    <p class="hr-muted">Point this phone's camera at the code. You will see the other browser's details before anything happens.</p>
    <button type="button" class="ui-button ui-button-secondary" id="qrStart"><i data-lucide="scan-line"></i>Open camera</button>
    <div id="qrScanner" hidden style="margin-top:12px">
      <video id="qrVideo" playsinline muted style="width:100%;max-width:420px;border-radius:12px;background:#000"></video>
      <canvas id="qrCanvas" hidden></canvas>
      <p id="qrStatus" class="hr-muted" role="status">Starting the camera…</p>
      <button type="button" class="ui-button ui-button-secondary" id="qrStop">Stop camera</button>
    </div>
    <form method="post" id="qrForm" hidden><?= hr_csrf_field() ?><input type="hidden" name="action" value="lookup_qr"><input type="hidden" name="payload" id="qrPayload"></form>
  </section>
</div>
<?php endif; ?>

<script>
// Phone camera QR scanner: BarcodeDetector where the browser has it (Chrome, Android), otherwise jsQR (iPhone Safari).
(function () {
  const start = document.getElementById('qrStart');
  if (!start) return;
  const box = document.getElementById('qrScanner');
  const video = document.getElementById('qrVideo');
  const canvas = document.getElementById('qrCanvas');
  const status = document.getElementById('qrStatus');
  const form = document.getElementById('qrForm');
  let stream = null, timer = null, detector = null;

  function loadJsQr() {
    return new Promise((resolve, reject) => {
      if (window.jsQR) return resolve();
      const script = document.createElement('script');
      script.src = <?= json_encode(app_url('/assets/vendor/jsqr/jsQR.js')) ?>;
      script.onload = () => resolve();
      script.onerror = () => reject(new Error('The QR reader could not load.'));
      document.head.appendChild(script);
    });
  }

  function stop() {
    clearInterval(timer);
    timer = null;
    if (stream) stream.getTracks().forEach(track => track.stop());
    stream = null;
    video.srcObject = null;
    box.hidden = true;
    start.hidden = false;
  }

  function found(value) {
    if (!value || !value.startsWith('HR3QRLOGIN:')) {
      status.textContent = 'That is not an ATIERA sign-in code. Keep pointing at the code on the other screen.';
      return;
    }
    stop();
    document.getElementById('qrPayload').value = value;
    form.submit();
  }

  async function scan() {
    if (video.readyState < 2) return;
    if (detector) {
      try {
        const codes = await detector.detect(video);
        if (codes.length) found(codes[0].rawValue || '');
      } catch (error) { /* a frame that could not be read */ }
      return;
    }
    const width = video.videoWidth, height = video.videoHeight;
    if (!width || !height) return;
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    context.drawImage(video, 0, 0, width, height);
    const result = window.jsQR(context.getImageData(0, 0, width, height).data, width, height, { inversionAttempts: 'dontInvert' });
    if (result) found(result.data);
  }

  start.addEventListener('click', async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('This browser cannot open the camera here. Use the 6-character code instead.');
      return;
    }
    start.hidden = true;
    box.hidden = false;
    status.textContent = 'Starting the camera…';
    try {
      if ('BarcodeDetector' in window && (await BarcodeDetector.getSupportedFormats()).includes('qr_code')) {
        detector = new BarcodeDetector({ formats: ['qr_code'] });
      } else {
        await loadJsQr();
      }
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
      video.srcObject = stream;
      await video.play();
      status.textContent = 'Point the camera at the QR code on the other screen.';
      timer = setInterval(scan, 250);
    } catch (error) {
      stop();
      alert(error && error.name === 'NotAllowedError'
        ? 'Camera permission was refused. Allow the camera for this site, or use the 6-character code.'
        : 'The camera could not start (' + (error && error.message ? error.message : 'unknown error') + '). Use the 6-character code instead.');
    }
  });
  document.getElementById('qrStop').addEventListener('click', stop);
  window.addEventListener('pagehide', stop);
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
