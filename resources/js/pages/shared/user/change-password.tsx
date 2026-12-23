import { tk, t as translate  } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from '@inertiajs/react';
import { Eye, EyeOff, KeyRound, LockKeyhole } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { FlashMessage, Notice, Panel } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

type Props = { mustChange: boolean; signOut: boolean };
type Field = 'current_password' | 'new_password' | 'confirm_password';

const base = '/shared/user/change-password';
const labels: Record<Field, string> = {
    current_password: tk('current password'),
    new_password: tk('new password'),
    confirm_password: tk('confirmed password'),
};

/** The legacy strength meter: one point each for 8+ and 12+ characters, upper, lower, digit and symbol. */
function passwordStrength(password: string): {
    percent: number;
    label: string;
    tone: string;
} {
    let strength = 0;
    if (password.length >= 8) strength++;
    if (password.length >= 12) strength++;
    if (/[A-Z]/.test(password)) strength++;
    if (/[a-z]/.test(password)) strength++;
    if (/[0-9]/.test(password)) strength++;
    if (/[^A-Za-z0-9]/.test(password)) strength++;
    const percent = (strength / 6) * 100;
    if (strength <= 2) return { percent, label: translate("Weak"), tone: 'red' };
    if (strength <= 4) return { percent, label: translate("Medium"), tone: 'yellow' };
    return { percent, label: translate("Strong"), tone: 'green' };
}

/** Generate Strong Password: one of each kind, 12 to 16 characters, shuffled (as the legacy page). */
function generatePassword(): string {
    const upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    const lower = 'abcdefghijklmnopqrstuvwxyz';
    const numbers = '0123456789';
    const symbols = '!@#$%^&*()_+';
    const all = upper + lower + numbers + symbols;
    const random = (max: number) => {
        const value = new Uint32Array(1);
        crypto.getRandomValues(value);
        return value[0] % max;
    };
    const chars = [
        upper[random(upper.length)],
        lower[random(lower.length)],
        numbers[random(numbers.length)],
        symbols[random(symbols.length)],
    ];
    const target = 12 + random(5);
    while (chars.length < target) chars.push(all[random(all.length)]);
    for (let i = chars.length - 1; i > 0; i--) {
        const j = random(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }
    return chars.join('');
}

const toneBar: Record<string, string> = {
    red: 'bg-red-500',
    yellow: 'bg-yellow-500',
    green: 'bg-green-600',
};
const toneText: Record<string, string> = {
    red: 'text-destructive',
    yellow: 'text-warning',
    green: 'text-success',
};

export default function ChangePassword({ mustChange, signOut }: Props) {
    const form = useForm<Record<Field, string>>({
        current_password: '',
        new_password: '',
        confirm_password: '',
    });
    const [visible, setVisible] = useState<Record<Field, boolean>>({
        current_password: false,
        new_password: false,
        confirm_password: false,
    });
    const [mismatchOnSubmit, setMismatchOnSubmit] = useState(false);

    // Signed out after 5 seconds, as the legacy page.
    useEffect(() => {
        if (!signOut) return;
        const timer = window.setTimeout(() => {
            window.location.href = '/logout.php';
        }, 5000);
        return () => window.clearTimeout(timer);
    }, [signOut]);

    const strength = passwordStrength(form.data.new_password);
    const allVisible = Object.values(visible).every(Boolean);
    const { new_password: password, confirm_password: confirm } = form.data;
    let confirmMessage: ReactNode = null;
    if (mismatchOnSubmit && password !== confirm) {
        confirmMessage = (
            <span className="font-medium text-destructive">
                {translate("✗ Please ensure passwords match before submitting")}</span>
        );
    } else if (password || confirm) {
        if (!confirm)
            confirmMessage = (
                <span className="text-warning">
                    {translate("Please confirm your password")}</span>
            );
        else if (password === confirm)
            confirmMessage = (
                <span className="font-medium text-success">
                    {translate("✓ Passwords match")}</span>
            );
        else
            confirmMessage = (
                <span className="font-medium text-destructive">
                    {translate("✗ Passwords do not match")}</span>
            );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (password !== confirm) {
            setMismatchOnSubmit(true);
            document.getElementById('confirm_password')?.focus();
            return;
        }
        form.post(base, { onFinish: () => form.reset() });
    };

    const field = (
        name: Field,
        label: string,
        props: {
            autoComplete: string;
            placeholder: string;
            describedBy?: string;
        },
    ) => (
        <div className="space-y-2">
            <Label htmlFor={name}>
                {label}{' '}
                <span className="text-destructive" aria-hidden="true">
                    *
                </span>
            </Label>
            <div className="relative">
                <LockKeyhole
                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id={name}
                    name={name}
                    type={visible[name] ? 'text' : 'password'}
                    required
                    autoComplete={props.autoComplete}
                    placeholder={props.placeholder}
                    aria-describedby={props.describedBy}
                    aria-invalid={
                        name === 'confirm_password' &&
                        !!confirm &&
                        password !== confirm
                            ? true
                            : undefined
                    }
                    className="pr-10 pl-9"
                    value={form.data[name]}
                    onChange={(e) => {
                        if (name === 'new_password') {
                            // Typing a new password by hand clears the confirmation, as the legacy page.
                            form.setData({
                                ...form.data,
                                new_password: e.target.value,
                                confirm_password: '',
                            });
                        } else {
                            form.setData(name, e.target.value);
                        }
                        setMismatchOnSubmit(false);
                    }}
                />
                <button
                    type="button"
                    className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-primary"
                    aria-label={`${visible[name] ? 'Hide' : 'Show'} ${translate(labels[name])}`}
                    aria-pressed={visible[name]}
                    aria-controls={name}
                    onClick={() =>
                        setVisible({ ...visible, [name]: !visible[name] })
                    }
                >
                    {visible[name] ? (
                        <EyeOff className="size-4" aria-hidden="true" />
                    ) : (
                        <Eye className="size-4" aria-hidden="true" />
                    )}
                </button>
            </div>
        </div>
    );

    return (
        <>
            <Head title={translate("Change Password")} />
            <div className="space-y-4">
                <PageTitle title={translate("Change Password")} fallback />
                {mustChange && (
                    <Notice tone="info">
                        <strong>{translate("Welcome!")}</strong>  {translate("You signed in with a one-time password from HR. Set your own password to continue. Type the one-time password as your current password.")}</Notice>
                )}
                <FlashMessage />
                <Panel>
                    <form className="space-y-6" onSubmit={submit}>
                        {field('current_password', 'Current Password', {
                            autoComplete: 'current-password',
                            placeholder: translate("Enter your current password"),
                        })}
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-end gap-3">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => {
                                        const generated = generatePassword();
                                        form.setData({
                                            ...form.data,
                                            new_password: generated,
                                            confirm_password: generated,
                                        });
                                        setVisible({
                                            ...visible,
                                            new_password: true,
                                            confirm_password: true,
                                        });
                                        setMismatchOnSubmit(false);
                                    }}
                                >
                                    <KeyRound aria-hidden="true" />
                                    {translate("Generate Strong Password")}</Button>
                            </div>
                            {field('new_password', 'New Password', {
                                autoComplete: 'new-password',
                                placeholder: translate("Enter secure password"),
                                describedBy: 'strengthText password-tips',
                            })}
                            <div className="space-y-2">
                                <div className="flex justify-between text-sm text-muted-foreground">
                                    <span>{translate("Password Strength")}</span>
                                    <span
                                        id="strengthText"
                                        className={`font-medium ${password ? toneText[strength.tone] : ''}`}
                                    >
                                        {password
                                            ? strength.label
                                            : translate("Very Weak")}
                                    </span>
                                </div>
                                <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                    <div
                                        className={`h-full rounded-full transition-all duration-500 ${toneBar[strength.tone]}`}
                                        style={{
                                            width: `${strength.percent}%`,
                                        }}
                                    />
                                </div>
                            </div>
                            <div
                                id="password-tips"
                                className="rounded-md border p-4 text-sm"
                            >
                                <p className="mb-2 font-semibold">
                                    {translate("Tips for a secure password")}</p>
                                <ul className="grid list-disc gap-1 pl-5 sm:grid-cols-2">
                                    <li>{translate("Uppercase & lowercase letters")}</li>
                                    <li>{translate("At least one symbol (# $ ! % &)")}</li>
                                    <li>{translate("No dictionary words")}</li>
                                    <li>{translate("Minimum 12 characters")}</li>
                                </ul>
                            </div>
                        </div>
                        <div>
                            {field('confirm_password', 'Confirm New Password', {
                                autoComplete: 'new-password',
                                placeholder: translate("Confirm your new password"),
                                describedBy: 'confirmMessage',
                            })}
                            <div
                                id="confirmMessage"
                                className="mt-2 text-sm"
                                aria-live="polite"
                            >
                                {confirmMessage}
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <Button
                                type="button"
                                variant="secondary"
                                aria-pressed={allVisible}
                                aria-controls="current_password new_password confirm_password"
                                onClick={() => {
                                    const show = !allVisible;
                                    setVisible({
                                        current_password: show,
                                        new_password: show,
                                        confirm_password: show,
                                    });
                                }}
                            >
                                {allVisible ? (
                                    <EyeOff aria-hidden="true" />
                                ) : (
                                    <Eye aria-hidden="true" />
                                )}
                                {allVisible
                                    ? translate("Hide all passwords")
                                    : translate("Show all passwords")}
                            </Button>
                            <Button
                                type="submit"
                                disabled={form.processing || signOut}
                            >
                                {translate("Change Password")}</Button>
                        </div>
                    </form>
                </Panel>
            </div>
        </>
    );
}

ChangePassword.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
