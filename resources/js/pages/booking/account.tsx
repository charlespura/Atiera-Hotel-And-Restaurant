import { t as translate } from '@/lib/i18n';
import LoyaltyPanel from '@/components/booking/loyalty-panel';
import type { GuestLoyalty } from '@/components/booking/loyalty-panel';
import MobileInput from '@/components/booking/mobile-input';
import GuestLayout from '@/layouts/guest-layout';

type Row = {
    kind: string;
    ref: string;
    place: string;
    when: string;
    note: string | null;
    label: string;
    chip: string;
};
type Props = {
    csrf: string;
    view:
        | 'dashboard'
        | 'register'
        | 'verify-pending'
        | 'verify'
        | 'verify-invalid'
        | 'forgot'
        | 'reset'
        | 'reset-invalid'
        | 'login';
    title: string;
    customer: { first_name: string; email: string } | null;
    rows: Row[];
    loyalty: GuestLoyalty | null;
    verifyToken: string;
    resetToken: string;
    mobileHint: string;
};

const account = '/booking/account.php';
const home = '/booking/index.php';

const Hidden = ({ csrf, action }: { csrf: string; action: string }) => (
    <>
        <input type="hidden" name="_token" value={csrf} />
        <input type="hidden" name="action" value={action} />
    </>
);
const Field = ({
    label,
    ...input
}: { label: string } & React.InputHTMLAttributes<HTMLInputElement>) => (
    <label className="site-field">
        <span>{label}</span>
        <input {...input} />
    </label>
);
const Password = (props: { label: string; name: string; fresh?: boolean }) => (
    <Field
        label={props.label}
        type="password"
        name={props.name}
        required
        minLength={props.fresh ? 8 : undefined}
        maxLength={props.fresh ? 72 : undefined}
        autoComplete={props.fresh ? 'new-password' : 'current-password'}
    />
);

export default function Account(props: Props) {
    const { csrf, view } = props;
    return (
        <GuestLayout
            title={props.title}
            description={translate("Optional guest account for checking your ATIERA room and restaurant bookings.")}
        >
            {view === 'dashboard' && props.customer ? (
                <section
                    className="site-wrap site-panel"
                    style={{ maxWidth: 920, margin: '48px auto 80px' }}
                >
                    <p className="site-eyebrow">{translate("My booking")}</p>
                    <h1>{translate("Hello,")} {props.customer.first_name}.</h1>
                    <p className="site-muted">
                        {translate("Room and table requests made with")}{' '}
                        <strong>{props.customer.email}</strong>  {translate("appear here.")}</p>
                    <form method="post" style={{ margin: '18px 0 30px' }}>
                        <Hidden csrf={csrf} action="logout" />
                        <button
                            className="ui-button ui-button-secondary site-btn"
                            type="submit"
                        >
                            {translate("Sign out")}</button>
                    </form>
                    {props.rows.length === 0 ? (
                        <>
                            <div className="site-result">
                                <strong>{translate("No bookings yet")}</strong>
                                <span>
                                    {translate("When you request a room or table with this account, its status will appear here.")}</span>
                            </div>
                            <p>
                                <a
                                    className="ui-button ui-button-primary site-btn"
                                    href={`${home}#stay`}
                                >
                                    {translate("Find a room")}</a>
                            </p>
                        </>
                    ) : (
                        <>
                            <h2>{translate("Your reservations")}</h2>
                            {props.rows.map((row) => (
                                <div className="site-result" key={row.ref}>
                                    <small>
                                        {row.kind}  {translate("request ·")} {row.ref}
                                    </small>
                                    <strong>{row.place}</strong>
                                    <span>{row.when}</span>
                                    {row.note && <small>{row.note}</small>}
                                    <span className={`site-chip ${row.chip}`}>
                                        {row.label}
                                    </span>
                                </div>
                            ))}
                        </>
                    )}
                    {props.loyalty && (
                        <LoyaltyPanel csrf={csrf} loyalty={props.loyalty} />
                    )}
                    <p className="site-muted site-small">
                        {translate("Need to look up a guest booking made with another email?")}{' '}
                        <a href={`${home}?status=1`}>
                            {translate("Use its reference number and email")}</a>
                        .
                    </p>
                </section>
            ) : view === 'verify' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("One last step")}</p>
                    <h1>{translate("Verify your email")}</h1>
                    <p className="site-muted">
                        {translate("Confirm that you own this email address before viewing bookings linked to it.")}</p>
                    <form method="post" className="site-form">
                        <Hidden csrf={csrf} action="verify" />
                        <input
                            type="hidden"
                            name="token"
                            value={props.verifyToken}
                        />
                        <button
                            className="ui-button ui-button-primary site-btn"
                            type="submit"
                        >
                            {translate("Verify email and continue")}</button>
                    </form>
                </section>
            ) : view === 'verify-invalid' || view === 'reset-invalid' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Link expired")}</p>
                    <h1>{translate("This link can’t be used")}</h1>
                    <p className="site-muted">
                        {translate("Sign in to request another verification email, or request a new password reset link.")}</p>
                    <p className="site-actions">
                        <a
                            className="ui-button ui-button-primary site-btn"
                            href={account}
                        >
                            {translate("Sign in")}</a>
                        <a
                            className="ui-button ui-button-secondary site-btn"
                            href={`${account}?action=forgot`}
                        >
                            {translate("Reset password")}</a>
                    </p>
                </section>
            ) : view === 'verify-pending' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Check your email")}</p>
                    <h1>{translate("Confirm your address to continue")}</h1>
                    <p className="site-muted">
                        {translate("Open the verification link we sent. It expires after 24 hours. If you already verified, sign in below.")}</p>
                    <p>
                        <a
                            className="ui-button ui-button-primary site-btn"
                            href={account}
                        >
                            {translate("Go to sign in")}</a>
                    </p>
                </section>
            ) : view === 'forgot' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Guest account")}</p>
                    <h1>{translate("Reset your password")}</h1>
                    <p className="site-muted">
                        {translate("Enter your account email. If it belongs to a verified account, we’ll send a reset link.")}</p>
                    <form method="post" className="site-form">
                        <Hidden csrf={csrf} action="forgot" />
                        <Field
                            label={translate("Email address")}
                            type="email"
                            name="email"
                            required
                            maxLength={128}
                            autoComplete="email"
                        />
                        <button
                            className="ui-button ui-button-primary site-btn"
                            type="submit"
                        >
                            {translate("Send reset link")}</button>
                    </form>
                    <p className="site-muted site-small">
                        <a href={account}>{translate("Back to sign in")}</a>
                    </p>
                </section>
            ) : view === 'reset' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Guest account")}</p>
                    <h1>{translate("Choose a new password")}</h1>
                    <form method="post" className="site-form">
                        <Hidden csrf={csrf} action="reset" />
                        <input
                            type="hidden"
                            name="token"
                            value={props.resetToken}
                        />
                        <Password label={translate("New password")} name="password" fresh />
                        <Password
                            label={translate("Confirm password")}
                            name="password_confirm"
                            fresh
                        />
                        <button
                            className="ui-button ui-button-primary site-btn"
                            type="submit"
                        >
                            {translate("Save")}</button>
                    </form>
                </section>
            ) : (
                <section className="site-wrap site-panel site-narrow">
                    {view === 'register' ? (
                        <>
                            <p className="site-eyebrow">
                                {translate("Optional guest account")}</p>
                            <h1>{translate("Create your account")}</h1>
                            <p className="site-muted">
                                {translate("See your room and restaurant requests together. You can still book without an account.")}</p>
                            <form method="post" className="site-form">
                                <Hidden csrf={csrf} action="register" />
                                <div className="site-row">
                                    <Field
                                        label={translate("First name")}
                                        name="first_name"
                                        required
                                        maxLength={80}
                                        autoComplete="given-name"
                                    />
                                    <Field
                                        label={translate("Last name")}
                                        name="last_name"
                                        required
                                        maxLength={80}
                                        autoComplete="family-name"
                                    />
                                </div>
                                <Field
                                    label={translate("Email address")}
                                    type="email"
                                    name="email"
                                    required
                                    maxLength={128}
                                    autoComplete="email"
                                />
                                <label className="site-field">
                                    <span>{translate("Mobile (optional)")}</span>
                                    <MobileInput name="phone" />
                                    <small className="site-muted">
                                        {props.mobileHint}
                                    </small>
                                </label>
                                <Password
                                    label={translate("Password")}
                                    name="password"
                                    fresh
                                />
                                <Password
                                    label={translate("Confirm password")}
                                    name="password_confirm"
                                    fresh
                                />
                                <label className="site-check">
                                    <input
                                        type="checkbox"
                                        name="consent"
                                        value="1"
                                        required
                                    />{' '}
                                    <span>
                                        {translate("I agree that ATIERA uses my account and booking details to manage my reservations.")}</span>
                                </label>
                                <button
                                    className="ui-button ui-button-primary site-btn site-btn-wide"
                                    type="submit"
                                >
                                    {translate("Create account")}</button>
                            </form>
                            <p className="site-muted site-small">
                                {translate("Already have an account?")}{' '}
                                <a href={account}>{translate("Sign in")}</a>.
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="site-eyebrow">{translate("Welcome back")}</p>
                            <h1>{translate("Sign in to see your bookings")}</h1>
                            <p className="site-muted">
                                {translate("Use your verified email address to view room and table request updates.")}</p>
                            <form method="post" className="site-form">
                                <Hidden csrf={csrf} action="login" />
                                <Field
                                    label={translate("Email address")}
                                    type="email"
                                    name="email"
                                    required
                                    maxLength={128}
                                    autoComplete="email"
                                />
                                <Password label={translate("Password")} name="password" />
                                <button
                                    className="ui-button ui-button-primary site-btn site-btn-wide"
                                    type="submit"
                                >
                                    {translate("Sign in")}</button>
                            </form>
                            <p className="site-muted site-small">
                                <a href={`${account}?action=forgot`}>
                                    {translate("Forgot password?")}</a>{' '}
                                {translate("· New here?")}{' '}
                                <a href={`${account}?tab=register`}>
                                    {translate("Create an account")}</a>
                                .
                            </p>
                            <p className="site-muted site-small">
                                {translate("Booked as a guest?")}{' '}
                                <a href={`${home}?status=1`}>
                                    {translate("Check one booking with its reference and email")}</a>
                                .
                            </p>
                        </>
                    )}
                </section>
            )}
        </GuestLayout>
    );
}
