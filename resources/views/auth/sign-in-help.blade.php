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
</dialog>

<script>
(() => {
  const drawer = document.getElementById('sign-in-help');
  document.querySelectorAll('[data-sign-in-help]').forEach((trigger) => {
    trigger.addEventListener('click', () => drawer.showModal());
  });
  drawer.querySelector('[data-sign-in-help-close]').addEventListener('click', () => drawer.close());
})();
</script>
