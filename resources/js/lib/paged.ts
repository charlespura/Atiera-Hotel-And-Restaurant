import { router } from '@inertiajs/react';
import { query } from '@/components/erp';
import type { ServerPages } from '@/components/erp';
import { t } from '@/lib/i18n';

/** One page of a long list, as the server sends it (app/Support/ListPage.php). */
export type Paged<Row> = {
    rows: Row[];
    q: string;
    page: number;
    pages: number;
    total: number;
};

/**
 * The `server` prop of a DataTable for a paged list. `filters` are the tab and whatever else the address keeps, `label`
 * says what can be searched, and `props` are the page props a search asks for again. A second list on the same page
 * needs a `prefix`, the one its controller gave ListPage::from().
 */
export function paging(
    base: string,
    { q, page, pages, total }: Omit<Paged<unknown>, 'rows'>,
    filters: Record<string, string>,
    label: string,
    props: string[],
    prefix = '',
): ServerPages {
    const href = (text: string, target?: number) =>
        base +
        query({ ...filters, [`${prefix}q`]: text, [`${prefix}page`]: target });

    return {
        page,
        pages,
        total,
        href: (target) => href(q, target),
        search: {
            value: q,
            label,
            onSearch: (text) =>
                router.get(
                    href(text),
                    {},
                    {
                        only: props,
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                ),
        },
    };
}

/** What an empty table says: nothing found for the search, or the list's own text. */
export const nothing = (q: string, empty: string) =>
    q ? t('Nothing found for “:text”.', { text: q }) : empty;
