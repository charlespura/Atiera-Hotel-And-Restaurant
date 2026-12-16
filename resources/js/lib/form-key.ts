/**
 * A one-time key for a form that records money (a folio payment, deposit, charge or discount).
 * The server stores it with the folio line, so the same form sent twice (a double click, a resent request)
 * is recorded once. Make a new key after each success, so the next entry is a new line.
 *
 * crypto.randomUUID() only exists on https or localhost; XAMPP is often opened by a LAN address over http,
 * so this falls back to crypto.getRandomValues(), which works everywhere.
 */
export function newFormKey(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join(
        '',
    );

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
