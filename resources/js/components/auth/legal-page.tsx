import { tk, t as translate  } from '@/lib/i18n';
import { Fragment, useEffect, type ReactNode } from 'react';
import AuthLayout from '@/layouts/auth-layout';

export type LegalSection = { id: string; title: string; body: ReactNode };

type Props = {
    current: 'terms' | 'privacy';
    title: string;
    heroCopy: string;
    updated: { iso: string; text: string };
    intro: string;
    sections: LegalSection[];
    note?: string;
};

const other = {
    terms: { href: 'privacy-policy.php', label: tk('Privacy Policy') },
    privacy: { href: 'terms.php', label: tk('Terms & Conditions') },
} as const;

/** Terms & Conditions and Privacy Policy share this page; styles come from public/assets/css/legal.css. */
export default function LegalPage({
    current,
    title,
    heroCopy,
    updated,
    intro,
    sections,
    note,
}: Props) {
    useEffect(() => {
        document.body.classList.add('legal-page');
        return () => document.body.classList.remove('legal-page');
    }, []);
    const label =
        current === 'terms' ? translate('Terms and Conditions') : translate('Privacy Policy');
    return (
        <AuthLayout title={translate("ATIERA — :value1", { value1: title })}>
            <a className="legal-skip-link" href="#legal-document">
                {translate("Skip to content")}</a>
            <div className="legal-masthead" id="top">
                <header className="legal-header">
                    <a
                        className="legal-brand"
                        href="/"
                        aria-label={translate("ATIERA home")}
                    >
                        <img
                            src="/picture/logo.png"
                            alt="ATIERA Hotel and Restaurant"
                        />
                    </a>
                    <nav className="legal-nav" aria-label={translate("Legal pages")}>
                        <a
                            href="privacy-policy.php"
                            aria-current={
                                current === 'privacy' ? 'page' : undefined
                            }
                        >
                            {translate("Privacy Policy")}</a>
                        <a
                            href="terms.php"
                            aria-current={
                                current === 'terms' ? 'page' : undefined
                            }
                        >
                            {translate("Terms & Conditions")}</a>
                    </nav>
                </header>
                <div className="legal-hero">
                    <div className="legal-eyebrow">{translate("ATIERA Legal Center")}</div>
                    <h1>{title}</h1>
                    <p className="legal-hero-copy">{heroCopy}</p>
                    <div className="legal-updated">
                        <span>{translate("Last updated")}</span>
                        <time dateTime={updated.iso}>{updated.text}</time>
                    </div>
                </div>
            </div>

            <div className="legal-content-wrap" id="legal-content">
                <div className="legal-layout">
                    <aside
                        className="legal-toc"
                        aria-label={translate(":value1 sections", { value1: label })}
                    >
                        <p className="legal-toc-title">{translate("On this page")}</p>
                        <nav aria-label={translate(":value1 contents", { value1: label })}>
                            {sections.map((section, index) => (
                                <a key={section.id} href={`#${section.id}`}>
                                    <span>
                                        {String(index + 1).padStart(2, '0')}
                                    </span>
                                    <span>{section.title}</span>
                                </a>
                            ))}
                        </nav>
                        <a
                            className="legal-toc-switch"
                            href={other[current].href}
                        >
                            {translate("Also see")}<br />
                            <strong>{translate(other[current].label)} →</strong>
                        </a>
                    </aside>

                    <main
                        className="legal-document"
                        id="legal-document"
                        tabIndex={-1}
                    >
                        <div className="legal-intro">
                            <p>{intro}</p>
                        </div>
                        {sections.map((section, index) => (
                            <Fragment key={section.id}>
                                <h2 id={section.id}>
                                    {index + 1}. {section.title}
                                </h2>
                                {section.body}
                            </Fragment>
                        ))}
                        {note && <p className="legal-note">{note}</p>}
                        <footer className="legal-document-footer">
                            <span>© 2026 ATIERA BSIT 4101 CLUSTER 1</span>
                            <a href="#top">{translate("Back to top ↑")}</a>
                        </footer>
                    </main>
                </div>
            </div>
            <footer className="legal-site-footer">
                {translate("ATIERA Hotel & Restaurant · Privacy and service information")}</footer>
        </AuthLayout>
    );
}
