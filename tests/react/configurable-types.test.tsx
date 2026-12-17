import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import { ConfigurationLayout } from '@/components/shell/configuration-layout';
import ShiftRequestStatuses from '@/pages/hr3/shift/status-type';
import ConfigurableTypes from '@/pages/shared/settings/configurable-types';

vi.mock('@/layouts/app-layout', () => ({ default: () => null }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: 'a',
    router: {},
    usePage: () => ({ props: {} }),
}));

function renderGroup(
    group: string,
    path = '/example/types',
    canManageStatuses = false,
) {
    const groups: Record<string, string> = { [group]: 'Available types' };
    const paths: Record<string, string> = { [group]: path };
    const related = [
        { href: '/hr3/time-attendance/rules', label: 'Attendance rules' },
    ];
    if (canManageStatuses) {
        groups.shift_status = 'Status types';
        paths.shift_status = '/hr3/shift/status-type';
    }
    return renderToStaticMarkup(
        <ConfigurationLayout
            configuration={{ group, groups, paths, dedicated: false }}
            tabs={[]}
        >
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
            />
        </ConfigurationLayout>,
    );
}

test('HR3 links directly to the permitted status editor on desktop and mobile', () => {
    const html = renderGroup(
        'shift_request_type',
        '/hr3/shift/request-types',
        true,
    );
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
    expect(html).not.toContain('Attendance rules');
    expect(html).toContain('Filter by status');
});

test('HR3 groups expose related editors in collapsed details', () => {
    for (const group of ['shift_request_type', 'claim_event_type']) {
        const html = renderGroup(group);
        expect(html).toContain('Related HR3 settings');
        expect(html).toContain('Attendance rules');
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

test('selected status editor stays alongside the highlighted HR3 navigation', () => {
    const html = renderToStaticMarkup(
        <ConfigurationLayout
            configuration={{
                group: 'shift_status',
                dedicated: true,
                groups: {
                    shift_status: 'Status types',
                    shift_request_type: 'Shift request types',
                },
                paths: {
                    shift_status: '/hr3/shift/status-type',
                    shift_request_type: '/hr3/shift/request-types',
                },
            }}
            tabs={[]}
        >
            <ShiftRequestStatuses
                csrfToken=""
                statuses={[]}
                editing={null}
                editingSystem={false}
            />
        </ConfigurationLayout>,
    );
    expect(html).toContain('aria-current="page"');
    expect(html).toContain('Shift request types');
    expect(html).toContain('How statuses work');
    expect(html).toContain('Add status');
    expect(html).toContain('All statuses');
});
