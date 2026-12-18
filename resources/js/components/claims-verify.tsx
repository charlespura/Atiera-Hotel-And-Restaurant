import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PasswordDialog } from '@/components/shell/step-up-dialog';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

export function ClaimsVerifyCard() {
    const [open, setOpen] = useState(false);
    return (
        <section className="hr-card">
            <div className="hr-card-title">{t("Verify it's you")}</div>
            <p className="hr-muted -mt-3 mb-4">
                {t(
                    'Claims show money, so confirm your identity first. The check lasts five minutes.',
                )}
            </p>
            <Button type="button" onClick={() => setOpen(true)}>
                {t('Verify')}
            </Button>
            {open && (
                <PasswordDialog
                    purpose="open the claims page"
                    onCancel={() => setOpen(false)}
                    onConfirmed={() => {
                        setOpen(false);
                        router.reload();
                    }}
                />
            )}
            <a
                className="hr-link ml-3 text-sm"
                href="/shared/user/forgot-password.php"
                data-reload=""
            >
                {t('Forgot your password?')}
            </a>
        </section>
    );
}

// Revealing amounts has a separate password requirement even during a fresh session.
export function ClaimAmounts({ revealed }: { revealed: boolean }) {
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    function reveal(password: string): Promise<string | null> {
        return new Promise((resolve) => {
            router.post(
                url,
                { amounts: 'reveal', money_password: password },
                {
                    preserveScroll: true,
                    onError: (errors) =>
                        resolve(
                            errors.money_password ??
                                t(
                                    'Unable to confirm your identity. Please try again.',
                                ),
                        ),
                    onSuccess: (page) => {
                        const flash = page.props.flash as { danger?: string };
                        resolve(
                            page.props.revealed
                                ? null
                                : (flash?.danger ??
                                      t(
                                          'Unable to confirm your identity. Please try again.',
                                      )),
                        );
                    },
                    onFinish: () =>
                        resolve(
                            t(
                                'Unable to confirm your identity. Please try again.',
                            ),
                        ),
                },
            );
        });
    }
    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => {
                    if (revealed)
                        router.post(
                            url,
                            { amounts: 'hide' },
                            { preserveScroll: true },
                        );
                    else setOpen(true);
                }}
            >
                {revealed ? t('Hide amounts') : t('Show amounts')}
            </Button>
            {open && !revealed && (
                <PasswordDialog
                    purpose="show claim amounts"
                    check={reveal}
                    onCancel={() => setOpen(false)}
                    onConfirmed={() => setOpen(false)}
                />
            )}
        </>
    );
}
