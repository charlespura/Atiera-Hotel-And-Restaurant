/*
 * Passkeys (WebAuthn) for the sign-in page and Sign-in & security. Server side: app/Support/system/passkeys.php,
 * endpoints shared/user/passkey-login.php and shared/user/passkey-register.php.
 * Binary values travel as base64url strings in JSON; the browser API needs ArrayBuffers.
 */
(function (global) {
  'use strict';

  function toBuffer(value) {
    let base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
    while (base64.length % 4) base64 += '=';
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes.buffer;
  }

  function toBase64url(buffer) {
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function supported() {
    return Boolean(global.PublicKeyCredential && navigator.credentials && navigator.credentials.create && navigator.credentials.get);
  }

  async function post(url, body, token) {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token || '' },
      body: JSON.stringify(body)
    });
    let data;
    try {
      data = await response.json();
    } catch (error) {
      data = { success: false, message: 'The server did not answer. Please try again.' };
    }
    if (!response.ok || !data || data.success === false) {
      throw new Error((data && data.message) || 'Something went wrong. Please try again.');
    }
    return data;
  }

  /** Create a passkey for the signed-in person and save it under `name`. `extra` goes with the first request (the password). */
  async function register(url, token, name, extra) {
    const { options } = await post(url, Object.assign({ action: 'options' }, extra || {}), token);
    const publicKey = options.publicKey;
    publicKey.challenge = toBuffer(publicKey.challenge);
    publicKey.user.id = toBuffer(publicKey.user.id);
    (publicKey.excludeCredentials || []).forEach(credential => { credential.id = toBuffer(credential.id); });
    const credential = await navigator.credentials.create({ publicKey });
    return post(url, {
      action: 'finish',
      name,
      clientDataJSON: toBase64url(credential.response.clientDataJSON),
      attestationObject: toBase64url(credential.response.attestationObject)
    }, token);
  }

  /** Sign in with any passkey this device has for the site. Resolves to { redirect }. */
  async function signIn(url, token) {
    const { options } = await post(url, { action: 'options' }, token);
    const publicKey = options.publicKey;
    publicKey.challenge = toBuffer(publicKey.challenge);
    (publicKey.allowCredentials || []).forEach(credential => { credential.id = toBuffer(credential.id); });
    const credential = await navigator.credentials.get({ publicKey });
    const response = credential.response;
    return post(url, {
      action: 'finish',
      id: toBase64url(credential.rawId),
      clientDataJSON: toBase64url(response.clientDataJSON),
      authenticatorData: toBase64url(response.authenticatorData),
      signature: toBase64url(response.signature),
      userHandle: response.userHandle ? toBase64url(response.userHandle) : ''
    }, token);
  }

  /** A sentence for the person, from a browser or server error. */
  function message(error) {
    switch (error && error.name) {
      case 'NotAllowedError': return 'The passkey request was cancelled or timed out.';
      case 'InvalidStateError': return 'This device already has a passkey for your account.';
      case 'SecurityError': return 'Passkeys work only on this site\'s secure (https) address.';
      case 'NotSupportedError': return 'This browser or device cannot use passkeys.';
      default: return (error && error.message) || 'The passkey did not work. Please try again.';
    }
  }

  global.AtieraPasskeys = { supported, register, signIn, message };
})(window);
