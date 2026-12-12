/*
 * PDF / Excel of a report table on screen (legacy public/assets/js/table-export.js). The rows sent are the ones the
 * person can see with the current filters; protection, watermark and the export register are applied on the server
 * (HeaderController::exportTable). Opt a table out with data-no-export; leave a column out with data-export-ignore.
 */

const MAX_ROWS = 10000;
const BLOCKS =
    /^(DIV|P|LI|UL|OL|H[1-6]|TR|SECTION|ARTICLE|DD|DT|TABLE|HEADER|FOOTER)$/;
const SKIP_HEADER =
    /^(actions?|options?|manage|tools?|select|send|run|review|#)?$/i;
const FILTER_NAME =
    /search|filter|from|to|date|status|employee|department|month|year|period|type|role|module|keyword|q$/i;

const clean = (text: string) =>
    text
        .split("\n")
        .map((line) => line.replace(/\s+/g, " ").trim())
        .filter(Boolean)
        .join("\n");

/** The readable text of a cell: line breaks kept, buttons and form controls left out. */
function cellText(cell: HTMLTableCellElement): string {
    if (cell.hasAttribute("data-export"))
        return clean(cell.getAttribute("data-export") ?? "");
    const copy = cell.cloneNode(true) as HTMLElement;
    copy.querySelectorAll("select").forEach((select) => {
        const original =
            (cell.querySelector(
                `select[name="${select.name || ""}"]`,
            ) as HTMLSelectElement | null) ?? select;
        const option = original.options[original.selectedIndex];
        select.replaceWith(
            document.createTextNode(
                option && original.value ? option.text : "",
            ),
        );
    });
    copy.querySelectorAll(
        "button, input, textarea, script, style, svg, .sr-only, [data-export-ignore], [hidden]",
    ).forEach((node) => node.remove());
    copy.querySelectorAll("br").forEach((br) => br.replaceWith("\n"));
    copy.querySelectorAll("*").forEach((node) => {
        if (BLOCKS.test(node.tagName)) node.append("\n");
    });
    return clean(copy.textContent ?? "");
}

function headerCells(table: HTMLTableElement): HTMLTableCellElement[] {
    const rows = table.tHead ? table.tHead.rows : null;
    const row =
        rows && rows.length
            ? rows[rows.length - 1]
            : table.rows[0]?.querySelector("th")
              ? table.rows[0]
              : null;
    return row ? Array.from(row.cells) : [];
}

/** Report tables only: a header row, data rows, not mostly form fields, not in a dialog or the chatbot. */
function exportable(table: HTMLTableElement): boolean {
    if (
        table.closest(
            '[data-no-export], dialog, [role="dialog"], aside, nav, [id*="chatbot" i]',
        )
    )
        return false;
    if (headerCells(table).length < 2) return false;
    let cells = 0;
    let controls = 0;
    Array.from(table.tBodies).forEach((body) =>
        Array.from(body.rows)
            .slice(0, 20)
            .forEach((row) =>
                Array.from(row.cells).forEach((cell) => {
                    cells++;
                    if (
                        cell.querySelector(
                            'input:not([type="checkbox"]):not([type="hidden"]):not([type="radio"]), select, textarea',
                        )
                    )
                        controls++;
                }),
            ),
    );
    return !(cells && controls / cells > 0.5);
}

export function titleFor(table: HTMLTableElement): string {
    const h1 = document.querySelector("main h1");
    const pageTitle = h1
        ? clean(h1.textContent ?? "").split("\n")[0]
        : document.title.split("|")[0].split("-")[0].trim();
    const label = table.getAttribute("aria-label") ?? "";
    return label && label.toLowerCase() !== pageTitle.toLowerCase()
        ? `${pageTitle} — ${label}`
        : pageTitle;
}

/** The report tables on the page, with a title for each. */
export function exportableTables(): {
    table: HTMLTableElement;
    title: string;
}[] {
    return Array.from(document.querySelectorAll("main table"))
        .filter(
            (t): t is HTMLTableElement =>
                t instanceof HTMLTableElement && exportable(t),
        )
        .map((table) => ({ table, title: titleFor(table) }));
}

function filtersFor(table: HTMLTableElement): Record<string, string> {
    const filters: Record<string, string> = {};
    new URLSearchParams(window.location.search).forEach((value, name) => {
        if (value && !/^(page|id|export|_token)$/i.test(name))
            filters[name] = value;
    });
    document
        .querySelectorAll<HTMLInputElement | HTMLSelectElement>(
            "main input, main select",
        )
        .forEach((field) => {
            if (
                table.contains(field) ||
                !field.value ||
                field.closest('[role="dialog"], form[method="post" i]')
            )
                return;
            if (
                /^(hidden|password|submit|button|checkbox|radio|file)$/i.test(
                    field.type || "",
                )
            )
                return;
            const name =
                field.name ||
                field.id ||
                field.getAttribute("aria-label") ||
                "";
            if (!FILTER_NAME.test(name) || Object.keys(filters).length >= 12)
                return;
            const label = field.labels?.[0]
                ? clean(field.labels[0].textContent ?? "").split("\n")[0]
                : field.getAttribute("placeholder") || name;
            filters[label.replace(/:$/, "") || name] =
                field instanceof HTMLSelectElement && field.selectedIndex >= 0
                    ? field.options[field.selectedIndex].text
                    : field.value;
        });
    return filters;
}

function collect(table: HTMLTableElement): {
    columns: string[];
    rows: string[][];
} {
    const keep: { index: number; label: string }[] = [];
    headerCells(table).forEach((th, index) => {
        const label = cellText(th);
        if (!th.hasAttribute("data-export-ignore") && !SKIP_HEADER.test(label))
            keep.push({ index, label });
    });
    const data: string[][] = [];
    Array.from(table.tBodies).forEach((body) =>
        Array.from(body.rows).forEach((row) => {
            if (
                row.hidden ||
                (row.cells.length === 1 && row.cells[0].colSpan > 1)
            )
                return; // "No records" row
            data.push(
                keep.map((column) =>
                    row.cells[column.index]
                        ? cellText(row.cells[column.index])
                        : "",
                ),
            );
        }),
    );
    const used = keep.map((_, i) => data.some((row) => row[i] !== ""));
    return {
        columns: keep.filter((_, i) => used[i]).map((c) => c.label),
        rows: data.map((row) => row.filter((_, i) => used[i])),
    };
}

/** Sends the table to the export endpoint in a new tab; returns a problem to show, or null. */
export function exportTable(
    table: HTMLTableElement,
    format: "pdf" | "xlsx",
    endpoint: string,
    token: string,
): string | null {
    const data = collect(table);
    if (!data.rows.length)
        return "There are no rows to export. Change the filters and try again.";
    if (data.rows.length > MAX_ROWS)
        return `This table has more than ${MAX_ROWS} rows. Narrow the filters and export again.`;
    const form = document.createElement("form");
    form.method = "post";
    form.action = endpoint;
    form.target = "_blank";
    form.hidden = true;
    const payload = JSON.stringify({
        format,
        page: window.location.pathname,
        title: titleFor(table),
        filters: filtersFor(table),
        columns: data.columns,
        rows: data.rows,
    });
    for (const [name, value] of [
        ["_token", token],
        ["payload", payload],
    ]) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }
    document.body.appendChild(form);
    form.submit();
    form.remove();
    return null;
}
