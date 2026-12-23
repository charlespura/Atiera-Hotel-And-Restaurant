import type { Dish, Line } from './types';

/**
 * Taps on the POS wait in a row and are sent one request at a time. Until the server answers, the bill on screen
 * shows them already, so a waiter never waits between two dishes.
 */
export type Job =
    | { kind: 'add'; dishes: Record<string, { dish: Dish; qty: number }> }
    | { kind: 'change'; line: Line; qty: number; notes: string };

export type ShownLine = Line & { waiting?: boolean };

const sameLine = (line: Line, dishId: string) =>
    line.menu_item_id === dishId &&
    !line.sent_at &&
    line.kitchen_status === 'New' &&
    !line.notes;

/** Put a tap at the end of the row, together with the last one when both can go in one request. */
export function enqueue(jobs: Job[], job: Job, sending: boolean): Job[] {
    const last = jobs.at(-1);
    const free = jobs.length > (sending ? 1 : 0) ? last : undefined;
    if (free?.kind === 'add' && job.kind === 'add') {
        const dishes = { ...free.dishes };
        for (const [id, more] of Object.entries(job.dishes)) {
            dishes[id] = {
                dish: more.dish,
                qty: Math.min(50, (dishes[id]?.qty ?? 0) + more.qty),
            };
        }
        return [...jobs.slice(0, -1), { kind: 'add', dishes }];
    }
    if (
        free?.kind === 'change' &&
        job.kind === 'change' &&
        free.line.line_id === job.line.line_id
    ) {
        return [...jobs.slice(0, -1), job];
    }
    return [...jobs, job];
}

/** The bill's lines as they will be once the waiting taps are saved. */
export function withJobs(lines: Line[], jobs: Job[]): ShownLine[] {
    let shown: ShownLine[] = lines;
    for (const job of jobs) {
        if (job.kind === 'change') {
            shown = shown
                .map((line) =>
                    line.line_id === job.line.line_id
                        ? {
                              ...line,
                              qty: job.qty,
                              notes: job.notes || null,
                              waiting: true,
                          }
                        : line,
                )
                .filter((line) => line.qty > 0);
            continue;
        }
        for (const [id, { dish, qty }] of Object.entries(job.dishes)) {
            const at = shown.findIndex((line) => sameLine(line, id));
            shown =
                at >= 0
                    ? shown.map((line, index) =>
                          index === at
                              ? {
                                    ...line,
                                    qty: Number(line.qty) + qty,
                                    waiting: true,
                                }
                              : line,
                      )
                    : [
                          ...shown,
                          {
                              line_id: `new-${id}`,
                              menu_item_id: id,
                              name: dish.name,
                              qty,
                              unit_price: dish.price,
                              notes: null,
                              sent_at: null,
                              kitchen_status: 'New',
                              waiting: true,
                          },
                      ];
        }
    }
    return shown;
}

/**
 * What still goes to the kitchen on top, the dish tapped last first, then the rest as it was. The order of the taps
 * decides, so a dish keeps its place once it is saved.
 */
export function newestFirst(lines: ShownLine[], tapped: string[]): ShownLine[] {
    const isNew = (line: ShownLine) =>
        !line.sent_at && line.kitchen_status === 'New';
    const place = (line: ShownLine) => tapped.indexOf(line.menu_item_id);
    return [
        ...lines.filter(isNew).sort((a, b) => place(b) - place(a)),
        ...lines.filter((line) => !isNew(line)),
    ];
}

/** Banknotes a guest would hand over for this amount: exact, then the next 50, 100, 500 and 1,000. */
export function cashChoices(total: number): number[] {
    const next = [50, 100, 500, 1000].map(
        (note) => Math.ceil(total / note) * note,
    );
    return [...new Set([Math.round(total * 100) / 100, ...next])].slice(0, 5);
}
