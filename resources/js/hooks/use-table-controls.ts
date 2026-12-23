import { t } from '@/lib/i18n';
import { Fragment, isValidElement, useMemo, useState } from 'react';
import type { ReactNode } from 'react';

/*
 * Search, sorting, page size and page for a table whose rows the page already has, with main's DataTables
 * defaults (public/assets/js/datatables.js): 10 per page, 10 / 25 / 50 / 100, the server's order until a column is
 * clicked, and a column headed "", "Actions", "Options"… is not sortable.
 */
export const PAGE_SIZES = [10, 25, 50, 100];
export const SMALL = 10;
const NOT_SORTABLE = /^(actions?|options?|manage|tools?|select|#)?$/i;

/** The visible text of a cell: what DataTables searched and sorted on. */
export function textOf(node: ReactNode): string {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }
    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }
    if (Array.isArray(node)) {
        return node.map(textOf).join(' ');
    }
    if (isValidElement(node)) {
        return textOf((node.props as { children?: ReactNode }).children);
    }

    return '';
}

/** True when a cell shows nothing, or only a dash: a phone card leaves that line out. */
export function isBlank(node: ReactNode): boolean {
    if (Array.isArray(node)) {
        return node.every(isBlank);
    }
    if (isValidElement(node)) {
        const { children } = node.props as { children?: ReactNode };

        // A component or a picture shows something of its own.
        return (
            (node.type === Fragment || typeof node.type === 'string') &&
            children !== undefined &&
            isBlank(children)
        );
    }

    return (
        node === null ||
        node === undefined ||
        typeof node === 'boolean' ||
        (typeof node === 'string' && /^\s*[—–-]?\s*$/.test(node))
    );
}

export function sortable(label: string): boolean {
    return !NOT_SORTABLE.test(label.trim()) && !['Actions', 'Action', 'Options'].some((key) => t(key) === label.trim());
}

const collator = new Intl.Collator(undefined, {
    numeric: true,
    sensitivity: 'base',
});

/** Numbers, money and dates sort by value; the rest as words. */
function compare(a: string, b: string): number {
    const number = (value: string) => {
        const cleaned = value.replace(/[₱,%\s]/g, '');
        return cleaned !== '' && /^-?\d+(\.\d+)?$/.test(cleaned)
            ? Number(cleaned)
            : null;
    };
    const x = number(a);
    const y = number(b);
    if (x !== null && y !== null) {
        return x - y;
    }
    const dateA = Date.parse(a);
    const dateB = Date.parse(b);
    if (
        !Number.isNaN(dateA) &&
        !Number.isNaN(dateB) &&
        /\d/.test(a) &&
        /\d/.test(b)
    ) {
        return dateA - dateB;
    }

    return collator.compare(a, b);
}

export function useTableControls<Row>(
    rows: Row[],
    values: (row: Row) => string[],
) {
    const [search, setSearch] = useState('');
    const [sort, setSort] = useState<{
        column: number;
        direction: 'asc' | 'desc';
    } | null>(null);
    const [pageSize, setPageSize] = useState(10);
    const [page, setPage] = useState(1);

    const filtered = useMemo(() => {
        const words = search.toLowerCase().split(/\s+/).filter(Boolean);
        const indexed = rows.map((row) => ({ row, cells: values(row) }));
        const matching =
            words.length === 0
                ? indexed
                : indexed.filter(({ cells }) => {
                      const text = cells.join(' ').toLowerCase();
                      return words.every((word) => text.includes(word));
                  });
        if (sort) {
            const factor = sort.direction === 'asc' ? 1 : -1;
            matching.sort(
                (a, b) =>
                    factor *
                    compare(
                        a.cells[sort.column] ?? '',
                        b.cells[sort.column] ?? '',
                    ),
            );
        }

        return matching.map(({ row }) => row);
        // `values` is rebuilt every render; the rows and settings decide the result.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [rows, search, sort]);

    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const current = Math.min(page, pages);
    const start = (current - 1) * pageSize;

    return {
        search,
        setSearch: (value: string) => {
            setSearch(value);
            setPage(1);
        },
        sort,
        toggleSort: (column: number) => {
            setSort((now) =>
                now?.column === column
                    ? {
                          column,
                          direction: now.direction === 'asc' ? 'desc' : 'asc',
                      }
                    : { column, direction: 'asc' },
            );
            setPage(1);
        },
        pageSize,
        setPageSize: (size: number) => {
            setPageSize(size);
            setPage(1);
        },
        page: current,
        pages,
        setPage,
        total: rows.length,
        filtered: filtered.length,
        start,
        /** Every matching row, in order (a server-paged table shows them all). */
        rows: filtered,
        visible: filtered.slice(start, start + pageSize),
    };
}

/** Page numbers with gaps, like DataTables' pager: 1 … 4 5 6 … 12. */
export function pageNumbers(page: number, pages: number): (number | null)[] {
    if (pages <= 7) {
        return Array.from({ length: pages }, (_, index) => index + 1);
    }
    if (page <= 4) {
        return [1, 2, 3, 4, 5, null, pages];
    }
    if (page >= pages - 3) {
        return [1, null, pages - 4, pages - 3, pages - 2, pages - 1, pages];
    }

    return [1, null, page - 1, page, page + 1, null, pages];
}
