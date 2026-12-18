import type { Locale } from '@/lib/i18n';

/**
 * Saves the chosen language (POST /locale, app/Http/Controllers/Shared/LocaleController.php) with a real form post,
 * so the browser loads the page again in that language: the sidebar, the page and the Filipino words all change
 * together. Works on the Blade pages too (sign-in, kiosk, booking).
 */
export function switchLocale(locale: Locale): void {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '/locale';
    form.style.display = 'none';
    const token =
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? '';
    for (const [name, value] of [
        ['_token', token],
        ['locale', locale],
    ]) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.append(input);
    }
    document.body.append(form);
    form.submit();
}
