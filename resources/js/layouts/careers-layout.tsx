import { LanguageToggle } from '@/components/language-toggle';
import { t as translate } from '@/lib/i18n';
import { Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';

type Applicant = { first_name: string; last_name: string; email: string; email_verified_at: string | null };
type Props = { children: ReactNode };

export default function CareersLayout({ children }: Props) {
    const applicant = usePage<{ applicant?: Applicant | null }>().props.applicant;
    const errors = usePage().props.errors;
    const [warning, setWarning] = useState(false);
    const activity = useRef(Date.now());
    const lastPing = useRef(0);
    const logout = useForm({ action: 'logout' });
    const keepalive = async () => {
        try {
            const result = await fetch('/careers/account?action=keepalive', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const session = result.ok ? await result.json() as { signedIn: boolean } : null;
            if (!session?.signedIn) { window.location.assign('/careers/account'); return; }
            lastPing.current = Date.now();
        } catch {
            setWarning(true);
        }
    };
    useEffect(() => {
        if (!applicant) return;
        const mark = () => { activity.current = Date.now(); setWarning(false); };
        const events = ['keydown', 'mousedown', 'touchstart', 'scroll'];
        events.forEach((event) => window.addEventListener(event, mark, { passive: true }));
        const timer = window.setInterval(() => {
            const idle = Date.now() - activity.current;
            if (idle >= 13 * 60 * 1000) setWarning(true);
            if (!document.hidden && idle < 90 * 1000 && Date.now() - lastPing.current >= 60 * 1000) void keepalive();
        }, 15000);
        return () => { events.forEach((event) => window.removeEventListener(event, mark)); window.clearInterval(timer); };
    }, [applicant?.email]);
    return <div className="min-h-screen bg-background text-foreground">
        <header className="border-b bg-card">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3">
                <Link href="/careers" className="font-semibold tracking-tight">ATIERA Careers</Link>
                <nav className="flex flex-wrap items-center gap-3 text-sm">
                    <LanguageToggle />
                    {applicant?.email_verified_at ? <>
                        <Link href="/careers/my-applications" className="underline-offset-4 hover:underline">{translate("My applications")}</Link>
                        <Link href="/careers/profile" className="underline-offset-4 hover:underline">{translate("Profile")}</Link>
                        <form onSubmit={(event) => { event.preventDefault(); logout.post('/careers/account'); }}>
                            <button className="underline-offset-4 hover:underline" disabled={logout.processing}>{translate("Sign out")}</button>
                        </form>
                    </> : <Link href="/careers/account" className="underline-offset-4 hover:underline">{translate("Applicant account")}</Link>}
                </nav>
            </div>
        </header>
        {warning && applicant && <div role="alert" className="border-b border-amber-500/40 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-50">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-3">
                <span>{translate("You may be signed out soon after 15 minutes without activity.")}</span>
                <button className="rounded border px-3 py-1" onClick={() => { activity.current = Date.now(); setWarning(false); void keepalive(); }}>{translate("Stay signed in")}</button>
            </div>
        </div>}
        {Object.keys(errors).length > 0 && <div role="alert" className="mx-auto mt-4 max-w-7xl rounded border border-destructive p-3 text-sm">{Object.values(errors).join(' ')}</div>}
        {children}
        <footer className="mt-10 border-t py-6 text-center text-xs text-muted-foreground">ATIERA Hotel &amp; Restaurant · Careers</footer>
    </div>;
}
