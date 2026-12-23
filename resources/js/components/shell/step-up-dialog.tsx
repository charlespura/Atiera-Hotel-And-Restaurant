import { router, usePage } from '@inertiajs/react';
import type { Method, RequestPayload } from '@inertiajs/core';
import { Eye, EyeOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

const endpoint = '/shared/user/step-up';
type Challenge = { purpose: string; resume: () => void };
type Visit = { id: string; url: string; method: Method; data: RequestPayload };
let last: Visit | null = null;

/**
 * Send the refused action again. It stands outside the component on purpose: inside, the React compiler reads `last`
 * again when the password is confirmed, and by then it is empty.
 */
const again = (visit: Visit) => () =>
    router.visit(visit.url, {
        method: visit.method,
        data: visit.data,
        preserveState: true,
        preserveScroll: true,
    });

export async function confirmBefore(
    purpose: string,
    resume: () => void,
    report = 'action',
) {
    const page = window.location.href;
    let required = true;
    try {
        const response = await fetch(
            endpoint + '?check=' + encodeURIComponent(report),
            {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                redirect: 'error',
            },
        );
        if (response.ok) required = (await response.json()).required !== false;
    } catch {
        // If the status check fails, require explicit confirmation.
    }
    if (window.location.href !== page) return;
    if (!required) return resume();
    window.dispatchEvent(
        new CustomEvent<Challenge>('atiera:step-up', {
            detail: { purpose, resume },
        }),
    );
}

async function verify(
    password: string,
    purpose: string,
): Promise<string | null> {
    const response = await fetch(endpoint, {
        method: 'POST',
        redirect: 'error',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN':
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content ?? '',
        },
        body: JSON.stringify({ password, purpose, modal: true }),
    });
    const result = await response.json();
    if (response.ok && result.confirmed === true) return null;
    return (
        result.errors?.password?.[0] ||
        result.message ||
        t('Unable to confirm your identity. Please try again.')
    );
}

export function PasswordDialog({
    description,
    purpose,
    onCancel,
    onConfirmed,
    check = verify,
}: {
    description?: string;
    purpose: string;
    onCancel: () => void;
    onConfirmed: () => void;
    check?: typeof verify;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [visible, setVisible] = useState(false);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    async function submit(event: React.FormEvent) {
        event.preventDefault();
        if (busy || !input.current) return;
        setBusy(true);
        setError('');
        let problem;
        try {
            problem = await check(input.current.value, purpose);
        } catch {
            problem = t('Unable to confirm your identity. Please try again.');
        }
        if (!input.current) return;
        input.current.value = '';
        setVisible(false);
        setBusy(false);
        if (!problem) return onConfirmed();
        setError(t(problem));
        input.current.focus();
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !busy) onCancel();
            }}
        >
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('Confirm it is you')}</DialogTitle>
                    <DialogDescription>
                        {description ??
                            t(
                                'Enter your ATIERA password to :purpose. This confirmation lasts five minutes.',
                                { purpose: t(purpose) },
                            )}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <label className="hr-field" htmlFor="step-up-password">
                        {t('Password')}
                    </label>
                    <div className="relative">
                        <input
                            id="step-up-password"
                            ref={input}
                            type={visible ? 'text' : 'password'}
                            className="hr-input w-full pr-12"
                            autoComplete="current-password"
                            required
                            maxLength={1024}
                            readOnly={busy}
                            aria-invalid={!!error}
                            aria-describedby={
                                error ? 'step-up-error' : undefined
                            }
                        />
                        <button
                            type="button"
                            className="ui-icon-button absolute top-1/2 right-1 -translate-y-1/2"
                            onClick={() => setVisible(!visible)}
                            aria-label={
                                visible
                                    ? t('Hide password')
                                    : t('Show password')
                            }
                        >
                            {visible ? (
                                <EyeOff aria-hidden />
                            ) : (
                                <Eye aria-hidden />
                            )}
                        </button>
                    </div>
                    {error && (
                        <p
                            id="step-up-error"
                            role="alert"
                            className="text-sm text-destructive"
                        >
                            {error}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={onCancel}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={busy}>
                            {t('Confirm')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function StepUpHost() {
    const { stepUp } = usePage().props;
    const [ask, setAsk] = useState<Challenge | null>(null);

    useEffect(() => {
        const off = router.on('before', ({ detail: { visit } }) => {
            if (
                visit.prefetch ||
                visit.method === 'get' ||
                visit.url.pathname === endpoint ||
                'money_password' in visit.data
            )
                return;
            const id = Array.from(
                crypto.getRandomValues(new Uint32Array(3)),
            ).join('-');
            visit.headers['X-Step-Up-Visit'] = id;
            last = {
                id,
                url: visit.url.pathname + visit.url.search,
                method: visit.method,
                data: visit.data,
            };
        });
        function prompt(event: Event) {
            setAsk(
                (current) =>
                    current ?? (event as CustomEvent<Challenge>).detail,
            );
        }
        function submit(event: SubmitEvent) {
            const form = event.target;
            if (
                event.defaultPrevented ||
                !(form instanceof HTMLFormElement) ||
                !form.dataset.identity
            )
                return;
            event.preventDefault();
            void confirmBefore(
                form.dataset.identity,
                () => {
                    if (form.isConnected) form.submit();
                },
                form.dataset.report,
            );
        }
        function follow(event: MouseEvent) {
            const link =
                event.target instanceof Element
                    ? event.target.closest<HTMLAnchorElement>(
                          'a[data-identity]',
                      )
                    : null;
            if (
                event.defaultPrevented ||
                !link?.dataset.identity ||
                event.button !== 0
            )
                return;
            event.preventDefault();
            const url = link.href;
            void confirmBefore(
                link.dataset.identity,
                () => {
                    if (
                        link.target === '_blank' ||
                        event.metaKey ||
                        event.ctrlKey
                    ) {
                        const tab = window.open('about:blank', '_blank');
                        if (tab) {
                            tab.opener = null;
                            tab.location.replace(url);
                            return;
                        }
                    }
                    window.location.assign(url);
                },
                link.dataset.report,
            );
        }
        window.addEventListener('atiera:step-up', prompt);
        document.addEventListener('submit', submit, true);
        document.addEventListener('click', follow, true);
        return () => {
            off();
            window.removeEventListener('atiera:step-up', prompt);
            document.removeEventListener('submit', submit, true);
            document.removeEventListener('click', follow, true);
        };
    }, []);

    useEffect(() => {
        if (!stepUp || !last || stepUp.visit !== last.id) return;
        setAsk({ purpose: stepUp.purpose, resume: again(last) });
        last = null;
    }, [stepUp?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        ask && (
            <PasswordDialog
                purpose={ask.purpose}
                onCancel={() => setAsk(null)}
                onConfirmed={() => {
                    setAsk(null);
                    ask.resume();
                }}
            />
        )
    );
}
