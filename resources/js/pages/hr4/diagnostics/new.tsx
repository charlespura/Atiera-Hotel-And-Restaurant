import { t as translate } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Send } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Field, FlashMessage, Notice, Panel } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { postForm } from '@/lib/form-post';

type Profile = {
    patient_name: string;
    age: number | null;
    gender: string;
    position_title: string;
    cost_center: string;
    missing: string[];
};
type Branch = {
    branch_id: string;
    code: string;
    name: string;
    region: string;
    email: string;
    address: string;
    label: string;
};
type Props = {
    profile: Profile | null;
    editing: {
        request_id: string;
        ref_no: string;
        latest_note: string | null;
        proposed_date: string | null;
    } | null;
    open: { request_id: string; ref_no: string; status: string } | null;
    branches: Branch[];
    form: {
        branch: string;
        schedule_date: string;
        mobile: string;
        email: string;
    };
    package: { name: string } | null;
    blocked: boolean;
    today: string;
    maxDate: string;
};

const LIST = '/hr4/diagnostics/requests';

export default function DiagnosticNew({
    profile,
    editing,
    open,
    branches,
    form,
    package: pkg,
    blocked,
    today,
    maxDate,
}: Props) {
    const [branch, setBranch] = useState(form.branch);
    const match = branches.find(
        (b) => b.label === branch || b.code === branch.trim().toUpperCase(),
    );
    const title = editing
        ? `Edit and resubmit ${editing.ref_no}`
        : 'New digital diagnostic scheduling request';
    const url =
        '/hr4/diagnostics/new' +
        (editing ? '?id=' + encodeURIComponent(editing.request_id) : '');

    return (
        <>
            <Head
                title={
                    editing
                        ? `Edit request ${editing.ref_no}`
                        : 'New scheduling form'
                }
            />
            <div className="space-y-4">
                <FlashMessage />
                <Panel
                    title={title}
                    actions={
                        <Button asChild variant="outline">
                            <Link
                                href={
                                    LIST +
                                    (editing
                                        ? '?id=' +
                                          encodeURIComponent(editing.request_id)
                                        : '')
                                }
                            >
                                <ArrowLeft className="size-4" />  {translate("Back to list")}</Link>
                        </Button>
                    }
                >
                    {!profile && (
                        <Notice tone="warning">
                            Your account is not linked to an employee record, so
                            the form cannot fill in your details. Please contact
                            HR.
                        </Notice>
                    )}
                    {profile && open && (
                        <Notice tone="info">
                            You already have a check-up request in progress:{' '}
                            <Link
                                className="underline"
                                href={
                                    LIST +
                                    '?id=' +
                                    encodeURIComponent(open.request_id)
                                }
                            >
                                {open.ref_no}
                            </Link>{' '}
                            ({open.status}). You can file a new one once it is
                            completed or cancelled.
                        </Notice>
                    )}
                    {profile && !open && profile.missing.length > 0 && (
                        <Notice tone="warning">
                            Your employee profile is missing:{' '}
                            <strong>{profile.missing.join(', ')}</strong>. The
                            referral slip needs these, so ask HR to update your
                            profile (or send a request in Self-Service → Profile
                            requests).
                        </Notice>
                    )}
                    {profile &&
                        !open &&
                        profile.missing.length === 0 &&
                        branches.length === 0 && (
                            <Notice tone="warning">
                                No diagnostic centers are set up yet. Please ask
                                HR to add one in Clinic setup.
                            </Notice>
                        )}
                    {editing?.latest_note && (
                        <Notice tone="warning">
                            <strong>HR remarks:</strong> {editing.latest_note}
                        </Notice>
                    )}

                    {profile && (
                        <form
                            className="space-y-4"
                            onSubmit={(event) =>
                                postForm(
                                    event,
                                    url,
                                    'Submit this check-up request to HR?',
                                )
                            }
                        >
                            {editing && (
                                <input
                                    type="hidden"
                                    name="id"
                                    value={editing.request_id}
                                />
                            )}
                            <fieldset disabled={blocked} className="space-y-4">
                                <div className="grid gap-3 md:grid-cols-2">
                                    <Field label="Branch / location *">
                                        <Input
                                            name="branch"
                                            list="dg-branches"
                                            required
                                            autoComplete="off"
                                            placeholder="Select or type a diagnostic branch…"
                                            value={branch}
                                            onChange={(event) =>
                                                setBranch(
                                                    event.currentTarget.value,
                                                )
                                            }
                                        />
                                        <datalist id="dg-branches">
                                            {branches.map((b) => (
                                                <option
                                                    key={b.branch_id}
                                                    value={b.label}
                                                >
                                                    {b.region}
                                                </option>
                                            ))}
                                        </datalist>
                                        <small
                                            className={
                                                match
                                                    ? 'font-normal text-emerald-700 dark:text-emerald-400'
                                                    : 'font-normal text-muted-foreground'
                                            }
                                        >
                                            {match
                                                ? `✓ Configured branch (${match.code}) · ${match.address} · Auto-referral email: ${match.email}`
                                                : 'Select from the active configured branches or type a branch name.'}
                                        </small>
                                    </Field>
                                    <Field label="Date of schedule *">
                                        <Input
                                            type="date"
                                            name="schedule_date"
                                            required
                                            min={today}
                                            max={maxDate}
                                            defaultValue={form.schedule_date}
                                        />
                                        {editing?.proposed_date && (
                                            <small className="font-normal text-muted-foreground">
                                                The clinic proposed{' '}
                                                {editing.proposed_date}.
                                            </small>
                                        )}
                                    </Field>
                                </div>
                                <div className="grid gap-3 md:grid-cols-3">
                                    <Field label={translate("Patient name")}>
                                        <Input
                                            value={profile.patient_name}
                                            readOnly
                                        />
                                    </Field>
                                    <Field label="Age">
                                        <Input
                                            value={profile.age ?? ''}
                                            readOnly
                                            placeholder="No date of birth"
                                        />
                                    </Field>
                                    <Field label={translate("Gender")}>
                                        <Input
                                            value={profile.gender}
                                            readOnly
                                            placeholder={translate("Not set")}
                                        />
                                    </Field>
                                </div>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <Field label={translate("Position")}>
                                        <Input
                                            value={profile.position_title}
                                            readOnly
                                            placeholder={translate("Not set")}
                                        />
                                    </Field>
                                    <Field label="Cost center (auto-filled)">
                                        <Input
                                            value={profile.cost_center}
                                            readOnly
                                            placeholder={translate("No department")}
                                        />
                                    </Field>
                                </div>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <Field label="Mobile number *">
                                        <Input
                                            name="mobile"
                                            type="tel"
                                            required
                                            maxLength={20}
                                            defaultValue={form.mobile}
                                            placeholder="0917 555 0192"
                                        />
                                    </Field>
                                    <Field label="Email address *">
                                        <Input
                                            name="email"
                                            type="email"
                                            required
                                            maxLength={160}
                                            defaultValue={form.email}
                                        />
                                    </Field>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    Name, age, gender, position and cost center
                                    come from your employee profile.
                                    {pkg && (
                                        <>
                                            {' '}
                                            Your position gets{' '}
                                            <strong>{pkg.name}</strong>; HR
                                            confirms the package when approving.
                                        </>
                                    )}
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={(event) => {
                                            const element =
                                                event.currentTarget.form;
                                            const changed =
                                                branch !== form.branch ||
                                                (element
                                                    ? Array.from(
                                                          element.querySelectorAll<HTMLInputElement>(
                                                              'input[name]',
                                                          ),
                                                      ).some(
                                                          (input) =>
                                                              input.name !==
                                                                  'branch' &&
                                                              input.value !==
                                                                  input.defaultValue,
                                                      )
                                                    : false);
                                            if (
                                                (changed || branch !== '') &&
                                                !window.confirm(
                                                    'Discard this form? Everything you entered will be cleared.',
                                                )
                                            ) {
                                                return;
                                            }
                                            router.visit(LIST);
                                        }}
                                    >
                                        Discard
                                    </Button>
                                    <Button type="submit">
                                        <Send className="size-4" />{' '}
                                        {editing
                                            ? 'Resubmit request'
                                            : translate("Submit request")}
                                    </Button>
                                </div>
                            </fieldset>
                        </form>
                    )}
                </Panel>
            </div>
        </>
    );
}

DiagnosticNew.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
