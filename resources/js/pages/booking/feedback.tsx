import { t as translate } from '@/lib/i18n';
import GuestLayout from '@/layouts/guest-layout';

type Props = {
    csrf: string;
    token: string;
    stay: {
        first_name: string;
        type_name: string;
        res_no: string;
        arrival_text: string;
        departure_text: string;
        answered: boolean;
    } | null;
};

const ratings: [number, string][] = [
    [5, 'Excellent'],
    [4, 'Good'],
    [3, 'OK'],
    [2, 'Poor'],
    [1, 'Very poor'],
];

export default function Feedback({ csrf, token, stay }: Props) {
    return (
        <GuestLayout title={translate("Rate your stay")}>
            <section className="site-wrap site-panel site-narrow">
                <p className="site-eyebrow">{translate("Guest feedback")}</p>
                {!stay ? (
                    <>
                        <h1>{translate("Rate your stay")}</h1>
                        <p className="site-muted">
                            {translate("This link is not valid. Please use the link from your check-out email.")}</p>
                    </>
                ) : stay.answered ? (
                    <>
                        <h1>{translate("Thank you,")} {stay.first_name}</h1>
                        <p className="site-muted">
                            {translate("We received your feedback for your stay from")}{' '}
                            {stay.arrival_text}  {translate("to")} {stay.departure_text}{translate(". We hope to see you again.")}</p>
                    </>
                ) : (
                    <>
                        <h1>{translate("How was your stay,")} {stay.first_name}?</h1>
                        <p className="site-muted">
                            {stay.type_name}  {translate("·")} {stay.arrival_text}  {translate("to")}{' '}
                            {stay.departure_text}  {translate("·")} {stay.res_no}
                        </p>
                        <form method="post" className="site-form">
                            <input type="hidden" name="_token" value={csrf} />
                            <input type="hidden" name="t" value={token} />
                            <fieldset className="site-rating">
                                <legend>{translate("Your rating")}</legend>
                                {ratings.map(([value, label]) => (
                                    <label key={value}>
                                        <input
                                            type="radio"
                                            name="rating"
                                            value={value}
                                            required
                                        />{' '}
                                        <b>{'★'.repeat(value)}</b> {label}
                                    </label>
                                ))}
                            </fieldset>
                            <label className="site-field">
                                <span>{translate("Tell us more (optional)")}</span>
                                <textarea
                                    name="comments"
                                    rows={4}
                                    maxLength={2000}
                                ></textarea>
                            </label>
                            <button
                                className="ui-button ui-button-primary site-btn"
                                type="submit"
                            >
                                {translate("Send feedback")}</button>
                        </form>
                    </>
                )}
            </section>
        </GuestLayout>
    );
}
