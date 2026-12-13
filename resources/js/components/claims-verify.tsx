import { useForm, usePage } from '@inertiajs/react';

/** The Claims pages' "Verify it's you" box (claims show money): one look on every Claims tab. */
export function ClaimsVerifyCard() {
    const url = usePage().url;
    const form = useForm({ user_password: '', verify_password: '1' });

    return (
        <section className="hr-card">
            <div className="hr-card-title">Verify it&apos;s you</div>
            <p className="hr-muted -mt-3 mb-4">Claims show money, so confirm your identity first. The check lasts five minutes.</p>
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(url, { preserveScroll: true, onFinish: () => form.reset('user_password') });
                }}
            >
                <label className="hr-field min-w-64">
                    <span>Your password</span>
                    <input
                        type="password"
                        className="hr-input"
                        required
                        autoComplete="current-password"
                        value={form.data.user_password}
                        onChange={(event) => form.setData('user_password', event.target.value)}
                    />
                </label>
                <button type="submit" className="ui-button ui-button-primary" disabled={form.processing}>
                    Verify
                </button>
            </form>
            {Object.entries(form.errors).map(([key, error]) => (
                <p key={key} role="alert" className="mt-2 text-sm text-[var(--danger-text)]">
                    {error}
                </p>
            ))}
            <a className="hr-link mt-3 inline-block text-sm" href="/shared/user/forgot-password.php" data-reload="">
                Forgot your password?
            </a>
        </section>
    );
}
