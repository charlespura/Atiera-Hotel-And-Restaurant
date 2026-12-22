import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import { FlashMessage } from '@/components/erp';
import {
    FrameMessage,
    FrameMessageProvider,
} from '@/components/shell/frame-message';
import { PageBoundary, PageCrashed } from '@/components/shell/page-boundary';
import { VisitStatus } from '@/components/shell/visit-status';
import ErrorPage from '@/pages/shared/error';

const props = vi.hoisted(() => ({ current: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: () => null,
    router: { on: () => () => {} },
    usePage: () => ({ props: props.current, url: '/' }),
}));

test('the frame shows every result once, and the page does not repeat it', () => {
    props.current = { flash: { success: 'Saved.', warning: 'Check dates.' } };
    const html = renderToStaticMarkup(
        <>
            <FrameMessage />
            <FrameMessageProvider>
                <FlashMessage />
            </FrameMessageProvider>
        </>,
    );
    expect(html.match(/Saved\./g)).toHaveLength(1);
    expect(html).toContain('Check dates.');
    // Outside the staff frame (careers, booking) the page still shows it.
    expect(renderToStaticMarkup(<FlashMessage />)).toContain('Check dates.');
});

test('says when it is loading, working or offline, and nothing when idle', () => {
    const html = (state: 'idle' | 'loading' | 'saving' | 'offline') =>
        renderToStaticMarkup(<VisitStatus state={state} />);
    expect(html('idle')).not.toContain('<span>');
    expect(html('loading')).toContain('Loading…');
    expect(html('saving')).toContain('Please wait…');
    expect(html('offline')).toContain('role="alert"');
});

test('a crashed page offers a way forward, and the next page starts fresh', () => {
    expect(renderToStaticMarkup(<PageCrashed />)).toContain('Try again');
    const failed = { ...PageBoundary.getDerivedStateFromError(), page: '/a' };
    const same = { page: '/a', children: null };
    const next = { page: '/b', children: null };
    const state = failed as { failed: boolean; page: string };
    expect(PageBoundary.getDerivedStateFromProps(same, state)).toBeNull();
    expect(PageBoundary.getDerivedStateFromProps(next, state)).toEqual({
        failed: false,
        page: '/b',
    });
});

test('each error page has one main button', () => {
    for (const status of [403, 404, 419, 429, 500, 503]) {
        const html = renderToStaticMarkup(
            <ErrorPage
                status={status}
                message={null}
                home="/shared/dashboard"
            />,
        );
        expect(html.match(/ui-button-primary/g)).toHaveLength(1);
    }
});
