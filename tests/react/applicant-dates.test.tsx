import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vitest';
import Application from '@/pages/hr1/applicants/application';

vi.mock('@/layouts/app-layout', () => ({ default: () => null }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: () => null,
    router: { on: () => () => {} },
    useForm: (data: object) => ({ data, errors: {}, processing: false }),
    usePage: () => ({ props: { auth: { permissions: [] } }, url: '/' }),
}));

// A date column arrives as "1995-01-05", with no time: it used to crash the whole page.
test('an application with a birth date and an offer shows its dates', () => {
    const props = {
        application: {
            application_id: 'a1',
            posting_id: 'p1',
            reference_no: 'APP-1',
            stage: 'Offer',
            first_name: 'Ana',
            last_name: 'Reyes',
            posting_title: 'Cook',
            created_at: '2026-12-20 14:05:00',
            email: 'ana@example.test',
            dob: '1995-01-05',
            assessment_score: null,
        },
        answers: {},
        interviews: [],
        panels: {},
        history: [],
        employees: [],
        offers: [
            {
                offer_id: 'o1',
                salary_amount: 20000,
                status: 'Accepted',
                start_date: '2027-01-04',
                expires_at: '2026-12-30',
                created_at: '2026-12-21 09:00:00',
            },
        ],
        activeOffer: null,
        contracts: [],
        positions: [],
        closed: true,
        hireStatus: { missing_requirements: [] },
        movableStages: [],
        rounds: [],
        modes: [],
        interviewStatuses: [],
    } as unknown as ComponentProps<typeof Application>;
    const html = renderToStaticMarkup(<Application {...props} />);
    for (const shown of [
        'Dec 20, 2026 2:05 PM',
        'Jan 5, 1995',
        'Jan 4, 2027',
        'Dec 30, 2026',
    ]) {
        expect(html).toContain(shown);
    }
});
