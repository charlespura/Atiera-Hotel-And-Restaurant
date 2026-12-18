import { t } from '@/lib/i18n';
/*
 * Passkeys (WebAuthn) for Sign-in & security (legacy public/assets/js/passkeys.js). Server side:
 * App\Support\Auth\Passkeys and SignInLinkController. Binary values travel as base64url strings in JSON.
 */

function toBuffer(value: string): ArrayBuffer {
    let base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
    while (base64.length % 4) base64 += '=';
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes.buffer;
}

function toBase64url(buffer: ArrayBuffer): string {
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.length; i++)
        binary += String.fromCharCode(bytes[i]);
    return btoa(binary)
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');
}

export function passkeysSupported(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.PublicKeyCredential === 'function' &&
        typeof navigator.credentials?.create === 'function'
    );
}

function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}

async function post(url: string, body: Record<string, unknown>, token: string) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify(body),
    });
    let data: {
        success?: boolean;
        message?: string;
        redirect?: string;
        options?: { publicKey: Record<string, any> };
    } | null;
    try {
        data = await response.json();
    } catch {
        data = {
            success: false,
            message: t('The server did not answer. Please try again.'),
        };
    }
    if (!response.ok || !data || data.success === false) {
        throw new Error(
            data?.message || t('Something went wrong. Please try again.'),
        );
    }
    return data;
}

/** Create a passkey for the signed-in person and save it under `name`; the password goes with the first request. */
export async function registerPasskey(
    name: string,
    password: string,
    token = csrf(),
): Promise<void> {
    const url = '/shared/user/passkey-register.php';
    const { options } = await post(url, { action: 'options', password }, token);
    const publicKey = options!.publicKey;
    publicKey.challenge = toBuffer(publicKey.challenge);
    publicKey.user.id = toBuffer(publicKey.user.id);
    (publicKey.excludeCredentials || []).forEach(
        (credential: { id: string | ArrayBuffer }) => {
            credential.id = toBuffer(credential.id as string);
        },
    );
    const credential = (await navigator.credentials.create({
        publicKey,
    } as CredentialCreationOptions)) as PublicKeyCredential;
    const response = credential.response as AuthenticatorAttestationResponse;
    await post(
        url,
        {
            action: 'finish',
            name,
            clientDataJSON: toBase64url(response.clientDataJSON),
            attestationObject: toBase64url(response.attestationObject),
        },
        token,
    );
}

/** A sentence for the person, from a browser or server error. */
export function passkeyMessage(error: unknown): string {
    const e = error as { name?: string; message?: string } | null;
    switch (e?.name) {
        case 'NotAllowedError':
            return 'The passkey request was cancelled or timed out.';
        case 'InvalidStateError':
            return t('This device already has a passkey for your account.');
        case 'SecurityError':
            return t(
                "Passkeys work only on this site's secure (https) address.",
            );
        case 'NotSupportedError':
            return t('This browser or device cannot use passkeys.');
        default:
            return (
                e?.message || t('The passkey did not work. Please try again.')
            );
    }
}

export async function signInWithPasskey(token: string): Promise<string> {
    const url = '/shared/user/passkey-login.php';
    const { options } = await post(url, { action: 'options' }, token);
    if (!options) throw new Error(t('Unable to start passkey sign-in.'));
    const publicKey = options.publicKey;
    publicKey.challenge = toBuffer(publicKey.challenge);
    for (const item of publicKey.allowCredentials ?? []) {
        item.id = toBuffer(item.id);
    }
    const credential = await navigator.credentials.get({
        publicKey,
    } as CredentialRequestOptions);
    if (!(credential instanceof PublicKeyCredential))
        throw new Error(t('Passkey sign-in cancelled.'));
    const response = credential.response as AuthenticatorAssertionResponse;
    const { redirect } = await post(
        url,
        {
            action: 'finish',
            id: toBase64url(credential.rawId),
            clientDataJSON: toBase64url(response.clientDataJSON),
            authenticatorData: toBase64url(response.authenticatorData),
            signature: toBase64url(response.signature),
            userHandle: response.userHandle
                ? toBase64url(response.userHandle)
                : '',
        },
        token,
    );
    if (!redirect) throw new Error(t('Unable to finish passkey sign-in.'));
    return redirect;
}
