import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import { ConfigurationLayout } from '@/components/shell/configuration-layout';
import ShiftRequestStatuses from '@/pages/hr3/shift/status-type';
import ConfigurableTypes from '@/pages/shared/settings/configurable-types';

vi.mock('@/layouts/app-layout', () => ({ default: () => null }));
vi.mock('@inertiajs/react', async () => {
    const { createElement } = await import('react');
    return {
        Head: () => null,
        // Shows whether a link keeps the page's scroll place.
        Link: ({
            preserveScroll,
            ...props
        }: { preserveScroll?: boolean } & Record<string, unknown>) =>
            createElement('a', {
                ...props,
                'data-preserve-scroll': preserveScroll ? 'true' : undefined,
            }),
        router: {},
        usePage: () => ({ props: {} }),
    };
});

type Spec = Parameters<typeof ConfigurableTypes>[0]['spec'];
type Row = Parameters<typeof ConfigurableTypes>[0]['types'][number];

function renderGroup(
    group: string,
    path = '/example/types',
    canManageStatuses = false,
    spec: Partial<Spec> = {},
    types: Row[] = [],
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
                    ...spec,
                }}
                types={types}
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

const row = (over: Partial<Row>): Row => ({
    type_id: 't1',
    name: 'Regular',
    description: '',
    behavior_key: null,
    is_active: true,
    sort_order: 10,
    system: false,
    used: 0,
    ...over,
});

test('the Classification column shows only for types that have classifications', () => {
    const customers = renderGroup(
        'customer_type',
        '/fin/financials/customer-types',
        false,
        {},
        [row({})],
    );
    expect(customers).not.toContain('Classification');
    expect(customers.match(/<th /g)).toHaveLength(5);

    const trips = renderGroup(
        'fleet_trip_type',
        '/log2/fleet/trip-types',
        false,
        {
            behaviors: {
                standard: 'Standard trip',
                guest_transfer: 'Guest transfer',
            },
        },
        [row({ behavior_key: 'guest_transfer' })],
    );
    expect(trips).toContain('Classification');
    expect(trips).toContain('Guest transfer');
});

test('type menu links keep the scroll place and show each type icon', () => {
    const html = renderToStaticMarkup(
        <ConfigurationLayout
            configuration={{
                group: 'shift_request_type',
                dedicated: false,
                groups: {
                    shift_request_type: 'Shift request types',
                    shift_status: 'Status types',
                    claim_event_type: 'Claim event types',
                },
                paths: {
                    shift_request_type: '/hr3/shift/request-types',
                    shift_status: '/hr3/shift/status-type',
                    claim_event_type: '/hr3/claims/event-types',
                },
                icons: {
                    shift_request_type: 'repeat',
                    shift_status: 'badge-check',
                },
            }}
            tabs={[]}
        >
            <p>Panel</p>
        </ConfigurationLayout>,
    );
    const links = html.match(/<a [^>]*>/g) ?? [];
    expect(links).toHaveLength(3);
    for (const link of links) {
        expect(link).toContain('data-preserve-scroll="true"');
    }
    expect(html).toContain('lucide-badge-check');
    expect(html).toContain('lucide-repeat');
    // A type without its own icon falls back to the settings icon.
    expect(html).toContain('lucide-settings');
});

test('types that can be removed get a delete button instead of a menu', () => {
    const html = renderGroup(
        'vehicle_type',
        '/log2/fleet/vehicle-types',
        false,
        {},
        [
            row({ type_id: 'a', name: 'Van' }),
            row({ type_id: 'b', name: 'Bus', used: 3 }),
            row({ type_id: 'c', name: 'Car', system: true }),
            row({ type_id: 'd', name: 'Old', used: 2, is_active: false }),
        ],
    );
    expect(html).not.toContain('More actions');
    expect(html).toContain('aria-label="Delete Van"');
    expect(html).toContain('aria-label="Deactivate Bus"');
    expect(html).not.toContain('Delete Car');
    expect(html).not.toMatch(/(Delete|Deactivate) Old/);
    expect(html.match(/ui-action-delete/g)).toHaveLength(2);
});
