import { Component } from 'react';
import type { ReactNode } from 'react';
import { t } from '@/lib/i18n';

type Props = { children: ReactNode; page: string };
type State = { failed: boolean; page: string };

/** A page that crashes while drawing shows this instead of a blank screen; the menu keeps working. */
export class PageBoundary extends Component<Props, State> {
    state: State = { failed: false, page: this.props.page };

    static getDerivedStateFromError(): Partial<State> {
        return { failed: true };
    }

    /** Opening another page starts fresh. */
    static getDerivedStateFromProps(
        props: Props,
        state: State,
    ): Partial<State> | null {
        return props.page === state.page
            ? null
            : { failed: false, page: props.page };
    }

    render() {
        return this.state.failed ? <PageCrashed /> : this.props.children;
    }
}

export function PageCrashed() {
    return (
        <section className="hr-card hr-page-state" role="alert">
            <h2>{t('This page could not be shown')}</h2>
            <p>
                {t(
                    'Something went wrong while opening it. Your saved records are safe. Try again, and tell IT if it keeps happening.',
                )}
            </p>
            <div className="hr-actions">
                <button
                    type="button"
                    className="ui-button ui-button-primary"
                    onClick={() => window.location.reload()}
                >
                    {t('Try again')}
                </button>
                <a
                    className="ui-button ui-button-secondary"
                    href="/shared/dashboard"
                >
                    {t('Go to the dashboard')}
                </a>
            </div>
        </section>
    );
}
