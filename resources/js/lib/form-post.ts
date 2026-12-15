import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';

/**
 * Posts a plain HTML form (files included) through Inertia, like the legacy pages' POST forms.
 * The pressed button's name/value is sent too, and its data-confirm text (or `confirmText`) is asked first.
 */
export function postForm(
    event: FormEvent<HTMLFormElement>,
    url: string,
    confirmText?: string,
): void {
    event.preventDefault();
    const button = (event.nativeEvent as SubmitEvent).submitter;
    const question =
        (button instanceof HTMLButtonElement
            ? button.dataset.confirm
            : undefined) ?? confirmText;
    if (question && !window.confirm(question)) {
        return;
    }
    const data = new FormData(event.currentTarget);
    if (button instanceof HTMLButtonElement && button.name) {
        data.set(button.name, button.value);
    }
    router.post(url, data, { preserveScroll: true });
}

/** The text a form field holds, or '' when it is missing or holds a file. */
export function formText(data: FormData, name: string): string {
    const value = data.get(name);
    return typeof value === 'string' ? value : '';
}
