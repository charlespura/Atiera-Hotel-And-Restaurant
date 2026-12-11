import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    DataTable,
    Field,
    FlashMessage,
    Notice,
    Panel,
    Select,
    StatusBadge,
    Tabs,
    query,
    selectClass,
} from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { postForm } from '@/lib/form-post';

type Branch = {
    branch_id: string;
    code: string;
    name: string;
    region: string;
    contact_no: string;
    email: string;
    address: string;
    is_active: boolean;
    requests: number;
};
type BranchForm = Partial<
    Record<
        | 'branch_id'
        | 'code'
        | 'name'
        | 'region'
        | 'contact_no'
        | 'email'
        | 'address',
        string
    >
> & { is_active?: string | number | boolean };
type Package = {
    package_id: string;
    code: string;
    name: string;
    tier: string;
    tests: string;
    is_active: boolean;
};
type Settings = Record<
    | 'signatory_employee'
    | 'signatory_signature'
    | 'alt_signatory_name'
    | 'alt_signatory_title'
    | 'alt_signature'
    | 'cc_emails'
    | 'clinic_inbox'
    | 'bill_to',
    string
>;
type Props = {
    tab: 'branches' | 'packages' | 'signatories';
    tabs: Record<string, string>;
    activeCount: number;
    search: string;
    statusFilter: string;
    branches: Branch[];
    editing: { branch_id: string } | null;
    branchForm: BranchForm | null;
    regions: string[];
    packages: Package[];
    settings: Settings;
    hasSignature: boolean;
    hasAltSignature: boolean;
    employees: { value: string; label: string }[];
    tierHelp: Record<string, string>;
};

const BASE = '/hr4/diagnostics/setup';
const textareaClass =
    'w-full rounded-md border bg-background px-3 py-2 text-sm';

function Branches({ props }: { props: Props }) {
    const form = props.branchForm ?? {};
    const active =
        String(form.is_active ?? '1') === '0' || form.is_active === false
            ? '0'
            : '1';
    const filtered = props.search !== '' || props.statusFilter !== '';

    return (
        <>
            <Notice tone="info">
                <strong>Live connection:</strong> any branch added, edited or
                set to Active here immediately updates the Branch / location
                list and the auto-referral email of the scheduling form.
            </Notice>
            <div className="grid gap-4 xl:grid-cols-[1fr_380px]">
                <Panel title="Branch / location parameter setup">
                    <p className="text-sm text-muted-foreground">
                        Accredited diagnostic center branches, the email that
                        receives the referral slip, and their status.
                    </p>
                    <form
                        method="get"
                        className="flex flex-wrap items-end gap-3"
                        role="search"
                    >
                        <input type="hidden" name="tab" value="branches" />
                        <Field label="Search">
                            <Input
                                type="search"
                                name="q"
                                defaultValue={props.search}
                                placeholder="Code, branch name or region…"
                            />
                        </Field>
                        <Field label="Status">
                            <Select
                                name="status"
                                defaultValue={props.statusFilter}
                                blank="All statuses"
                                options={[
                                    { value: 'active', label: 'Active' },
                                    { value: 'inactive', label: 'Inactive' },
                                ]}
                                onChange={(event) =>
                                    event.currentTarget.form?.requestSubmit()
                                }
                            />
                        </Field>
                        <Button type="submit" variant="outline">
                            Search
                        </Button>
                    </form>
                    <DataTable<Branch>
                        label="Clinic branches"
                        rows={props.branches}
                        rowKey={(b) => b.branch_id}
                        empty={
                            filtered
                                ? 'No branches match your search.'
                                : 'No branches yet. Add the first diagnostic center.'
                        }
                        columns={[
                            {
                                label: 'Branch code',
                                cell: (b) => <strong>{b.code}</strong>,
                            },
                            {
                                label: 'Branch / location name',
                                cell: (b) => (
                                    <>
                                        {b.name}
                                        <br />
                                        <small className="text-muted-foreground">
                                            {b.address}
                                        </small>
                                    </>
                                ),
                            },
                            { label: 'Region / area', cell: (b) => b.region },
                            {
                                label: 'Branch email (auto-referral)',
                                cell: (b) => b.email,
                            },
                            { label: 'Contact no.', cell: (b) => b.contact_no },
                            {
                                label: 'Status',
                                cell: (b) => (
                                    <StatusBadge
                                        status={
                                            b.is_active ? 'Active' : 'Inactive'
                                        }
                                    />
                                ),
                            },
                            {
                                label: 'Actions',
                                cell: (b) => (
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={
                                                    BASE +
                                                    query({
                                                        tab: 'branches',
                                                        edit: b.branch_id,
                                                    })
                                                }
                                            >
                                                Edit
                                            </Link>
                                        </Button>
                                        <form
                                            onSubmit={(event) =>
                                                postForm(
                                                    event,
                                                    BASE,
                                                    `${b.is_active ? 'Deactivate' : 'Activate'} ${b.name}?`,
                                                )
                                            }
                                        >
                                            <input
                                                type="hidden"
                                                name="tab"
                                                value="branches"
                                            />
                                            <input
                                                type="hidden"
                                                name="branch_id"
                                                value={b.branch_id}
                                            />
                                            {b.is_active ? (
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    name="action"
                                                    value="deactivate"
                                                >
                                                    Deactivate
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    name="action"
                                                    value="activate"
                                                >
                                                    Activate
                                                </Button>
                                            )}
                                        </form>
                                    </div>
                                ),
                            },
                        ]}
                    />
                </Panel>
                <Panel
                    title={
                        props.editing
                            ? 'Edit branch / location'
                            : 'Add branch / location'
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        All fields are required.
                    </p>
                    <form
                        key={props.editing?.branch_id ?? 'new'}
                        className="space-y-3"
                        onSubmit={(event) =>
                            postForm(event, BASE, 'Save this branch?')
                        }
                    >
                        <input type="hidden" name="tab" value="branches" />
                        <input
                            type="hidden"
                            name="action"
                            value="save_branch"
                        />
                        <input
                            type="hidden"
                            name="branch_id"
                            value={props.editing?.branch_id ?? ''}
                        />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Branch code *">
                                <Input
                                    name="code"
                                    required
                                    maxLength={20}
                                    pattern="[A-Za-z0-9][A-Za-z0-9\-]*"
                                    placeholder="e.g. CF-CUBAO"
                                    defaultValue={form.code ?? ''}
                                />
                            </Field>
                            <Field label="Status *">
                                <Select
                                    name="is_active"
                                    defaultValue={active}
                                    options={[
                                        { value: '1', label: 'Active' },
                                        { value: '0', label: 'Inactive' },
                                    ]}
                                />
                            </Field>
                        </div>
                        <Field label="Branch / location name *">
                            <Input
                                name="name"
                                required
                                maxLength={120}
                                placeholder="e.g. CareFirst Diagnostics - Cubao"
                                defaultValue={form.name ?? ''}
                            />
                        </Field>
                        <Field label="Region / area *">
                            <Input
                                name="region"
                                required
                                maxLength={80}
                                list="dg-regions"
                                placeholder="e.g. NCR - Quezon City"
                                defaultValue={form.region ?? ''}
                            />
                            <datalist id="dg-regions">
                                {props.regions.map((region) => (
                                    <option key={region} value={region} />
                                ))}
                            </datalist>
                        </Field>
                        <Field label="Branch contact no. *">
                            <Input
                                name="contact_no"
                                required
                                maxLength={40}
                                placeholder="(02) 8XXX-XXXX"
                                defaultValue={form.contact_no ?? ''}
                            />
                        </Field>
                        <Field label="Branch recipient email (for auto-referral) *">
                            <Input
                                type="email"
                                name="email"
                                required
                                maxLength={160}
                                placeholder="branch.referrals@clinic.example"
                                defaultValue={form.email ?? ''}
                            />
                        </Field>
                        <Field label="Complete address / notes *">
                            <textarea
                                className={textareaClass}
                                name="address"
                                required
                                rows={2}
                                maxLength={255}
                                placeholder="Building, street, city…"
                                defaultValue={form.address ?? ''}
                            />
                        </Field>
                        <div className="flex gap-2">
                            <Button type="submit">Save parameter</Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={(event) => {
                                    const element = event.currentTarget.form;
                                    const changed = element
                                        ? Array.from(
                                              element.querySelectorAll<
                                                  | HTMLInputElement
                                                  | HTMLTextAreaElement
                                              >(
                                                  'input:not([type=hidden]), textarea',
                                              ),
                                          ).some(
                                              (input) =>
                                                  input.value !==
                                                  input.defaultValue,
                                          )
                                        : false;
                                    if (
                                        !changed ||
                                        window.confirm(
                                            'Cancel this setup? What you entered will be discarded.',
                                        )
                                    ) {
                                        router.visit(BASE + '?tab=branches');
                                    }
                                }}
                            >
                                Cancel
                            </Button>
                        </div>
                    </form>
                </Panel>
            </div>
        </>
    );
}

function Packages({ props }: { props: Props }) {
    return (
        <>
            <Notice tone="info">
                The system picks the package from the employee's position when
                HR approves (HR can still choose another). Tests are printed on
                the referral slip, one per line.
            </Notice>
            <div className="grid gap-4 lg:grid-cols-3">
                {props.packages.map((p) => (
                    <Panel
                        key={p.package_id}
                        title={
                            <>
                                {p.name}{' '}
                                {!p.is_active && (
                                    <StatusBadge status="Inactive" />
                                )}
                            </>
                        }
                    >
                        <p className="text-sm text-muted-foreground">
                            {props.tierHelp[p.tier] ?? p.tier}
                        </p>
                        <form
                            className="space-y-3"
                            onSubmit={(event) =>
                                postForm(event, BASE, 'Save this package?')
                            }
                        >
                            <input type="hidden" name="tab" value="packages" />
                            <input
                                type="hidden"
                                name="action"
                                value="save_package"
                            />
                            <input
                                type="hidden"
                                name="package_id"
                                value={p.package_id}
                            />
                            <Field label="Package name">
                                <Input
                                    name="name"
                                    required
                                    maxLength={120}
                                    defaultValue={p.name}
                                />
                            </Field>
                            <Field label="Tests (one per line)">
                                <textarea
                                    className={textareaClass}
                                    name="tests"
                                    rows={12}
                                    required
                                    defaultValue={p.tests}
                                />
                            </Field>
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="is_active"
                                    value="1"
                                    defaultChecked={p.is_active}
                                />{' '}
                                Active
                            </label>
                            <Button type="submit">Save package</Button>
                        </form>
                    </Panel>
                ))}
            </div>
        </>
    );
}

function Signatories({ props }: { props: Props }) {
    const s = props.settings;
    return (
        <form
            encType="multipart/form-data"
            className="space-y-4"
            onSubmit={(event) =>
                postForm(
                    event,
                    BASE,
                    'Save the signatories and email settings?',
                )
            }
        >
            <input type="hidden" name="tab" value="signatories" />
            <input type="hidden" name="action" value="save_signatories" />
            <div className="grid gap-4 lg:grid-cols-2">
                <Panel title="Referral slip signatory">
                    <p className="text-sm text-muted-foreground">
                        Signs every referral slip (normally the HR Manager).
                    </p>
                    <Field label="Signatory">
                        <select
                            className={selectClass}
                            name="signatory_employee"
                            defaultValue={s.signatory_employee}
                        >
                            <option value="">Select employee…</option>
                            {props.employees.map((e) => (
                                <option key={e.value} value={e.value}>
                                    {e.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="E-signature (PNG or JPG, transparent PNG looks best)">
                        <Input
                            type="file"
                            name="signature"
                            accept=".png,.jpg,.jpeg"
                        />
                    </Field>
                    {props.hasSignature ? (
                        <img
                            className="h-16 rounded border bg-white p-1"
                            src="/hr4/diagnostics/file?sig=main"
                            alt="Current signature"
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            No signature uploaded yet: slips show a blank
                            signature line.
                        </p>
                    )}
                </Panel>
                <Panel title="Alternate signatory">
                    <p className="text-sm text-muted-foreground">
                        Signs instead when the signatory is the patient (a
                        higher-ranking official).
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Name">
                            <Input
                                name="alt_signatory_name"
                                maxLength={120}
                                defaultValue={s.alt_signatory_name}
                            />
                        </Field>
                        <Field label="Title">
                            <Input
                                name="alt_signatory_title"
                                maxLength={160}
                                defaultValue={s.alt_signatory_title}
                            />
                        </Field>
                    </div>
                    <Field label="E-signature (PNG or JPG)">
                        <Input
                            type="file"
                            name="alt_signature"
                            accept=".png,.jpg,.jpeg"
                        />
                    </Field>
                    {props.hasAltSignature && (
                        <img
                            className="h-16 rounded border bg-white p-1"
                            src="/hr4/diagnostics/file?sig=alt"
                            alt="Current alternate signature"
                        />
                    )}
                </Panel>
                <Panel title="Referral email">
                    <p className="text-sm text-muted-foreground">
                        The clinic branch email always receives it; the employee
                        is always copied.
                    </p>
                    <Field label="HR copies (CC) *">
                        <Input
                            name="cc_emails"
                            required
                            maxLength={255}
                            defaultValue={s.cc_emails}
                            placeholder="hr.benefits@atiera.example"
                        />
                        <small className="font-normal text-muted-foreground">
                            Separate several addresses with commas.
                        </small>
                    </Field>
                    <Field label="Clinic corporate inbox (optional)">
                        <Input
                            name="clinic_inbox"
                            maxLength={255}
                            defaultValue={s.clinic_inbox}
                            placeholder="corporate.endorsement@clinic.example"
                        />
                        <small className="font-normal text-muted-foreground">
                            Also receives every referral, e.g. the clinic's
                            central endorsement desk.
                        </small>
                    </Field>
                </Panel>
                <Panel title="Billing">
                    <Field label="Bill to (company name on the slip and email)">
                        <Input
                            name="bill_to"
                            maxLength={160}
                            defaultValue={s.bill_to}
                        />
                    </Field>
                </Panel>
            </div>
            <Button type="submit">Save settings</Button>
        </form>
    );
}

export default function DiagnosticSetup(props: Props) {
    const tabs = {
        ...props.tabs,
        branches: `${props.tabs.branches} (${props.activeCount} active)`,
    };
    return (
        <>
            <Head title="Diagnostic clinic setup" />
            <div className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">
                    Diagnostic clinic setup
                </h1>
                <Tabs
                    label="Setup sections"
                    tabs={tabs}
                    current={props.tab}
                    href={(tab) => BASE + '?tab=' + tab}
                />
                <FlashMessage />
                {props.tab === 'branches' && <Branches props={props} />}
                {props.tab === 'packages' && <Packages props={props} />}
                {props.tab === 'signatories' && <Signatories props={props} />}
            </div>
        </>
    );
}

DiagnosticSetup.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
