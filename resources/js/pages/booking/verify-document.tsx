import { t as translate } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import '../../../css/verify-document.css';

type Props = {
    code: string;
    limited: boolean;
    result: {
        type: string;
        period_name: string | null;
        name: string;
        issued_text: string;
    } | null;
};

/** Public check of a Certificate of Employment or payslip copy by its printed code. No sign-in. */
export default function VerifyDocument({ code, limited, result }: Props) {
    return (
        <>
            <Head title="Verify a document | ATIERA Hotel & Restaurant">
                <meta name="robots" content="noindex" />
            </Head>
            <main className="verify">
                <p className="brand">
                    <img
                        src="/picture/logo2.png"
                        alt=""
                        width={48}
                        height={48}
                    />
                    <br />
                    <strong>ATIERA Hotel &amp; Restaurant</strong>
                </p>
                <section className="card">
                    <h1>Verify a document</h1>
                    <p className="muted">
                        Enter the verification code printed at the bottom of a
                        Certificate of Employment or payslip copy.
                    </p>
                    <form method="get">
                        <label>
                            {translate("Verification code")}<input
                                name="code"
                                defaultValue={code}
                                maxLength={12}
                                required
                                autoComplete="off"
                                placeholder="10 characters, for example 3FA91C07BE"
                            />
                        </label>
                        <button type="submit">{translate("Verify")}</button>
                    </form>
                    {limited ? (
                        <div className="alert warn" role="status">
                            Too many checks. Please wait a few minutes.
                        </div>
                    ) : result ? (
                        <div className="alert ok" role="status">
                            <strong>Valid document.</strong> {result.type}
                            {result.period_name &&
                                ` (${result.period_name})`}{' '}
                            issued to <strong>{result.name}</strong>  {translate("on")}{' '}
                            {result.issued_text} by ATIERA Hotel &amp;
                            Restaurant Human Resources.
                        </div>
                    ) : (
                        code !== '' && (
                            <div className="alert bad" role="status">
                                <strong>Not found.</strong> No document was
                                issued with this code. Check the code, or
                                contact ATIERA Human Resources.
                            </div>
                        )
                    )}
                </section>
            </main>
        </>
    );
}
