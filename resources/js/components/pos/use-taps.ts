import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { wasRefused } from '@/components/erp';
import { enqueue, newestFirst, withJobs } from './order-lines';
import type { Job } from './order-lines';
import { BILL, base } from './types';
import type { Bill, Dish, Line } from './types';

/** The taps on an open bill: shown at once, sent one after another, and finished before anything else happens. */
export function useTaps(bill: Bill) {
    const jobs = useRef<Job[]>([]);
    const sending = useRef(false);
    const then = useRef<(() => void) | null>(null);
    const latest = useRef(bill);
    const [shown, setShown] = useState<Job[]>([]);
    // The bill as it was when the first job left: once another one is here, that job is in it.
    const [sentWith, setSentWith] = useState<Bill | null>(null);
    const [tapped, setTapped] = useState<string[]>([]);
    const address = `${base}/${bill.order.order_id}/lines`;

    useEffect(() => {
        latest.current = bill;
    }, [bill]);

    const next = () => {
        const job = jobs.current[0];
        if (sending.current) {
            return;
        }
        if (!job) {
            const run = then.current;
            then.current = null;
            run?.();
            return;
        }
        sending.current = true;
        setSentWith(latest.current);
        router.post(
            job.kind === 'add' ? address : `${address}/${job.line.line_id}`,
            job.kind === 'add'
                ? {
                      dishes: Object.entries(job.dishes).map(
                          ([menu_item_id, { qty }]) => ({ menu_item_id, qty }),
                      ),
                  }
                : { qty: job.qty, notes: job.notes },
            {
                only: BILL,
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    if (wasRefused(page)) {
                        jobs.current = [job]; // what waited behind it may no longer be right
                        then.current = null;
                    }
                },
                onError: () => {
                    jobs.current = [job];
                    then.current = null;
                },
                onFinish: () => {
                    jobs.current = jobs.current.slice(1);
                    sending.current = false;
                    setSentWith(null);
                    setShown(jobs.current);
                    next();
                },
            },
        );
    };

    const add = (job: Job) => {
        jobs.current = enqueue(jobs.current, job, sending.current);
        setShown(jobs.current);
        next();
    };

    /** Run something once every tap is saved (at once when nothing waits). */
    const whenSaved = (run: () => void) => {
        if (jobs.current.length === 0) {
            run();
        } else {
            then.current = run;
        }
    };

    // Leaving the page would stop the request on its way: save the taps first, then go.
    useEffect(
        () =>
            router.on('before', (event) => {
                const { visit } = event.detail;
                if (
                    jobs.current.length > 0 &&
                    visit.method === 'get' &&
                    !visit.async &&
                    !visit.prefetch
                ) {
                    event.preventDefault();
                    then.current = () => router.visit(visit.url);
                }
            }),
        [],
    );

    const waiting = sentWith && sentWith !== bill ? shown.slice(1) : shown;
    const lines = newestFirst(withJobs(bill.lines, waiting), tapped);

    return {
        lines,
        busy: waiting.length > 0,
        whenSaved,
        tap: (dish: Dish) => {
            const id = dish.menu_item_id;
            setTapped((now) => (now.includes(id) ? now : [...now, id]));
            add({ kind: 'add', dishes: { [id]: { dish, qty: 1 } } });
        },
        change: (line: Line, qty: number, notes = line.notes ?? '') =>
            add({ kind: 'change', line, qty, notes }),
    };
}
