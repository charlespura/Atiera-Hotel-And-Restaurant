import { t as translate } from '@/lib/i18n';
import { useState, type ChangeEvent } from 'react';
import MobileInput from '@/components/booking/mobile-input';
import GuestLayout from '@/layouts/guest-layout';

type Form = Record<
    | 'guest_name'
    | 'email'
    | 'phone'
    | 'res_no'
    | 'category'
    | 'description'
    | 'lost_place'
    | 'lost_on',
    string
>;
type Props = {
    csrf: string;
    view: 'report' | 'status' | 'done';
    form: Form;
    reference: string | null;
    status: { status: string; ref_no: string; description: string } | null;
    categories: string[];
    phone: string;
    today: string;
    yearAgo: string;
    example: string;
};

const statusText: Record<string, [string, string]> = {
    Open: [
        'We are still looking',
        'Our team checks every item found in the hotel and restaurant against your report. We will email you if we find it.',
    ],
    Matched: [
        'We think we found it',
        'Check your email for your claim code. Bring it with a valid ID to the front desk, or reply to the email to have it sent by courier (cash on delivery).',
    ],
    Resolved: [
        'Returned',
        'Your item was picked up or sent to you. Thank you for staying with us.',
    ],
    'Not found': [
        'Not found',
        'We are sorry: we could not find your item. If you remember more details, contact the front desk and we will look again.',
    ],
};
const self = '/booking/lost-found.php';

export default function LostFound(props: Props) {
    const { csrf, view, status, reference } = props;
    const [form, setForm] = useState(props.form);
    const field = (name: keyof Form) => ({
        name,
        value: form[name],
        onChange: (
            event: ChangeEvent<
                HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement
            >,
        ) => setForm({ ...form, [name]: event.target.value }),
    });
    const dial = props.phone.replace(/[^0-9+]/g, '');
    const [headline, text] = status
        ? (statusText[status.status] ?? [status.status, ''])
        : ['', ''];

    return (
        <GuestLayout
            title={translate("Lost something?")}
            description={translate("Report an item you lost at ATIERA Hotel & Restaurant, or check the status of your report.")}
        >
            {view === 'done' ? (
                <section className="site-wrap site-done">
                    <h1>{translate("We received your report")}</h1>
                    {reference ? (
                        <>
                            <div className="site-ticket">
                                <span>{translate("Your reference number")}</span>
                                <strong>{reference}</strong>
                            </div>
                            <p className="site-muted">
                                {translate("We sent it to your email too. Our Lost & Found team checks every item we find and will email you if we find yours.")}</p>
                        </>
                    ) : (
                        <p className="site-muted">
                            {translate("Our Lost & Found team will email you if we find your item.")}</p>
                    )}
                    <div className="site-actions">
                        <a
                            className="ui-button ui-button-secondary site-btn"
                            href={`${self}?view=status`}
                        >
                            {translate("Check the status")}</a>
                        <a
                            className="ui-button ui-button-primary site-btn"
                            href="/booking/index.php"
                        >
                            {translate("Back to the home page")}</a>
                    </div>
                </section>
            ) : view === 'status' ? (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Lost & Found")}</p>
                    <h1>{translate("Check your report")}</h1>
                    {status && (
                        <div className="site-result">
                            <strong>{headline}</strong>
                            <span>
                                {status.ref_no}  {translate("·")} {status.description}
                            </span>
                            <span className="site-muted">{text}</span>
                        </div>
                    )}
                    <form method="post" className="site-form">
                        <input type="hidden" name="_token" value={csrf} />
                        <input type="hidden" name="action" value="status" />
                        <label className="site-field">
                            <span>{translate("Reference number")}</span>
                            <input
                                name="ref_no"
                                required
                                maxLength={20}
                                placeholder={props.example}
                                autoCapitalize="characters"
                            />
                        </label>
                        <label className="site-field">
                            <span>{translate("Email address")}</span>
                            <input
                                type="email"
                                name="email"
                                required
                                maxLength={128}
                                autoComplete="email"
                            />
                        </label>
                        <button
                            className="ui-button ui-button-primary site-btn site-btn-wide"
                            type="submit"
                        >
                            {translate("Check status")}</button>
                    </form>
                    <p className="site-muted site-small">
                        {translate("No reference number?")}{' '}
                        <a href={self}>{translate("Report a lost item")}</a>.
                    </p>
                </section>
            ) : (
                <section className="site-wrap site-panel site-narrow">
                    <p className="site-eyebrow">{translate("Lost & Found")}</p>
                    <h1>{translate("Lost something?")}</h1>
                    <p className="site-muted">
                        {translate("Tell us what you lost during your stay or visit. Items we find are kept for 180 days. We never ask for payment to return an item; if it is sent by courier, you pay the courier on delivery.")}</p>
                    <form method="post" className="site-form">
                        <input type="hidden" name="_token" value={csrf} />
                        <input type="hidden" name="action" value="report" />
                        <label className="site-honey" aria-hidden="true">
                            <span>{translate("Website")}</span>
                            <input
                                name="website"
                                tabIndex={-1}
                                autoComplete="off"
                            />
                        </label>
                        <label className="site-field">
                            <span>{translate("Your name")}</span>
                            <input
                                required
                                maxLength={128}
                                autoComplete="name"
                                {...field('guest_name')}
                            />
                        </label>
                        <div className="site-row">
                            <label className="site-field">
                                <span>{translate("Email address")}</span>
                                <input
                                    type="email"
                                    required
                                    maxLength={128}
                                    autoComplete="email"
                                    {...field('email')}
                                />
                            </label>
                            <label className="site-field">
                                <span>{translate("Mobile (optional)")}</span>
                                <MobileInput {...field('phone')} />
                            </label>
                        </div>
                        <div className="site-row">
                            <label className="site-field">
                                <span>{translate("What kind of item")}</span>
                                <select {...field('category')}>
                                    <option value="">{translate("Not sure")}</option>
                                    {props.categories.map((category) => (
                                        <option key={category} value={category}>
                                            {category}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="site-field">
                                <span>{translate("Day you lost it")}</span>
                                <input
                                    type="date"
                                    max={props.today}
                                    min={props.yearAgo}
                                    {...field('lost_on')}
                                />
                            </label>
                        </div>
                        <label className="site-field">
                            <span>{translate("Describe it")}</span>
                            <textarea
                                rows={3}
                                required
                                maxLength={500}
                                placeholder={translate("Colour, brand, size, anything special about it")}
                                {...field('description')}
                            ></textarea>
                        </label>
                        <div className="site-row">
                            <label className="site-field">
                                <span>{translate("Where you think you lost it")}</span>
                                <input
                                    maxLength={160}
                                    placeholder={translate("Room 305, restaurant, pool")}
                                    {...field('lost_place')}
                                />
                            </label>
                            <label className="site-field">
                                <span>{translate("Booking number (optional)")}</span>
                                <input maxLength={20} {...field('res_no')} />
                            </label>
                        </div>
                        <p className="site-muted site-small">
                            {translate("We use these details only to find and return your item (Data Privacy Act of 2012).")}</p>
                        <button
                            className="ui-button ui-button-primary site-btn site-btn-wide"
                            type="submit"
                        >
                            {translate("Send report")}</button>
                    </form>
                    <p className="site-muted site-small">
                        {translate("Already reported it?")}{' '}
                        <a href={`${self}?view=status`}>{translate("Check the status")}</a>.
                        {props.phone !== '' && (
                            <>
                                {' '}
                                {translate("Urgent (passport, medicine)? Call")}{' '}
                                <a href={`tel:${dial}`}>{props.phone}</a>.
                            </>
                        )}
                    </p>
                </section>
            )}
        </GuestLayout>
    );
}
