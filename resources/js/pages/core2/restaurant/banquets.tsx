import { t as translate } from '@/lib/i18n';
import { DataTable, ManageTypesLink, selectClass, muted, linkClass, Field, wasRefused } from '@/components/erp';
import { newFormKey } from '@/lib/form-key';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { nothing, paging } from '@/lib/paged';
import type { Paged } from '@/lib/paged';

type Money = string | number;
type Option = { value: string; label: string };

type EventRow = {
    event_id: string;
    event_no: string;
    customer_id: string;
    customer: string;
    contact_name: string | null;
    contact_phone: string | null;
    event_name: string;
    event_type: string;
    event_date: string;
    start_time: string;
    end_time: string;
    facility_id: string;
    hall: string;
    pax: number;
    package: string | null;
    price_per_head: Money;
    other_charges: Money;
    service_charge: Money;
    total: Money;
    deposit_required: Money;
    deposit_paid: Money;
    status: string;
    notes: string | null;
    invoice_id?: string | null;
    invoice_no?: string | null;
    invoice_status?: string | null;
    invoice_balance?: Money | null;
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    halls: Option[];
    customers: Option[];
    eventTypes: string[];
    depositMethods: string[];
    cashAccounts: Option[];
    view: EventRow | null;
    /** Not sent on the New event tab or while one event is open. */
    events: Paged<EventRow> | null;
};

const base = '/core2/restaurant/banquets';
const moneyFmt = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (value: Money) => moneyFmt.format(Number(value));

/** The part of the required deposit not paid yet, as the form shows it. */
const depositDue = (evt: EventRow) => Math.max(0, Number(evt.deposit_required) - Number(evt.deposit_paid)).toFixed(2);

function EventDetail({
    evt,
    today,
    halls,
    eventTypes,
    depositMethods,
    cashAccounts,
}: {
    evt: EventRow;
    today: string;
    halls: Option[];
    eventTypes: string[];
    depositMethods: string[];
    cashAccounts: Option[];
}) {
    const open = evt.status === 'Inquiry' || evt.status === 'Confirmed';

    const confirmForm = useForm({});

    const updateForm = useForm({
        event_name: evt.event_name,
        event_type: evt.event_type,
        facility_id: evt.facility_id,
        event_date: evt.event_date,
        start_time: evt.start_time.slice(0, 5),
        end_time: evt.end_time.slice(0, 5),
        pax: String(evt.pax),
        package: evt.package ?? '',
        price_per_head: String(evt.price_per_head),
        other_charges: String(evt.other_charges),
        deposit_required: String(evt.deposit_required),
    });

    const depositForm = useForm({
        amount: depositDue(evt),
        method: 'Bank transfer',
        cash_account: '1010',
        reference: '',
        form_key: newFormKey(),
    });

    const recordDeposit = () =>
        depositForm.post(`${base}/${evt.event_id}/deposit`, {
            onSuccess: (page) => {
                if (wasRefused(page)) {
                    return;
                }

                // Saved: the next deposit is a new one, for what is still due.
                const saved = (page.props as unknown as Props).view;
                depositForm.setData((now) => ({
                    ...now,
                    amount: depositDue(saved ?? evt),
                    reference: '',
                    form_key: newFormKey(),
                }));
            },
        });

    const completeForm = useForm({
        final_pax: String(evt.pax),
        final_other: String(evt.other_charges),
    });

    const cancelForm = useForm({
        reason: '',
        deposit: 'keep' as 'keep' | 'refund',
        cash_account: '1010',
    });

    return (
        <div className="space-y-4">
            <p>
                <Link className={linkClass} href={base}>
                    {translate("← Banquets")}</Link>
            </p>
            <div className="hr-split hr-split-form">
                <div className="space-y-4">
                    <Card>
                        <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                <span>
                                    {evt.event_no}  {translate("·")} {evt.event_name}
                                </span>
                                <Badge>{evt.status}</Badge>
                            </CardTitle>
                            <span className={muted}>{evt.event_type}</span>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-2 text-sm sm:grid-cols-[120px_1fr]">
                                <dt className={muted}>{translate("Customer")}</dt>
                                <dd>
                                    {evt.customer}
                                    {evt.contact_name ? ` · ${evt.contact_name}` : ''}
                                    {evt.contact_phone ? ` (${evt.contact_phone})` : ''}
                                </dd>
                                <dt className={muted}>{translate("Hall & Date")}</dt>
                                <dd>
                                    {evt.hall}  {translate("·")} {evt.event_date} ({evt.start_time.slice(0, 5)} – {evt.end_time.slice(0, 5)}) · {evt.pax}  {translate("guests")}</dd>
                                <dt className={muted}>{translate("Package")}</dt>
                                <dd>
                                    {evt.package ?? translate("Standard")}  {translate("·")} {money(evt.price_per_head)}{translate("/head · Other")} {money(evt.other_charges)}
                                </dd>
                                <dt className={muted}>{translate("Total")}</dt>
                                <dd>
                                    <strong>{money(evt.total)}</strong>  {translate("(service charge")} {money(evt.service_charge)})
                                </dd>
                                <dt className={muted}>{translate("Deposit")}</dt>
                                <dd>
                                    {money(evt.deposit_paid)}  {translate("paid of")} {money(evt.deposit_required)}  {translate("required")}</dd>
                                {evt.invoice_no && (
                                    <>
                                        <dt className={muted}>{translate("FIN Invoice")}</dt>
                                        <dd>
                                            <Link className={linkClass} href={`/fin/financials/receivables?id=${encodeURIComponent(evt.invoice_id ?? '')}`}>
                                                {evt.invoice_no}
                                            </Link>{' '}
                                            {translate("·")} {evt.invoice_status}  {translate("(balance")} {money(evt.invoice_balance ?? 0)})
                                        </dd>
                                    </>
                                )}
                                {evt.notes && (
                                    <>
                                        <dt className={muted}>{translate("Notes")}</dt>
                                        <dd className="whitespace-pre-line">{evt.notes}</dd>
                                    </>
                                )}
                            </dl>
                        </CardContent>
                    </Card>

                    {open && (
                        <Card>
                            <CardHeader>
                                <CardTitle>{translate("Edit event details")}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        updateForm.post(`${base}/${evt.event_id}/update`);
                                    }}
                                >
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label={translate("Event name")} error={updateForm.errors.event_name}>
                                            <Input
                                                required
                                                maxLength={160}
                                                value={updateForm.data.event_name}
                                                onChange={(e) => updateForm.setData('event_name', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={<>{translate("Event type")}<ManageTypesLink href="/core2/restaurant/banquet-event-types" permission="banquet.manage" /></>} error={updateForm.errors.event_type}>
                                            <select
                                                className={selectClass}
                                                value={updateForm.data.event_type}
                                                onChange={(e) => updateForm.setData('event_type', e.target.value)}
                                            >
                                                {eventTypes.map((t) => (
                                                    <option key={t} value={t}>
                                                        {t}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-4">
                                        <Field label={translate("Hall")} error={updateForm.errors.facility_id}>
                                            <select
                                                className={selectClass}
                                                value={updateForm.data.facility_id}
                                                onChange={(e) => updateForm.setData('facility_id', e.target.value)}
                                            >
                                                {halls.map((h) => (
                                                    <option key={h.value} value={h.value}>
                                                        {h.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label={translate("Date")} error={updateForm.errors.event_date}>
                                            <Input
                                                type="date"
                                                required
                                                value={updateForm.data.event_date}
                                                onChange={(e) => updateForm.setData('event_date', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Start")} error={updateForm.errors.start_time}>
                                            <Input
                                                type="time"
                                                required
                                                value={updateForm.data.start_time}
                                                onChange={(e) => updateForm.setData('start_time', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("End")} error={updateForm.errors.end_time}>
                                            <Input
                                                type="time"
                                                required
                                                value={updateForm.data.end_time}
                                                onChange={(e) => updateForm.setData('end_time', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                    <div className="grid gap-3 sm:grid-cols-4">
                                        <Field label={translate("Guests (pax)")} error={updateForm.errors.pax}>
                                            <Input
                                                type="number"
                                                min={1}
                                                value={updateForm.data.pax}
                                                onChange={(e) => updateForm.setData('pax', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Price / head")} error={updateForm.errors.price_per_head}>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={updateForm.data.price_per_head}
                                                onChange={(e) => updateForm.setData('price_per_head', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Other charges")} error={updateForm.errors.other_charges}>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={updateForm.data.other_charges}
                                                onChange={(e) => updateForm.setData('other_charges', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Deposit required")} error={updateForm.errors.deposit_required}>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={updateForm.data.deposit_required}
                                                onChange={(e) => updateForm.setData('deposit_required', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                    <Button type="submit" variant="secondary" disabled={updateForm.processing}>
                                        {translate("Save")}</Button>
                                </form>
                            </CardContent>
                        </Card>
                    )}
                </div>

                {open && (
                    <Card className="h-fit">
                        <CardContent className="space-y-6 pt-6">
                            {evt.status === 'Inquiry' && (
                                <div className="space-y-2">
                                    <h3 className="font-semibold">{translate("Confirm event")}</h3>
                                    <p className={muted}>{translate("Books")} {evt.hall}  {translate("in ADM Facilities.")}</p>
                                    <Button disabled={confirmForm.processing} onClick={() => confirmForm.post(`${base}/${evt.event_id}/confirm`)}>
                                        {translate("Confirm & book hall")}</Button>
                                </div>
                            )}

                            <form
                                className="space-y-3"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    recordDeposit();
                                }}
                            >
                                <h3 className="font-semibold">{translate("Record deposit (FIN OR)")}</h3>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Field label={translate("Amount")} error={depositForm.errors.amount}>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            required
                                            value={depositForm.data.amount}
                                            onChange={(e) => depositForm.setData('amount', e.target.value)}
                                        />
                                    </Field>
                                    <Field label={translate("Method")}>
                                        <select
                                            className={selectClass}
                                            value={depositForm.data.method}
                                            onChange={(e) => depositForm.setData('method', e.target.value)}
                                        >
                                            {depositMethods.map((m) => (
                                                <option key={m} value={m}>
                                                    {m}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                                <Field label={translate("Reference")} error={depositForm.errors.reference}>
                                    <Input
                                        maxLength={64}
                                        value={depositForm.data.reference}
                                        onChange={(e) => depositForm.setData('reference', e.target.value)}
                                    />
                                </Field>
                                <Field label={translate("Deposited to")}>
                                    <select
                                        className={selectClass}
                                        value={depositForm.data.cash_account}
                                        onChange={(e) => depositForm.setData('cash_account', e.target.value)}
                                    >
                                        {cashAccounts.map((acc) => (
                                            <option key={acc.value} value={acc.value}>
                                                {acc.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Button type="submit" variant="secondary" disabled={depositForm.processing}>
                                    {translate("Record deposit")}</Button>
                            </form>

                            {evt.status === 'Confirmed' && evt.event_date <= today && (
                                <form
                                    className="space-y-3 border-t pt-4"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        completeForm.post(`${base}/${evt.event_id}/complete`);
                                    }}
                                >
                                    <h3 className="font-semibold">{translate("Complete & bill (FIN invoice)")}</h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field label={translate("Final headcount")} error={completeForm.errors.final_pax}>
                                            <Input
                                                type="number"
                                                min={1}
                                                required
                                                value={completeForm.data.final_pax}
                                                onChange={(e) => completeForm.setData('final_pax', e.target.value)}
                                            />
                                        </Field>
                                        <Field label={translate("Final other charges")} error={completeForm.errors.final_other}>
                                            <Input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={completeForm.data.final_other}
                                                onChange={(e) => completeForm.setData('final_other', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                    <Button type="submit" disabled={completeForm.processing}>
                                        {translate("Bill event")}</Button>
                                </form>
                            )}

                            <form
                                className="space-y-3 border-t pt-4"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    if (window.confirm(translate("Cancel :value1?", { value1: evt.event_no }))) {
                                        cancelForm.post(`${base}/${evt.event_id}/cancel`);
                                    }
                                }}
                            >
                                <h3 className="font-semibold">{translate("Cancel event")}</h3>
                                <Field label={translate("Reason")} error={cancelForm.errors.reason}>
                                    <Input
                                        required
                                        maxLength={255}
                                        value={cancelForm.data.reason}
                                        onChange={(e) => cancelForm.setData('reason', e.target.value)}
                                    />
                                </Field>
                                {Number(evt.deposit_paid) > 0 && (
                                    <>
                                        <Field label={translate("Deposit of :value1", { value1: money(evt.deposit_paid) })}>
                                            <select
                                                className={selectClass}
                                                value={cancelForm.data.deposit}
                                                onChange={(e) => cancelForm.setData('deposit', e.target.value as 'keep' | 'refund')}
                                            >
                                                <option value="keep">{translate("Keep as cancellation fee")}</option>
                                                <option value="refund">{translate("Refund deposit")}</option>
                                            </select>
                                        </Field>
                                        {cancelForm.data.deposit === 'refund' && (
                                            <Field label={translate("Refund from")}>
                                                <select
                                                    className={selectClass}
                                                    value={cancelForm.data.cash_account}
                                                    onChange={(e) => cancelForm.setData('cash_account', e.target.value)}
                                                >
                                                    {cashAccounts.map((acc) => (
                                                        <option key={acc.value} value={acc.value}>
                                                            {acc.label}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                    </>
                                )}
                                <Button type="submit" variant="destructive" disabled={cancelForm.processing}>
                                    {translate("Cancel event")}</Button>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>
        </div>
    );
}

function NewInquiryForm({
    today,
    halls,
    customers,
    eventTypes,
}: {
    today: string;
    halls: Option[];
    customers: Option[];
    eventTypes: string[];
}) {
    const form = useForm({
        customer_id: '',
        new_customer: '',
        contact_name: '',
        contact_email: '',
        contact_phone: '',
        event_name: '',
        event_type: eventTypes[0] ?? '',
        facility_id: halls[0]?.value ?? '',
        event_date: today,
        start_time: '10:00',
        end_time: '16:00',
        pax: '50',
        package: '',
        price_per_head: '1200',
        other_charges: '0',
        deposit_required: '',
        notes: '',
        form_key: newFormKey(),
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle>{translate("New event inquiry")}</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="max-w-2xl space-y-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post(base);
                    }}
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={translate("Existing customer")} error={form.errors.customer_id}>
                            <select
                                className={selectClass}
                                value={form.data.customer_id}
                                onChange={(e) => form.setData('customer_id', e.target.value)}
                            >
                                <option value="">{translate("New customer below…")}</option>
                                {customers.map((c) => (
                                    <option key={c.value} value={c.value}>
                                        {c.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label={translate("Or new customer name")} error={form.errors.new_customer}>
                            <Input
                                maxLength={160}
                                value={form.data.new_customer}
                                onChange={(e) => form.setData('new_customer', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field label={translate("Contact person")} error={form.errors.contact_name}>
                            <Input
                                maxLength={128}
                                value={form.data.contact_name}
                                onChange={(e) => form.setData('contact_name', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Phone")} error={form.errors.contact_phone}>
                            <Input
                                maxLength={40}
                                value={form.data.contact_phone}
                                onChange={(e) => form.setData('contact_phone', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Email")} error={form.errors.contact_email}>
                            <Input
                                type="email"
                                maxLength={128}
                                value={form.data.contact_email}
                                onChange={(e) => form.setData('contact_email', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={translate("Event name")} error={form.errors.event_name}>
                            <Input
                                required
                                maxLength={160}
                                value={form.data.event_name}
                                onChange={(e) => form.setData('event_name', e.target.value)}
                            />
                        </Field>
                        <Field label={<>{translate("Event type")}<ManageTypesLink href="/core2/restaurant/banquet-event-types" permission="banquet.manage" /></>} error={form.errors.event_type}>
                            <select
                                className={selectClass}
                                required
                                value={form.data.event_type}
                                onChange={(e) => form.setData('event_type', e.target.value)}
                            >
                                {eventTypes.map((t) => (
                                    <option key={t} value={t}>
                                        {t}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Field label={translate("Hall")} error={form.errors.facility_id}>
                            <select
                                className={selectClass}
                                required
                                value={form.data.facility_id}
                                onChange={(e) => form.setData('facility_id', e.target.value)}
                            >
                                {halls.map((h) => (
                                    <option key={h.value} value={h.value}>
                                        {h.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label={translate("Date")} error={form.errors.event_date}>
                            <Input
                                type="date"
                                required
                                min={today}
                                value={form.data.event_date}
                                onChange={(e) => form.setData('event_date', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Start")} error={form.errors.start_time}>
                            <Input
                                type="time"
                                required
                                value={form.data.start_time}
                                onChange={(e) => form.setData('start_time', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("End")} error={form.errors.end_time}>
                            <Input
                                type="time"
                                required
                                value={form.data.end_time}
                                onChange={(e) => form.setData('end_time', e.target.value)}
                            />
                        </Field>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-4">
                        <Field label={translate("Guests (pax)")} error={form.errors.pax}>
                            <Input
                                type="number"
                                min={1}
                                required
                                value={form.data.pax}
                                onChange={(e) => form.setData('pax', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Price / head")} error={form.errors.price_per_head}>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                required
                                value={form.data.price_per_head}
                                onChange={(e) => form.setData('price_per_head', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Other charges")} error={form.errors.other_charges}>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data.other_charges}
                                onChange={(e) => form.setData('other_charges', e.target.value)}
                            />
                        </Field>
                        <Field label={translate("Deposit (blank: 50%)")} error={form.errors.deposit_required}>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={form.data.deposit_required}
                                onChange={(e) => form.setData('deposit_required', e.target.value)}
                            />
                        </Field>
                    </div>
                    <Field label={translate("Package / Notes")} error={form.errors.notes}>
                        <textarea
                            className="w-full rounded-md border bg-background p-2 text-sm"
                            rows={2}
                            maxLength={5000}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" disabled={form.processing}>
                        {translate("Save")}</Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Banquets({ tabs, tab, today, halls, customers, eventTypes, depositMethods, cashAccounts, view, events }: Props) {
    return (
        <AppLayout>
            <Head title={translate("Banquets | :value1", { value1: tabs[tab] ?? 'Banquets' })} />
            <div className="space-y-4">
                {/* The module tabs are in main's tab row above the page (components/shell). */}

                {view ? (
                    <EventDetail
                        evt={view}
                        today={today}
                        halls={halls}
                        eventTypes={eventTypes}
                        depositMethods={depositMethods}
                        cashAccounts={cashAccounts}
                    />
                ) : tab === 'new' ? (
                    <NewInquiryForm today={today} halls={halls} customers={customers} eventTypes={eventTypes} />
                ) : (
                    <Card>
                        <CardHeader>
                            <CardTitle>{tabs[tab]}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {events && <DataTable label={translate("Records")} rows={events.rows} rowKey={(evt) => String(evt.event_id)} empty={nothing(events.q, translate("No banquet events here."))} server={paging(base, events, { tab }, translate("Event, customer or hall"), ['events'])} columns={[
    { label: translate("Event"), cell: (evt) => <><Link className={linkClass} href={`${base}?id=${encodeURIComponent(evt.event_id)}`}>
                                                        <strong>{evt.event_no}</strong>  {translate("·")} {evt.event_name}
                                                    </Link>
                                                    <div className={muted}>{evt.event_type}</div></> },
    { label: translate("Customer"), cell: (evt) => evt.customer },
    { label: translate("Date and hall"), cell: (evt) => <>{evt.event_date}  {translate("·")} {evt.hall}
                                                    <div className={muted}>{evt.pax}  {translate("guests")}</div></> },
    { label: translate("Total"), numeric: true, cell: (evt) => <>{money(evt.total)}
                                                    <div className={muted}>{translate("Dep.")} {money(evt.deposit_paid)}</div></> },
    { label: translate("Status"), cell: (evt) => <><Badge variant="outline">{evt.status}</Badge></> },
]} />}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
