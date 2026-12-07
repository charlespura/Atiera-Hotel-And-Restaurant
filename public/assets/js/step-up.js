(function () {
  'use strict';
  var token = document.querySelector('meta[name="csrf-token"]')?.content || '';
  var basePath = document.querySelector('meta[name="app-base-path"]')?.content || '';
  var confirmedUntil = (Number(document.querySelector('meta[name="step-up-until"]')?.content || 0) * 1000) || 0;
  var waitingForm = null;
  var waitingSubmitter = null;
  var waitingUrl = null;
  var waitingLink = null;
  var waitingPurpose = 'a sensitive action';
  var busy = false;

  function request(action, payload) {
    return fetch(basePath + '/shared/user/step-up.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token, 'Accept': 'application/json' },
      body: JSON.stringify(Object.assign({ action: action }, payload || {}))
    }).then(function (response) { return response.json(); });
  }
  function b64ToBytes(value) {
    var raw = atob(value.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - value.length % 4) % 4));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out.buffer;
  }
  function bytesToB64(value) {
    var bytes = new Uint8Array(value), raw = '';
    bytes.forEach(function (b) { raw += String.fromCharCode(b); });
    return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }
  function show() {
    var modal = document.getElementById('step-up-modal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'step-up-modal';
      modal.className = 'ui-modal ui-modal-confirm hidden';
      modal.setAttribute('data-ui-modal', '');
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');
      modal.innerHTML = '<div class="ui-modal-panel"><h2>Confirm it’s you</h2><p>Enter your password or use a passkey to continue.</p><label class="hr-field"><span>Password</span><input type="password" autocomplete="current-password" data-step-up-password></label><p class="hr-alert hr-alert-danger hidden" data-step-up-error></p><div class="ui-modal-footer"><button type="button" class="ui-button ui-button-secondary" data-ui-modal-close>Cancel</button><button type="button" class="ui-button ui-button-secondary" data-step-up-passkey>Use passkey</button><button type="button" class="ui-button ui-button-primary" data-step-up-password-submit>Confirm</button></div></div>';
      document.body.appendChild(modal);
      modal.querySelector('[data-ui-modal-close]').addEventListener('click', close);
      modal.querySelector('[data-step-up-password-submit]').addEventListener('click', confirmPassword);
      modal.querySelector('[data-step-up-passkey]').addEventListener('click', confirmPasskey);
      modal.querySelector('[data-step-up-password]').addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); confirmPassword(); } });
    }
    modal.classList.remove('hidden');
    var error = modal.querySelector('[data-step-up-error]');
    if (error) { error.textContent = ''; error.classList.add('hidden'); }
    window.setTimeout(function () { modal.querySelector('[data-step-up-password]').focus(); }, 0);
  }
  function close() {
    var modal = document.getElementById('step-up-modal');
    if (modal) {
      modal.classList.add('hidden');
      modal.querySelector('[data-step-up-password]').value = '';
      var error = modal.querySelector('[data-step-up-error]');
      if (error) { error.textContent = ''; error.classList.add('hidden'); }
    }
    waitingForm = null;
    waitingSubmitter = null;
    waitingUrl = null;
    waitingLink = null;
    waitingPurpose = 'a sensitive action';
  }
  function fail(message) {
    var error = document.querySelector('[data-step-up-error]');
    if (error) { error.textContent = message || 'Could not confirm your identity.'; error.classList.remove('hidden'); }
    busy = false;
  }
  function resume(result) {
    if (!result || !result.ok) return fail(result && result.message);
    confirmedUntil = (Number(result.expires_at || 0) * 1000) || Date.now() + 300000;
    var formToResume = waitingForm, submitterToResume = waitingSubmitter;
    var urlToResume = waitingUrl, linkToResume = waitingLink;
    var modal = document.getElementById('step-up-modal');
    if (modal) {
      modal.classList.add('hidden');
      modal.querySelector('[data-step-up-password]').value = '';
      var error = modal.querySelector('[data-step-up-error]');
      if (error) { error.textContent = ''; error.classList.add('hidden'); }
    }
    waitingForm = null;
    waitingSubmitter = null;
    waitingUrl = null;
    waitingLink = null;
    waitingPurpose = 'a sensitive action';
    busy = false;
    if (formToResume) {
      var form = formToResume;
      form.dataset.stepUpBypass = '1';
      if (form.requestSubmit) {
        if (submitterToResume) form.requestSubmit(submitterToResume); else form.requestSubmit();
      } else form.submit();
      delete form.dataset.stepUpBypass;
    } else if (linkToResume) {
      linkToResume.dataset.stepUpConfirmed = '1';
      linkToResume.click();
      delete linkToResume.dataset.stepUpConfirmed;
    } else if (urlToResume) {
      window.location.assign(urlToResume);
    }
  }
  function confirmPassword() {
    if (busy) return;
    busy = true;
    request('password', { password: document.querySelector('[data-step-up-password]').value, purpose: waitingPurpose }).then(resume).catch(function () { fail('Could not reach the confirmation service.'); });
  }
  function confirmPasskey() {
    if (busy || !window.PublicKeyCredential || !navigator.credentials) return fail('Passkeys are not available in this browser.');
    busy = true;
    request('passkey_options').then(function (options) {
      if (options && options.ok === false) throw new Error(options.message || 'Passkey confirmation is unavailable.');
      options.challenge = b64ToBytes(options.challenge);
      if (options.allowCredentials) options.allowCredentials = options.allowCredentials.map(function (item) { item.id = b64ToBytes(item.id); return item; });
      return navigator.credentials.get({ publicKey: options });
    }).then(function (credential) {
      var response = credential.response;
      return request('passkey_verify', { purpose: waitingPurpose, credential: {
        id: credential.id, type: credential.type,
        rawId: bytesToB64(credential.rawId),
        authenticatorData: bytesToB64(response.authenticatorData),
        clientDataJSON: bytesToB64(response.clientDataJSON),
        signature: bytesToB64(response.signature),
        userHandle: response.userHandle ? bytesToB64(response.userHandle) : null
      }});
    }).then(resume).catch(function (error) { fail(error && error.message ? error.message : 'Passkey confirmation failed. Try again or use your password.'); });
  }
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var marked = form instanceof HTMLFormElement && (form.hasAttribute('data-step-up') || (event.submitter && event.submitter.hasAttribute('data-step-up')));
    if (!marked || confirmedUntil > Date.now() || form.dataset.stepUpBypass === '1') return;
    event.preventDefault();
    waitingForm = form;
    waitingSubmitter = event.submitter || null;
    waitingPurpose = (event.submitter && event.submitter.getAttribute('data-step-up')) || form.getAttribute('data-step-up') || 'a sensitive action';
    show();
  }, true);
  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[data-step-up]');
    if (!link) return;
    if (confirmedUntil > Date.now() || link.dataset.stepUpBypass === '1') {
      // Already confirmed: tell csrf.js (it waits for this flag) to send the POST, or the link would open as a GET.
      if (link.hasAttribute('data-hr-post')) {
        link.dataset.stepUpConfirmed = '1';
        window.setTimeout(function () { delete link.dataset.stepUpConfirmed; }, 0);
      }
      return;
    }
    event.preventDefault();
    waitingPurpose = link.getAttribute('data-step-up') || 'continue';
    if (link.hasAttribute('data-hr-post')) waitingLink = link;
    else waitingUrl = link.href;
    show();
  }, true);
})();
