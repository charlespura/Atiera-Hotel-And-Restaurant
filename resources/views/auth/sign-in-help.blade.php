@php
  $support = config('atiera.sign_in_support');
  $supportEmail = filter_var(trim((string) $support['email']), FILTER_VALIDATE_EMAIL);
  $supportPhone = trim((string) $support['phone']);
  $supportDial = preg_replace('/[^\d+]/', '', $supportPhone);
  $supportHours = trim((string) $support['hours']);
@endphp

<dialog id="sign-in-help" class="sign-in-help-drawer" aria-labelledby="sign-in-help-title">
  <header class="sign-in-help-header">
    <h2 id="sign-in-help-title">Need help signing in?</h2>
    <button type="button" class="ui-icon-button" data-sign-in-help-close aria-label="Close sign-in help" autofocus>
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path d="m6 6 12 12M18 6 6 18" />
      </svg>
    </button>
  </header>

  <section>
    <h3>Forgot your password?</h3>
    <p><a href="{{ route('auth.forgot', absolute: false) }}">Reset your password</a> using your work email.</p>
  </section>

  <section>
    <h3>Can't verify your sign-in?</h3>
    <p>For an email code, check your spam folder, then choose <strong>Send a new code</strong> on the verification screen.</p>
    <p class="mt-2">If you lost access to your authenticator app, choose <strong>Use a recovery code instead</strong> and enter one of your saved codes.</p>
  </section>

  <section>
    <h3>Still locked out?</h3>
    @if ($supportEmail || $supportDial)
      <p>Contact the IT helpdesk for help with your account.</p>
      <div class="sign-in-help-contact">
        @if ($supportEmail)
          <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>
        @endif
        @if ($supportDial)
          <a href="tel:{{ $supportDial }}">{{ $supportPhone }}</a>
        @endif
        @if ($supportHours !== '')
          <span>{{ $supportHours }}</span>
        @endif
      </div>
    @else
      <p>Ask your supervisor for the IT helpdesk contact.</p>
    @endif
    <p class="mt-2">Keep your password and verification codes private.</p>
  </section>

  <section>
    <details>
      <summary>Send a request to IT</summary>
      <form class="sign-in-help-form" data-sign-in-help-form action="{{ route('sign-in-help.send', absolute: false) }}" method="post">
        @csrf
        <label>Your name
          <input type="text" name="name" maxlength="120" autocomplete="name" required>
        </label>
        <label>Work email or phone number
          <input type="text" name="contact" maxlength="190" autocomplete="email" required>
        </label>
        <label>What is the problem?
          <select name="issue" required>
            <option value="">Choose one</option>
            @foreach (\App\Shared\Helpdesk\SignInHelpService::ISSUES as $key => $label)
              <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <label>Details (optional)
          <textarea name="message" rows="3" maxlength="1000"></textarea>
        </label>
        <p>Never put a password or verification code in this form.</p>
        <div class="sign-in-help-trap" aria-hidden="true">
          <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>
        <button type="submit" class="ui-button ui-button-primary">Send request</button>
        <p class="sign-in-help-status" role="status" data-sign-in-help-status></p>
      </form>
    </details>
  </section>
</dialog>

<script>
(() => {
  const drawer = document.getElementById('sign-in-help');
  document.querySelectorAll('[data-sign-in-help]').forEach((trigger) => {
    trigger.addEventListener('click', () => drawer.showModal());
  });
  drawer.querySelector('[data-sign-in-help-close]').addEventListener('click', () => drawer.close());

  // Send without leaving the sign-in screen.
  const form = drawer.querySelector('[data-sign-in-help-form]');
  const status = form.querySelector('[data-sign-in-help-status]');
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    status.textContent = 'Sending…';
    try {
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
      const result = await response.json().catch(() => ({}));
      if (response.ok && result.success) {
        form.reset();
        status.textContent = result.message;
      } else {
        status.textContent = response.status === 419 ? 'This page has expired. Reload it and try again.'
          : (result.message || 'The request could not be sent. Try again.');
      }
    } catch {
      status.textContent = 'The request could not be sent. Check your connection and try again.';
    } finally {
      button.disabled = false;
    }
  });
})();
</script>
