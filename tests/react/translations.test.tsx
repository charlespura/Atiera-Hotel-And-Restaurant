import { afterEach, describe, expect, test, vi } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import dictionary from '../../lang/fil.json';
import {
    Select,
    StatusBadge,
    RowAction,
    DataTable,
} from '../../resources/js/components/erp';
import { sortable } from '../../resources/js/hooks/use-table-controls';
import { setTranslationsForTest, t, tc } from '../../resources/js/lib/i18n';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: {} }),
    router: { get: vi.fn() },
    Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>,
}));

afterEach(() => setTranslationsForTest('en', {}));

describe('English and Filipino rendered controls', () => {
    test('translates status text and preserves its original colour', () => {
        setTranslationsForTest('fil', dictionary);
        const html = renderToStaticMarkup(<StatusBadge status="Approved" />);
        expect(html).toContain('Aprubado');
        expect(html).toContain('hr-badge-success');
        expect(renderToStaticMarkup(<RowAction kind="delete" />)).toContain(
            'aria-label="Burahin"',
        );
    });

    test('keeps form values and user-configured type names intact', () => {
        setTranslationsForTest('fil', dictionary);
        const html = renderToStaticMarkup(
            <Select
                options={[
                    { value: 'pending', label: t('Pending') },
                    { value: 'custom', label: 'Active' },
                ]}
            />,
        );
        expect(html).toContain('value="pending">Nakabinbin');
        expect(html).toContain('value="custom">Active');
    });

    test('renders translated headings, controls and a whole pagination sentence', () => {
        setTranslationsForTest('fil', dictionary);
        const html = renderToStaticMarkup(
            <DataTable
                label={t('Employees')}
                columns={[{ label: t('Name'), cell: (row: string) => row }]}
                rows={['Ana']}
                rowKey={(row) => row}
                empty={t('Nothing to show.')}
            />,
        );
        expect(html).toContain('Pangalan');
        expect(html).toContain('Maghanap ng mga record');
        expect(html).toContain('Ipinapakita ang 1 hanggang 1 sa 1 na record');
        expect(sortable(t('Actions'))).toBe(false);
        expect(sortable(t('Name'))).toBe(true);
    });

    test('uses context and translates whole phrases without changing their values', () => {
        setTranslationsForTest('fil', dictionary);
        expect(t('Last :count days', { count: 30 })).toBe('Nakaraang 30 araw');
        expect(t('Show :count more', { count: 10 })).toBe(
            'Ipakita ang 10 pang iba',
        );
        expect(t('Open', undefined, 'status')).toBe('Bukas');
        expect(t('Open')).toBe('Buksan');
        expect(t('On')).toBe('Naka-on');
        setTranslationsForTest('en', {});
        expect(t('Open', undefined, 'status')).toBe('Open');
    });

    test('falls back to English and replaces values without interpreting markup', () => {
        setTranslationsForTest('fil', dictionary);
        expect(t('Untranslated text')).toBe('Untranslated text');
        expect(t('Hello, :name', { name: '<Ana>' })).toBe('Kumusta, <Ana>');
        expect(
            tc('{0} No requests|{1} :count request|[2,*] :count requests', 2),
        ).toBe('2 na request');
        setTranslationsForTest('en', {});
        expect(t('Save')).toBe('Save');
        expect(t('Hello, :name', { name: 'Ana' })).toBe('Hello, Ana');
    });
});
