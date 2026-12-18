import { t as translate } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CareersLayout from '@/layouts/careers-layout';

type Applicant = { email: string; first_name: string; email_verified_at: string | null } | null;
type Props = { action: string; tab: string; next: string; resetToken: string | null; applicant: Applicant; devMailLink: { url: string; subject: string } | null };
type Flash = { success?: string; danger?: string; warning?: string };

export default function CareersAccount(props: Props) {
    const flash = usePage<{ flash?: Flash; errors?: Record<string, string> }>().props;
    const form = useForm({ action: props.action === 'forgot' ? 'forgot' : props.action === 'reset' ? 'reset' : props.action === 'verify-pending' ? 'resend' : props.tab === 'register' ? 'register' : 'login',
        next: props.next, first_name: '', middle_name: '', last_name: '', email: '', phone: '', password: '', password_confirm: '', consent: false, token: props.resetToken || '' });
    const post = (action: string) => { form.transform((data) => ({ ...data, action })); form.post('/careers/account'); };
    return <>
        <Head title={props.action === 'forgot' ? translate("Forgot password") : props.action === 'reset' ? translate("Reset password") : props.tab === 'register' ? translate("Create account") : translate("Sign in")} />
        <main className="mx-auto max-w-5xl p-4 py-8 md:p-8">
            {props.devMailLink && <p role="status" className="mb-4 rounded border p-3 text-sm"><strong>{translate("Local dev mode:")}</strong>  {translate("Email was not sent.")} <a className="underline" href={props.devMailLink.url}>{props.devMailLink.subject}</a></p>}
            {(flash.flash?.success || flash.flash?.warning || flash.flash?.danger) && <p role={flash.flash?.danger ? 'alert' : 'status'} className="mb-4 rounded border p-3 text-sm">{flash.flash?.success || flash.flash?.warning || flash.flash?.danger}</p>}
            {props.action === 'verify-pending' && props.applicant && !props.applicant.email_verified_at ? <section className="mx-auto max-w-xl rounded-xl border p-6 text-center">
                <h1 className="text-2xl font-semibold">{translate("Verify your email")}</h1><p className="mt-3 text-sm text-muted-foreground">{translate("We sent a verification link to")} <strong>{props.applicant.email}</strong>{translate(". Open it to activate your account.")}</p>
                <form className="mt-5" onSubmit={(event) => { event.preventDefault(); post('resend'); }}><button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Send a new link")}</button></form>
            </section> : props.action === 'forgot' ? <section className="mx-auto max-w-lg rounded-xl border p-6">
                <h1 className="text-2xl font-semibold">{translate("Forgot your password?")}</h1><p className="mt-2 text-sm text-muted-foreground">{translate("Enter your account email and we’ll send a reset link if it is registered.")}</p>
                <form className="mt-5 space-y-4" onSubmit={(event) => { event.preventDefault(); post('forgot'); }}><label className="grid gap-1 text-sm">{translate("Email")}<input type="email" required autoComplete="email" className="h-10 rounded border bg-background px-3" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></label><button className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground" disabled={form.processing}>{translate("Send reset link")}</button><Link className="ml-3 text-sm underline" href="/careers/account">{translate("Back to sign in")}</Link></form>
            </section> : props.action === 'reset' ? <section className="mx-auto max-w-lg rounded-xl border p-6">
                <h1 className="text-2xl font-semibold">{translate("Choose a new password")}</h1>{props.resetToken ? <form className="mt-5 space-y-4" onSubmit={(event) => { event.preventDefault(); post('reset'); }}>
                    <label className="grid gap-1 text-sm">{translate("New password")}<input type="password" minLength={8} required autoComplete="new-password" className="h-10 rounded border bg-background px-3" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></label>
                    <label className="grid gap-1 text-sm">{translate("Confirm password")}<input type="password" minLength={8} required autoComplete="new-password" className="h-10 rounded border bg-background px-3" value={form.data.password_confirm} onChange={(e) => form.setData('password_confirm', e.target.value)} /></label>
                    <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Save password")}</button>
                </form> : <p className="mt-3 text-sm">{translate("This reset link is invalid or expired.")} <Link className="underline" href="/careers/account?action=forgot">{translate("Request a new one")}</Link>.</p>}</section>
            : <section className="grid overflow-hidden rounded-xl border md:grid-cols-[0.8fr_1.2fr]">
                <aside className="bg-muted/50 p-6 md:p-8"><h1 className="text-2xl font-semibold">{translate("Your career at ATIERA starts here")}</h1><p className="mt-3 text-sm text-muted-foreground">{translate("Create an applicant account to apply, track your applications, and keep your profile ready for future roles.")}</p></aside>
                <div className="p-6 md:p-8">
                    <nav className="mb-6 flex gap-4 text-sm"><Link className={props.tab === 'login' ? 'font-semibold underline' : 'underline'} href={'/careers/account?next=' + encodeURIComponent(props.next)}>{translate("Sign in")}</Link><Link className={props.tab === 'register' ? 'font-semibold underline' : 'underline'} href={'/careers/account?tab=register&next=' + encodeURIComponent(props.next)}>{translate("Create account")}</Link></nav>
                    {props.tab === 'login' ? <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); post('login'); }}>
                        <label className="grid gap-1 text-sm">{translate("Email")}<input type="email" required autoComplete="email" className="h-10 rounded border bg-background px-3" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></label>
                        <label className="grid gap-1 text-sm">{translate("Password")}<input type="password" required autoComplete="current-password" className="h-10 rounded border bg-background px-3" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></label>
                        <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Sign in")}</button><p><Link className="text-sm underline" href="/careers/account?action=forgot">{translate("Forgot password?")}</Link></p>
                    </form> : <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); post('register'); }}>
                        <div className="grid gap-4 sm:grid-cols-2"><label className="grid gap-1 text-sm">{translate("First name")}<input required maxLength={64} className="h-10 rounded border bg-background px-3" value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} /></label><label className="grid gap-1 text-sm">{translate("Last name")}<input required maxLength={64} className="h-10 rounded border bg-background px-3" value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} /></label></div>
                        <label className="grid gap-1 text-sm">{translate("Middle name (optional)")}<input maxLength={64} className="h-10 rounded border bg-background px-3" value={form.data.middle_name} onChange={(e) => form.setData('middle_name', e.target.value)} /></label>
                        <div className="grid gap-4 sm:grid-cols-2"><label className="grid gap-1 text-sm">{translate("Email")}<input type="email" required autoComplete="email" className="h-10 rounded border bg-background px-3" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></label><label className="grid gap-1 text-sm">{translate("Mobile number (optional)")}<input maxLength={32} className="h-10 rounded border bg-background px-3" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></label></div>
                        <div className="grid gap-4 sm:grid-cols-2"><label className="grid gap-1 text-sm">{translate("Password")}<input type="password" minLength={8} required autoComplete="new-password" className="h-10 rounded border bg-background px-3" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} /></label><label className="grid gap-1 text-sm">{translate("Confirm password")}<input type="password" minLength={8} required autoComplete="new-password" className="h-10 rounded border bg-background px-3" value={form.data.password_confirm} onChange={(e) => form.setData('password_confirm', e.target.value)} /></label></div>
                        <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={form.data.consent} onChange={(e) => form.setData('consent', e.target.checked)} /><span>{translate("I agree ATIERA may process my personal data for recruitment under the Data Privacy Act of 2012 (RA 10173).")}</span></label>
                        <button disabled={form.processing} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground">{translate("Create account")}</button>
                    </form>}
                </div>
            </section>}
        </main>
    </>;
}
CareersAccount.layout = (page: ReactNode) => <CareersLayout>{page}</CareersLayout>;
