import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState, Field, Panel, Select, StepForm } from '@/components/erp';
import { Choices, CounterField } from '@/components/erp/choices';
import { Input } from '@/components/ui/input';
import { dateRange, money } from '@/lib/format';
import { t, tc } from '@/lib/i18n';
import { addDays, base } from './types';
import type { NewData, StayAsked } from './types';

/** A booking in two steps: the dates with a free room, then the guest. Prices and free rooms follow the dates. */
export function NewBooking({ data, today }: { data: NewData; today: string }) {
    const { url } = usePage();
    const [stay, setStay] = useState(data.stay);
    const [loading, setLoading] = useState(false);
    const form = useForm({
        type_id: new URLSearchParams(url.split('?')[1] ?? '').get('type') ?? '',
        first_name: '',
        last_name: '',
        phone: '',
        email: '',
        source: 'Phone',
        rate: '',
        customer_id: '',
        special_requests: '',
    });
    const { data: guest, setData, errors: guestErrors } = form;
    const errors = guestErrors as Partial<Record<string, string>>;
    const room = data.quotes.find(
        (quote) =>
            quote.type_id === guest.type_id && quote.free > 0 && quote.fits,
    );
    const nights = data.quotes[0]?.nights ?? 0;
    const total =
        room && guest.rate !== '' ? Number(guest.rate) * nights : room?.total;
    const rate = guest.rate !== '' ? Number(guest.rate) : (room?.rate ?? 0);

    const change = (part: Partial<StayAsked>) => {
        const next = { ...stay, ...part };
        if (!next.arrival || !next.departure) {
            return;
        }
        if (next.departure <= next.arrival) {
            next.departure = addDays(next.arrival, 1);
        }
        setStay(next);
        router.get(
            base,
            { tab: 'new', ...next },
            {
                only: ['data'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: (visit) => setLoading(!visit.completed),
            },
        );
    };

    const dates = (
        <>
            <div className="hr-form-row">
                <Field label={t('Arrival')} error={errors.arrival}>
                    <Input
                        type="date"
                        required
                        min={today}
                        value={stay.arrival}
                        onChange={(event) =>
                            change({ arrival: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('Departure')} error={errors.departure}>
                    <Input
                        type="date"
                        required
                        min={addDays(stay.arrival, 1)}
                        value={stay.departure}
                        onChange={(event) =>
                            change({ departure: event.target.value })
                        }
                    />
                </Field>
                <CounterField
                    label={t('Adults')}
                    min={1}
                    max={12}
                    value={stay.adults}
                    onChange={(adults) => change({ adults })}
                />
                <CounterField
                    label={t('Children')}
                    max={10}
                    value={stay.children}
                    onChange={(children) => change({ children })}
                />
            </div>
            <div aria-busy={loading} className={loading ? 'is-loading' : ''}>
                {data.quotes.length === 0 ? (
                    <EmptyState>
                        {t('No room types yet. Add them in Rooms and rates.')}
                    </EmptyState>
                ) : (
                    <Choices
                        required
                        label={tc(
                            'Room for :count night|Room for :count nights',
                            nights,
                        )}
                        items={data.quotes.map((quote) => ({
                            value: quote.type_id,
                            label: quote.name,
                            sub: (
                                <>
                                    {t(':rate a night', {
                                        rate: money(quote.rate),
                                    })}
                                    <br />
                                    {!quote.fits
                                        ? tc(
                                              'For :count guest at most|For :count guests at most',
                                              quote.max_guests,
                                          )
                                        : quote.free > 0
                                          ? t(':count free · :total', {
                                                count: quote.free,
                                                total: money(quote.total),
                                            })
                                          : t('Full on these dates')}
                                </>
                            ),
                            disabled: !quote.fits || quote.free === 0,
                        }))}
                        value={room ? guest.type_id : ''}
                        onChange={(type) => setData('type_id', type)}
                        error={errors.type_id}
                    />
                )}
            </div>
        </>
    );

    const who = (
        <>
            {room && (
                <dl className="hr-sum hr-form-part">
                    <div>
                        <dt>
                            {[
                                room.name,
                                dateRange(stay.arrival, stay.departure),
                                tc(
                                    ':count guest|:count guests',
                                    stay.adults + stay.children,
                                ),
                            ].join(' · ')}
                        </dt>
                        <dd>
                            <strong>{money(total)}</strong>
                        </dd>
                    </div>
                    {data.depositNights > 0 && (
                        <div>
                            <dt>{t('Deposit to ask for')}</dt>
                            <dd>
                                {money(
                                    rate * Math.min(data.depositNights, nights),
                                )}
                            </dd>
                        </div>
                    )}
                </dl>
            )}
            <div className="hr-form-row">
                <Field label={t('First name')} error={errors.first_name}>
                    <Input
                        required
                        maxLength={80}
                        autoComplete="off"
                        value={guest.first_name}
                        onChange={(event) =>
                            setData('first_name', event.target.value)
                        }
                    />
                </Field>
                <Field label={t('Last name')} error={errors.last_name}>
                    <Input
                        required
                        maxLength={80}
                        autoComplete="off"
                        value={guest.last_name}
                        onChange={(event) =>
                            setData('last_name', event.target.value)
                        }
                    />
                </Field>
                <Field label={t('Phone')} error={errors.phone}>
                    <Input
                        type="tel"
                        maxLength={40}
                        autoComplete="off"
                        value={guest.phone}
                        onChange={(event) =>
                            setData('phone', event.target.value)
                        }
                    />
                </Field>
                <Field label={t('Email')} error={errors.email}>
                    <Input
                        type="email"
                        maxLength={128}
                        autoComplete="off"
                        value={guest.email}
                        onChange={(event) =>
                            setData('email', event.target.value)
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('Special requests')}
                error={errors.special_requests}
            >
                <Input
                    maxLength={500}
                    placeholder={t(
                        'Early check-in, extra bed, airport pickup…',
                    )}
                    value={guest.special_requests}
                    onChange={(event) =>
                        setData('special_requests', event.target.value)
                    }
                />
            </Field>
            <Choices
                label={t('How did they book?')}
                items={data.sources.map((source) => ({
                    value: source,
                    label: t(source, undefined, 'status'),
                }))}
                value={guest.source}
                onChange={(source) => setData('source', source)}
                error={errors.source}
            />
            <details className="hr-more">
                <summary>{t('Agreed rate, or bill to a company')}</summary>
                <div className="hr-form-row">
                    <Field
                        label={t('Agreed rate (blank: price list)')}
                        error={errors.rate}
                    >
                        <Input
                            type="number"
                            inputMode="decimal"
                            min="0"
                            step="0.01"
                            value={guest.rate}
                            onChange={(event) =>
                                setData('rate', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('Bill to company or agency (optional)')}
                        error={errors.customer_id}
                    >
                        <Select
                            blank={t('The guest pays')}
                            options={data.customers.map((customer) => ({
                                value: customer.customer_id,
                                label: customer.name,
                            }))}
                            value={guest.customer_id}
                            onChange={(event) =>
                                setData('customer_id', event.target.value)
                            }
                        />
                    </Field>
                </div>
            </details>
        </>
    );

    return (
        <Panel title={t('New reservation')}>
            <StepForm
                label={t('New reservation')}
                submitLabel={t('Book and confirm')}
                errors={errors}
                processing={form.processing || loading}
                onFinish={() => {
                    form.transform((now) => ({ ...now, ...stay }));
                    form.post(base);
                }}
                steps={[
                    {
                        title: t('Dates and room'),
                        content: dates,
                        fields: ['arrival', 'departure', 'type_id'],
                    },
                    { title: t('Guest'), content: who },
                ]}
            />
        </Panel>
    );
}
