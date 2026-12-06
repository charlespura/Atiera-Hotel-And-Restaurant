(function () {
  'use strict';
  var activeForm = null;
  var activeSubmitter = null;

  function needsManager(form, trigger) {
    var marker = trigger && trigger.getAttribute('data-manager-override') || form.getAttribute('data-manager-override');
    if (!marker) return false;
    var threshold = trigger && trigger.getAttribute('data-manager-override-threshold') || form.getAttribute('data-manager-override-threshold');
    if (!threshold) return true;
    var limit = parseFloat(trigger && trigger.getAttribute('data-manager-override-limit') || form.getAttribute('data-manager-override-limit') || '0') || 0;
    var amountInput = form.querySelector('[name="amount"], [name="value"]');
    var amount = amountInput ? parseFloat(amountInput.value || '0') || 0 : 0;
    if (threshold === 'restaurant-discount') {
      var subtotal = parseFloat((trigger && trigger.getAttribute('data-manager-override-subtotal')) || form.getAttribute('data-manager-override-subtotal') || '0') || 0;
      var kind = form.querySelector('[name="kind"]');
      var discount = kind && kind.value === 'percent' ? subtotal * Math.min(100, amount) / 100 : amount;
      return subtotal > 0 && discount > subtotal * limit / 100;
    }
    if (threshold === 'hotel-discount') {
      var percent = parseFloat(trigger.getAttribute('data-manager-override-percent') || form.getAttribute('data-manager-override-percent') || '0') || 0;
      var balance = parseFloat(trigger.getAttribute('data-manager-override-balance') || form.getAttribute('data-manager-override-balance') || '0') || 0;
      return amount > limit || (balance > 0 && amount > balance * percent / 100);
    }
    return true;
  }

  function show(form, permission, submitter) {
    activeForm = form;
    activeSubmitter = submitter;
    var dialog = document.getElementById('manager-override-modal');
    if (!dialog) {
      dialog = document.createElement('div');
      dialog.id = 'manager-override-modal';
      dialog.className = 'ui-modal ui-modal-confirm hidden';
      dialog.setAttribute('data-ui-modal', '');
      dialog.setAttribute('role', 'dialog');
      dialog.setAttribute('aria-modal', 'true');
      dialog.innerHTML = '<div class="ui-modal-panel"><h2>Manager approval needed</h2><p>A manager must approve this action. The manager stays signed out of your screen.</p><p class="hr-alert hr-alert-info">The manager enters their own username and six-digit PIN.</p><label class="hr-field"><span>Manager username</span><input type="text" autocomplete="username" data-manager-username></label><label class="hr-field"><span>Manager PIN</span><input type="password" inputmode="numeric" autocomplete="off" maxlength="6" pattern="[0-9]{6}" data-manager-pin></label><div class="ui-modal-footer"><button type="button" class="ui-button ui-button-secondary" data-manager-cancel>Cancel</button><button type="button" class="ui-button ui-button-primary" data-manager-continue>Continue</button></div></div>';
      document.body.appendChild(dialog);
      dialog.querySelector('[data-manager-cancel]').addEventListener('click', close);
      dialog.querySelector('[data-manager-continue]').addEventListener('click', continueWithManager);
      dialog.querySelector('[data-manager-pin]').addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); continueWithManager(); } });
    }
    dialog.dataset.permission = permission || '';
    dialog.classList.remove('hidden');
    window.setTimeout(function () { dialog.querySelector('[data-manager-username]').focus(); }, 0);
  }
  function close() {
    var dialog = document.getElementById('manager-override-modal');
    if (dialog) {
      dialog.classList.add('hidden');
      dialog.querySelector('[data-manager-username]').value = '';
      dialog.querySelector('[data-manager-pin]').value = '';
      dialog.querySelector('[data-manager-pin]').setCustomValidity('');
    }
    activeForm = null;
    activeSubmitter = null;
  }
  function continueWithManager() {
    if (!activeForm) return;
    var dialog = document.getElementById('manager-override-modal');
    var username = dialog.querySelector('[data-manager-username]').value.trim();
    var pin = dialog.querySelector('[data-manager-pin]').value;
    if (!username || !/^\d{6}$/.test(pin)) {
      dialog.querySelector('[data-manager-pin]').setCustomValidity('Enter the manager username and six-digit PIN.');
      dialog.querySelector('[data-manager-pin]').reportValidity();
      return;
    }
    dialog.querySelector('[data-manager-pin]').setCustomValidity('');
    [['manager_username', username], ['manager_pin', pin]].forEach(function (pair) {
      var input = activeForm.querySelector('input[name="' + pair[0] + '"]');
      if (!input) { input = document.createElement('input'); input.type = 'hidden'; input.name = pair[0]; activeForm.appendChild(input); }
      input.value = pair[1];
    });
    var form = activeForm, submitter = activeSubmitter;
    close();
    form.dataset.managerOverrideBypass = '1';
    if (form.requestSubmit) {
      if (submitter) form.requestSubmit(submitter); else form.requestSubmit();
    } else form.submit();
    delete form.dataset.managerOverrideBypass;
    form.querySelectorAll('input[name="manager_username"], input[name="manager_pin"]').forEach(function (input) { input.remove(); });
  }
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    var trigger = event.submitter;
    var marker = trigger && trigger.getAttribute('data-manager-override') || form.getAttribute('data-manager-override');
    if (!marker || form.dataset.managerOverrideBypass === '1' || !needsManager(form, trigger)) return;
    event.preventDefault();
    show(form, marker, trigger);
  }, true);
})();
