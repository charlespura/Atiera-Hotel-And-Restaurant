import { confirmBefore } from './step-up-dialog';
import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { exportableTables, exportTable } from '@/lib/table-export';

/*
 * main's PDF / Excel bar above each report table (public/assets/js/table-export.js): "🔒 Export  PDF  Excel" right
 * above the table, only on report pages (the `tableExport` prop). Like main it is plain DOM placed before the table
 * (or its DataTables / scroll wrapper) and rescanned when the page changes; bars of tables that are gone are removed.
 */
export function TableExportBars() {
    const { tableExport } = usePage().props;

    useEffect(() => {
        if (!tableExport) {
            return;
        }
        const locked = tableExport.level !== 'none';
        const bars = new Map<HTMLTableElement, HTMLElement>();

        const button = (
            text: string,
            format: 'pdf' | 'xlsx',
            table: HTMLTableElement,
            note: HTMLElement,
        ) => {
            const element = document.createElement('button');
            element.type = 'button';
            element.className =
                'ui-button ui-button-secondary hr-export-button';
            element.textContent = text;
            element.title = locked
                ? `Download as ${text}; the file is locked with a one-time password shown after export`
                : `Download this table as ${text}`;
            const send = () => {
                const problem = exportTable(
                    table,
                    format,
                    tableExport.endpoint,
                    tableExport.token,
                );
                note.textContent = problem ?? '';
                note.hidden = !problem;
            };
            element.addEventListener('click', () => {
                if (tableExport.level === 'confirm') void confirmBefore('export this report', send);
                else send();
            });
            return element;
        };

        const scan = () => {
            bars.forEach((bar, table) => {
                if (!table.isConnected) {
                    bar.remove();
                    bars.delete(table);
                }
            });
            for (const { table } of exportableTables()) {
                if (bars.has(table)) {
                    continue;
                }
                let anchor: HTMLElement =
                    (table.closest('.dt-container') as HTMLElement | null) ??
                    table;
                const parent = anchor.parentElement;
                if (
                    anchor === table &&
                    parent &&
                    parent.children.length === 1 &&
                    parent.tagName !== 'MAIN'
                ) {
                    anchor = parent; // the scroll wrapper
                }
                if (
                    anchor.parentElement?.classList.contains('ui-table-scroll')
                ) {
                    anchor = anchor.parentElement;
                }
                const bar = document.createElement('div');
                bar.className = 'hr-export-bar';
                const label = document.createElement('span');
                label.className = 'hr-export-label';
                label.textContent = locked ? '🔒 Export' : 'Export';
                label.title = locked
                    ? 'Files are locked with a one-time password shown after export'
                    : 'Download this table';
                const note = document.createElement('span');
                note.setAttribute('role', 'alert');
                note.className = 'text-[var(--danger-text)]';
                note.hidden = true;
                bar.append(
                    note,
                    label,
                    button('PDF', 'pdf', table, note),
                    button('Excel', 'xlsx', table, note),
                );
                anchor.before(bar);
                bars.set(table, bar);
            }
        };

        let timer: number | undefined;
        const later = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(scan, 200);
        };
        scan();
        const main = document.querySelector('main.hr-page');
        const observer = new MutationObserver((records) => {
            if (
                records.some((record) =>
                    [...record.addedNodes].some(
                        (node) =>
                            !(
                                node instanceof HTMLElement &&
                                node.classList.contains('hr-export-bar')
                            ),
                    ),
                )
            ) {
                later();
            }
        });
        if (main) {
            observer.observe(main, { childList: true, subtree: true });
        }
        const stop = router.on('finish', later);

        return () => {
            window.clearTimeout(timer);
            observer.disconnect();
            stop();
            bars.forEach((bar) => bar.remove());
        };
    }, [tableExport]);

    return null;
}
