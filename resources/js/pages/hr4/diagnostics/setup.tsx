import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { PageTitle } from '@/components/shell/page-title';
import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable, Field, FlashMessage, Notice, Panel, Select, StatusBadge, Tabs, query, RowActionLink, EmptyState } from '@/components/erp';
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
                <strong>{translate("Live connection:")}</strong>  {translate("any branch added, edited or set to Active here immediately updates the Branch / location list and the auto-referral email of the scheduling form.")}</Notice>
            <div className="grid gap-4 xl:grid-cols-[1fr_380px]">
                <Panel title={translate("Branch / location parameter setup")}>
                    <p className="text-sm text-muted-foreground">
                        {translate("Accredited diagnostic center branches, the email that receives the referral slip, and their status.")}</p>
                    <form
                        method="get"
                        className="flex flex-wrap items-end gap-3"
                        role="search"
                    >
                        <input type="hidden" name="tab" value="branches" />
                        <Field label={translate("Search")}>
                            <Input
                                type="search"
                                name="q"
                                defaultValue={props.search}
                                placeholder={translate("Code, branch name or region…")}
                            />
                        </Field>
                        <Field label={translate("Status")}>
                            <Select
                                name="status"
                                defaultValue={props.statusFilter}
                                blank={translate("All statuses")}
                                options={[
                                    { value: 'active', label: translate("Active") },
                                    { value: 'inactive', label: translate("Inactive") },
                                ]}
                                onChange={(event) =>
                                    event.currentTarget.form?.requestSubmit()
                                }
                            />
                        </Field>
                        <Button type="submit" variant="outline">
                            {translate("Search")}</Button>
                    </form>
                    <DataTable<Branch>
                        label={translate("Clinic branches")}
                        rows={props.branches}
                        rowKey={(b) => b.branch_id}
                        empty={
                            filtered
                                ? translate("No branches match your search.")
                                : translate("No branches yet. Add the first diagnostic center.")
                        }
                        columns={[
                            {
                                label: translate("Branch code"),
                                cell: (b) => <strong>{b.code}</strong>,
                            },
                            {
                                label: translate("Branch / location name"),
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
                            { label: translate("Region / area"), cell: (b) => b.region },
                            {
                                label: translate("Branch email (auto-referral)"),
                                cell: (b) => b.email,
                            },
                            { label: translate("Contact no."), cell: (b) => b.contact_no },
                            {
                                label: translate("Status"),
                                cell: (b) => (
                                    <StatusBadge
                                        status={
                                            b.is_active ? 'Active' : 'Inactive'
                                        }
                                    />
                                ),
                            },
                            {
                                label: translate("Actions"),
                                cell: (b) => (
                                    <div className="flex flex-wrap gap-2">
                                        <RowActionLink kind="edit" href={BASE +
                                                    query({
                                                        tab: 'branches',
                                                        edit: b.branch_id,
                                                    })} />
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
                                                    {translate("Deactivate")}</Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    name="action"
                                                    value="activate"
                                                >
                                                    {translate("Activate")}</Button>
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
                            ? translate("Edit branch / location")
                            : translate("Add branch / location")
                    }
                >
                    <p className="text-sm text-muted-foreground">
                        {translate("All fields are required.")}</p>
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
                            <Field label={translate("Branch code *")}>
                                <Input
                                    name="code"
                                    required
                                    maxLength={20}
                                    pattern="[A-Za-z0-9][A-Za-z0-9\-]*"
                                    placeholder={translate("e.g. CF-CUBAO")}
                                    defaultValue={form.code ?? ''}
                                />
                            </Field>
                            <Field label={translate("Status *")}>
                                <Select
                                    name="is_active"
                                    defaultValue={active}
                                    options={[
                                        { value: '1', label: translate("Active") },
                                        { value: '0', label: translate("Inactive") },
                                    ]}
                                />
                            </Field>
                        </div>
                        <Field label={translate("Branch / location name *")}>
                            <Input
                                name="name"
                                required
                                maxLength={120}
                                placeholder={translate("e.g. CareFirst Diagnostics - Cubao")}
                                defaultValue={form.name ?? ''}
                            />
                        </Field>
                        <Field label={translate("Region / area *")}>
                            <Input
                                name="region"
                                required
                                maxLength={80}
                                list="dg-regions"
                                placeholder={translate("e.g. NCR - Quezon City")}
                                defaultValue={form.region ?? ''}
                            />
                            <datalist id="dg-regions">
                                {props.regions.map((region) => (
                                    <option key={region} value={region} />
                                ))}
                            </datalist>
                        </Field>
                        <Field label={translate("Branch contact no. *")}>
                            <Input
                                name="contact_no"
                                required
                                maxLength={40}
                                placeholder={translate("(02) 8XXX-XXXX")}
                                defaultValue={form.contact_no ?? ''}
                            />
                        </Field>
                        <Field label={translate("Branch recipient email (for auto-referral) *")}>
                            <Input
                                type="email"
                                name="email"
                                required
                                maxLength={160}
                                placeholder={translate("branch.referrals@clinic.example")}
                                defaultValue={form.email ?? ''}
                            />
                        </Field>
                        <Field label={translate("Complete address / notes *")}>
                            <textarea
                                className={textareaClass}
                                name="address"
                                required
                                rows={2}
                                maxLength={255}
                                placeholder={translate("Building, street, city…")}
                                defaultValue={form.address ?? ''}
                            />
                        </Field>
                        <div className="flex gap-2">
                            <Button type="submit">{translate("Save parameter")}</Button>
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
                                            translate("Cancel this setup? What you entered will be discarded."),
                                        )
                                    ) {
                                        router.visit(BASE + '?tab=branches');
                                    }
                                }}
                            >
                                {translate("Cancel")}</Button>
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
                {translate("The system picks the package from the employee's position when HR approves (HR can still choose another). Tests are printed on the referral slip, one per line.")}</Notice>
            {props.packages.length === 0 && (
                <EmptyState>{translate("No packages yet.")}</EmptyState>
            )}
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
                            <Field label={translate("Package name")}>
                                <Input
                                    name="name"
                                    required
                                    maxLength={120}
                                    defaultValue={p.name}
                                />
                            </Field>
                            <Field label={translate("Tests (one per line)")}>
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
                                {translate("Active")}</label>
                            <Button type="submit">{translate("Save package")}</Button>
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
                <Panel title={translate("Referral slip signatory")}>
                    <p className="text-sm text-muted-foreground">
                        {translate("Signs every referral slip (normally the HR Manager).")}</p>
                    <Field label={translate("Signatory")}>
                        <EmployeePicker name="signatory_employee" defaultValue={s.signatory_employee} options={props.employees} />
                    </Field>
                    <Field label={translate("E-signature (PNG or JPG, transparent PNG looks best)")}>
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
                            alt={translate("Current signature")}
                        />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {translate("No signature uploaded yet: slips show a blank signature line.")}</p>
                    )}
                </Panel>
                <Panel title={translate("Alternate signatory")}>
                    <p className="text-sm text-muted-foreground">
                        {translate("Signs instead when the signatory is the patient (a higher-ranking official).")}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label={translate("Name")}>
                            <Input
                                name="alt_signatory_name"
                                maxLength={120}
                                defaultValue={s.alt_signatory_name}
                            />
                        </Field>
                        <Field label={translate("Title")}>
                            <Input
                                name="alt_signatory_title"
                                maxLength={160}
                                defaultValue={s.alt_signatory_title}
                            />
                        </Field>
                    </div>
                    <Field label={translate("E-signature (PNG or JPG)")}>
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
                            alt={translate("Current alternate signature")}
                        />
                    )}
                </Panel>
                <Panel title={translate("Referral email")}>
                    <p className="text-sm text-muted-foreground">
                        {translate("The clinic branch email always receives it; the employee is always copied.")}</p>
                    <Field label={translate("HR copies (CC) *")}>
                        <Input
                            name="cc_emails"
                            required
                            maxLength={255}
                            defaultValue={s.cc_emails}
                            placeholder={translate("hr.benefits@atiera.example")}
                        />
                        <small className="font-normal text-muted-foreground">
                            {translate("Separate several addresses with commas.")}</small>
                    </Field>
                    <Field label={translate("Clinic corporate inbox (optional)")}>
                        <Input
                            name="clinic_inbox"
                            maxLength={255}
                            defaultValue={s.clinic_inbox}
                            placeholder={translate("corporate.endorsement@clinic.example")}
                        />
                        <small className="font-normal text-muted-foreground">
                            {translate("Also receives every referral, e.g. the clinic's central endorsement desk.")}</small>
                    </Field>
                </Panel>
                <Panel title={translate("Billing")}>
                    <Field label={translate("Bill to (company name on the slip and email)")}>
                        <Input
                            name="bill_to"
                            maxLength={160}
                            defaultValue={s.bill_to}
                        />
                    </Field>
                </Panel>
            </div>
            <Button type="submit">{translate("Save settings")}</Button>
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
            <Head title={translate("Diagnostic clinic setup")} />
            <div className="space-y-4">
                <PageTitle title={translate("Diagnostic clinic setup")} fallback />
                <Tabs
                    label={translate("Setup sections")}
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
