import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import ConfigurableTypes from '@/pages/shared/settings/configurable-types';

vi.mock('@/layouts/app-layout', () => ({ default: () => null }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: 'a',
    router: {},
    usePage: () => ({ props: {} }),
}));

function renderGroup(group: string, path = '/example/types', canManageStatuses = false) {
    const related = [{ href: '/hr3/shifts', label: 'Shifts' }];
    if (canManageStatuses) {
        related.push({ href: '/hr3/shift/status-type.php', label: 'Status types' });
    }
    return renderToStaticMarkup(
        <ConfigurableTypes
            group={group}
            paths={{ [group]: path }}
            groups={{ [group]: 'Available types' }}
            spec={{
                label: 'Available types',
                description: false,
                behaviors: null,
                inactiveBehaviors: [],
                maxLength: 100,
            }}
            types={[]}
            related={related}
        />,
    );
}

test('HR3 links directly to the permitted status editor on desktop and mobile', () => {
    const html = renderGroup('shift_request_type', '/hr3/shift/request-types', true);
    expect(html).toContain('href="/hr3/shift/status-type"');
    expect(html).toContain('value="shift_status">Status types</option>');
    expect(html).not.toContain('status-type.php');
    expect(html).toContain('Related HR3 settings (1)');
    expect(renderGroup('claim_event_type')).not.toContain('Status types');
});

test('shows only authorized groups and keeps HR3 links out of Financials', () => {
    const html = renderGroup('customer_type');
    expect(html).toContain('FIN · Financials');
    expect(html).not.toContain('HR3');
    expect(html).not.toContain('Shifts');
    expect(html).toContain('Filter by status');
});

test('HR3 groups expose related editors in collapsed details', () => {
    for (const group of ['shift_request_type', 'claim_event_type']) {
        const html = renderGroup(group);
        expect(html).toContain('Related HR3 settings');
        expect(html).toContain('Shifts');
        expect(html).not.toContain('<details open');
    }
});

test('unmapped types remain reachable under General', () => {
    expect(renderGroup('new_group')).toContain('General');
    expect(renderGroup('new_group')).toContain('href="/example/types"');
});

test('legal navigation links directly to its module URL', () => {
    const html = renderGroup('legal_type', '/adm/administrative/legal-types');
    expect(html).toContain('href="/adm/administrative/legal-types"');
    expect(html).not.toContain('?group=');
});
