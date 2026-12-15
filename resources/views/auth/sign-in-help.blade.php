@php
  $support = config('atiera.sign_in_support');
  $supportEmail = filter_var(trim((string) $support['email']), FILTER_VALIDATE_EMAIL);
  // A sample address left in .env (example.com, a .test domain, ...) would send people nowhere, so it is not shown.
  if ($supportEmail && preg_match('/@(?:[^@]+\.)?(?:example\.(?:com|net|org)|[^@.]+\.(?:example|test|invalid|localhost))$/i', $supportEmail)) {
      $supportEmail = false;
  }
  $supportPhone = trim((string) $support['phone']);
  $supportDial = preg_replace('/[^\d+]/', '', $supportPhone);
  $supportHours = trim((string) $support['hours']);
@endphp

{{-- Opened by any [data-sign-in-help] button on the sign-in page. Two views: help cards, then the request to IT. --}}
<dialog id="sign-in-help" class="sign-in-help-drawer" aria-labelledby="sign-in-help-title" aria-describedby="sign-in-help-subtitle">
  <div class="sih-panel">
    <header class="sih-header">
      <button type="button" class="ui-icon-button sih-back" data-sih-back aria-label="Back to sign-in help" hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18 9 12l6-6" /></svg>
      </button>
      <div class="sih-heading">
        <h2 id="sign-in-help-title" data-sih-title>Need help signing in?</h2>
        <p id="sign-in-help-subtitle" data-sih-subtitle>Pick what's going on.</p>
      </div>
      <button type="button" class="ui-icon-button sih-close" data-sign-in-help-close aria-label="Close sign-in help" autofocus>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
      </button>
    </header>

    <div class="sih-body">
      <div class="sih-view" data-sih-view="help">
        <section class="sih-card" aria-labelledby="sih-password-title">
          <span class="sih-card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="3.5" /><path d="m10 13 9.5-9.5M17 6l2.5 2.5M14.5 8.5 16.5 10.5" /></svg>
          </span>
          <div class="sih-card-body">
            <h3 id="sih-password-title">Forgot your password?</h3>
            <a class="ui-button ui-button-primary sih-wide" href="{{ route('auth.forgot', absolute: false) }}">Reset your password</a>
            <p class="sih-hint">We'll email a reset link to your work email.</p>
          </div>
        </section>

        <section class="sih-card" aria-labelledby="sih-verify-title">
          <span class="sih-card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z" /><path d="m8.5 11.5 2.5 2.5 4.5-4.5" /></svg>
          </span>
          <div class="sih-card-body">
            <h3 id="sih-verify-title">Can't verify your sign-in?</h3>
            <ul class="sih-tips">
              <li>No email code? Check your spam folder, then choose <strong>Send a new code</strong> on the verification screen.</li>
              <li>Lost your authenticator app? Choose <strong>Use a recovery code instead</strong> and enter one of your saved codes.</li>
            </ul>
          </div>
        </section>

        <section class="sih-card" aria-labelledby="sih-contact-title">
          <span class="sih-card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2" /><path d="M4 14a2 2 0 0 1 2-2h1v6H6a2 2 0 0 1-2-2v-2ZM20 14a2 2 0 0 0-2-2h-1v6h1a2 2 0 0 0 2-2v-2Z" /><path d="M17 18v.5a2.5 2.5 0 0 1-2.5 2.5H12" /></svg>
          </span>
          <div class="sih-card-body">
            <h3 id="sih-contact-title">Still locked out?</h3>
            @if ($supportEmail || $supportDial)
              <p>Contact the IT helpdesk for help with your account.</p>
              <div class="sih-contact">
                @if ($supportEmail)
                  <a class="sih-contact-row" href="mailto:{{ $supportEmail }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3.5 6.5 8.5 6 8.5-6" /></svg>
                    <span>{{ $supportEmail }}</span>
                  </a>
                @endif
                @if ($supportDial)
                  <a class="sih-contact-row" href="tel:{{ $supportDial }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z" /></svg>
                    <span>{{ $supportPhone }}</span>
                  </a>
                @endif
                @if ($supportHours !== '')
                  <div class="sih-contact-row sih-contact-hours">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
                    <span>{{ $supportHours }}</span>
                  </div>
                @endif
              </div>
            @else
              <p>Ask your supervisor for the IT helpdesk contact, or send IT a request here.</p>
            @endif
            <button type="button" class="ui-button ui-button-secondary sih-wide" data-sih-open-request>Send a request to IT</button>
          </div>
        </section>
      </div>

      <div class="sih-view" data-sih-view="request" hidden>
        <form class="sih-form" data-sign-in-help-form action="{{ route('sign-in-help.send', absolute: false) }}" method="post" novalidate>
          @csrf
          <div class="sih-alert" role="alert" data-sih-error hidden></div>
          <div class="sih-field">
            <label for="sih-name">Your name</label>
            <input id="sih-name" type="text" name="name" maxlength="120" autocomplete="name" required>
          </div>
          <div class="sih-field">
            <label for="sih-contact">Work email or phone number</label>
            <input id="sih-contact" type="text" name="contact" maxlength="190" autocomplete="email" required>
          </div>
          <div class="sih-field">
            <label for="sih-issue">What is the problem?</label>
            <select id="sih-issue" name="issue" required>
              <option value="">Choose one</option>
              @foreach (\App\Shared\Helpdesk\SignInHelpService::ISSUES as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="sih-field">
            <div class="sih-label-row">
              <label for="sih-message">Details (optional)</label>
              <span class="sih-counter" data-sih-counter aria-hidden="true">0/1000</span>
            </div>
            <textarea id="sih-message" name="message" rows="4" maxlength="1000" aria-describedby="sih-message-limit"></textarea>
            <span id="sih-message-limit" class="sih-sr-only">Up to 1,000 characters.</span>
          </div>
          <div class="sih-notice">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 20h20L12 3Z" /><path d="M12 10v4M12 17h.01" /></svg>
            <p>Never put a password or verification code in this form.</p>
          </div>
          <div class="sign-in-help-trap" aria-hidden="true">
            <label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
          </div>
          <button type="submit" class="ui-button ui-button-primary sih-wide sih-submit">
            <span class="sih-spinner" aria-hidden="true"></span>
            <span data-sih-submit-label>Send request</span>
          </button>
        </form>

        <div class="sih-success" data-sih-success hidden>
          <span class="sih-success-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>
          </span>
          <h3 tabindex="-1" data-sih-success-title>Request sent</h3>
          <p data-sih-success-message></p>
          <button type="button" class="ui-button ui-button-primary sih-wide" data-sign-in-help-close>Back to sign in</button>
        </div>
      </div>
    </div>

    <footer class="sih-footer">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z" /></svg>
      <span>Keep your password and verification codes private.</span>
    </footer>
  </div>
</dialog>

<script>
(() => {
  const drawer = document.getElementById('sign-in-help');
  const $ = (selector) => drawer.querySelector(selector);
  const title = $('[data-sih-title]');
  const subtitle = $('[data-sih-subtitle]');
  const back = $('[data-sih-back]');
  const openRequest = $('[data-sih-open-request]');
  const form = $('[data-sign-in-help-form]');
  const errorBox = $('[data-sih-error]');
  const success = $('[data-sih-success]');
  const submit = form.querySelector('[type="submit"]');
  const submitLabel = $('[data-sih-submit-label]');
  const message = form.querySelector('textarea[name="message"]');
  const counter = $('[data-sih-counter]');
  let opener = null;

  const texts = {
    help: ['Need help signing in?', "Pick what's going on."],
    request: ['Send a request to IT', 'IT will contact you to sort out your account.'],
  };

  function show(view) {
    drawer.querySelectorAll('[data-sih-view]').forEach((el) => { el.hidden = el.dataset.sihView !== view; });
    [title.textContent, subtitle.textContent] = texts[view];
    back.hidden = view === 'help';
    $('.sih-body').scrollTop = 0;
  }

  function resetRequest() {
    form.hidden = false;
    success.hidden = true;
    errorBox.hidden = true;
    errorBox.textContent = '';
    counter.textContent = '0/1000';
  }

  function fail(text) {
    errorBox.textContent = text;
    errorBox.hidden = false;
  }

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-sign-in-help]');
    if (!trigger) return;
    opener = trigger;
    show('help');
    drawer.showModal();
  });
  drawer.querySelectorAll('[data-sign-in-help-close]').forEach((button) => button.addEventListener('click', () => drawer.close()));
  // A click on the dimmed area lands on the <dialog> itself; the panel fills the dialog, so clicks inside never do.
  drawer.addEventListener('click', (event) => { if (event.target === drawer) drawer.close(); });
  drawer.addEventListener('close', () => {
    if (!success.hidden) { form.reset(); resetRequest(); }
    show('help');
    if (opener && document.contains(opener)) opener.focus();
  });

  openRequest.addEventListener('click', () => {
    show('request');
    form.querySelector('input[name="name"]').focus();
  });
  back.addEventListener('click', () => {
    show('help');
    openRequest.focus();
  });
  message.addEventListener('input', () => { counter.textContent = `${message.value.length}/1000`; });

  // Send without leaving the sign-in screen.
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    errorBox.hidden = true;
    const missing = [...form.querySelectorAll('[required]')].find((field) => field.value.trim() === '');
    if (missing) {
      fail(`Fill in "${form.querySelector(`label[for="${missing.id}"]`).textContent}".`);
      missing.focus();
      return;
    }
    submit.disabled = true;
    submit.classList.add('is-sending');
    submitLabel.textContent = 'Sending…';
    try {
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
      const result = await response.json().catch(() => ({}));
      if (response.ok && result.success) {
        form.reset();
        counter.textContent = '0/1000';
        form.hidden = true;
        $('[data-sih-success-message]').textContent = result.message;
        success.hidden = false;
        $('[data-sih-success-title]').focus();
      } else {
        fail(response.status === 419 ? 'This page has expired. Reload it and try again.'
          : (result.message || 'The request could not be sent. Try again.'));
      }
    } catch {
      fail('The request could not be sent. Check your connection and try again.');
    } finally {
      submit.disabled = false;
      submit.classList.remove('is-sending');
      submitLabel.textContent = 'Send request';
    }
  });
})();
</script>
