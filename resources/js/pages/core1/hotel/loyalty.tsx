import { t as translate, tk } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import {
    DataTable,
    Details,
    Field,
    FormModal,
    ModalFooter,
    Notice,
    Page,
    Panel,
    Stat,
    Stats,
    StatusBadge,
} from '@/components/erp';
import { loyaltyWord } from '@/lib/loyalty';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { newFormKey } from '@/lib/form-key';
import { formText } from '@/lib/form-post';
import { date, dateTime, money, whole } from '@/lib/format';

type MemberRow = {
    member_id: string;
    member_no: string;
    guest_name: string;
    email: string;
    phone: string | null;
    status: string;
    balance: number;
    level: string;
    last_activity_at: string;
};
type Entry = {
    entry_id: number;
    kind: string;
    points: number;
    amount: string | number;
    description: string;
    requested_by: string | null;
    approved_by: string | null;
    created_at: string;
};
type Member = MemberRow & {
    guest_id: string;
    spent: number;
    worth: number;
    birth_month: number | null;
    birth_day: number | null;
    joined_at: string;
    join_source: string;
    status_note: string | null;
    use_by: string | null;
    next_level: { level: string; pesos: number } | null;
    history: Entry[];
};
type Guest = {
    guest_id: string;
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
};
type MembersData = {
    search: string;
    members: MemberRow[];
    counts: { members: number; active: number; owed: number };
    pointValue: number;
};
type EnrollData = { search: string; matches: Guest[]; guest: Guest | null };
type Limit = { min: number; max: number; whole: boolean };
type RulesData = {
    rules: Record<string, number | boolean>;
    limits: Record<string, Limit>;
};
type MonthRow = {
    month: string;
    given: number;
    used: number;
    pesos: number;
    removed: number;
    expired: number;
    owed: number;
};
type StaffRow = {
    member_added_by: string;
    member_id: string;
    staff_name: string;
    guest_name: string;
    member_no: string;
    bills: number;
    total: string | number;
    points_used: number;
};
type ChangeRow = {
    entry_id: number;
    created_at: string;
    points: number;
    description: string;
    member_id: string;
    member_no: string;
    guest_name: string;
    requested_by: string | null;
    approved_by: string | null;
};
type ReportData = {
    from: string;
    to: string;
    totals: {
        given: number;
        used: number;
        pesos: number;
        expired: number;
        owed: number;
        owed_worth: number;
        joined: number;
    };
    months: MonthRow[];
    staff: StaffRow[];
    changes: ChangeRow[];
};
type Props = {
    tab: 'members' | 'enroll' | 'reports' | 'rules';
    enabled: boolean;
    canEnroll: boolean;
    canManage: boolean;
    member: Member | null;
    data: MembersData | EnrollData | ReportData | RulesData;
};

const base = '/core1/hotel/loyalty';
const memberUrl = (id: string) => `${base}?id=${encodeURIComponent(id)}`;
const months = Array.from({ length: 12 }, (_, index) => index + 1);
const days = Array.from({ length: 31 }, (_, index) => index + 1);
const monthName = (month: number) =>
    date(`2024-${String(month).padStart(2, '0')}-01`).split(' ')[0];
const birthdayText = (month: number | null, day: number | null) =>
    month && day ? `${monthName(month)} ${day}` : '—';

/** A rule that says no comes back as a message on the page, not as a field error: keep the window open then. */
const saved = (page: { props: object }) =>
    Boolean((page.props as { flash?: { success?: string } }).flash?.success);

function LevelBadge({ level }: { level: string }) {
    const tone =
        level === 'Gold' ? 'warning' : level === 'Silver' ? 'info' : 'neutral';
    return (
        <span className={`hr-badge hr-badge-${tone}`}>
            {loyaltyWord(level)}
        </span>
    );
}

function BirthdayFields({
    month,
    day,
    onMonth,
    onDay,
}: {
    month: string;
    day: string;
    onMonth: (value: string) => void;
    onDay: (value: string) => void;
}) {
    return (
        <div className="grid grid-cols-2 gap-3">
            <Field label={translate('Birthday month (optional)')}>
                <select
                    className="hr-input"
                    value={month}
                    onChange={(event) => onMonth(event.target.value)}
                >
                    <option value="">—</option>
                    {months.map((value) => (
                        <option key={value} value={value}>
                            {monthName(value)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={translate('Birthday day')}>
                <select
                    className="hr-input"
                    value={day}
                    onChange={(event) => onDay(event.target.value)}
                >
                    <option value="">—</option>
                    {days.map((value) => (
                        <option key={value} value={value}>
                            {value}
                        </option>
                    ))}
                </select>
            </Field>
        </div>
    );
}

function ManagerFields({
    username,
    pin,
    onChange,
}: {
    username: string;
    pin: string;
    onChange: (key: 'manager_username' | 'manager_pin', value: string) => void;
}) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Field label={translate('Manager username')}>
                <Input
                    required
                    autoComplete="off"
                    maxLength={80}
                    value={username}
                    onChange={(event) =>
                        onChange('manager_username', event.target.value)
                    }
                />
            </Field>
            <Field label={translate('Manager 6-digit PIN')}>
                <Input
                    required
                    type="password"
                    autoComplete="off"
                    inputMode="numeric"
                    pattern="\d{6}"
                    maxLength={6}
                    value={pin}
                    onChange={(event) =>
                        onChange('manager_pin', event.target.value)
                    }
                />
            </Field>
        </div>
    );
}

function PointsForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        points: '',
        reason: '',
        manager_username: '',
        manager_pin: '',
        form_key: newFormKey(),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/points`, {
            preserveScroll: true,
            onSuccess: (page) => saved(page) && onClose(),
        });
    };
    return (
        <FormModal title={translate('Change points')} onClose={onClose}>
            <form className="space-y-4" onSubmit={submit}>
                <p className="hr-muted">
                    {translate(
                        'Use a minus sign to take points away. A different manager approves with their PIN, and both names are kept in the history.',
                    )}
                </p>
                <Field label={translate('Points')} error={form.errors.points}>
                    <Input
                        required
                        type="number"
                        step={1}
                        min={-member.balance}
                        max={100000}
                        value={form.data.points}
                        onChange={(event) =>
                            form.setData('points', event.target.value)
                        }
                    />
                </Field>
                <Field label={translate('Reason')} error={form.errors.reason}>
                    <Input
                        required
                        maxLength={200}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </Field>
                <ManagerFields
                    username={form.data.manager_username}
                    pin={form.data.manager_pin}
                    onChange={(key, value) => form.setData(key, value)}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={translate('Change points')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

function EmailForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        email: member.email,
        manager_username: '',
        manager_pin: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/email`, {
            preserveScroll: true,
            onSuccess: (page) => saved(page) && onClose(),
        });
    };
    return (
        <FormModal
            title={translate('Change membership email')}
            onClose={onClose}
        >
            <form className="space-y-4" onSubmit={submit}>
                <p className="hr-muted">
                    {translate(
                        'The code for using points is sent to this email, so a manager approves the change.',
                    )}
                </p>
                <Field label={translate('Email')} error={form.errors.email}>
                    <Input
                        required
                        type="email"
                        maxLength={128}
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </Field>
                <ManagerFields
                    username={form.data.manager_username}
                    pin={form.data.manager_pin}
                    onChange={(key, value) => form.setData(key, value)}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={translate('Save')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

function BirthdayForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        birth_month: String(member.birth_month ?? ''),
        birth_day: String(member.birth_day ?? ''),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/birthday`, {
            preserveScroll: true,
            onSuccess: (page) => saved(page) && onClose(),
        });
    };
    return (
        <FormModal title={translate('Birthday')} onClose={onClose}>
            <form className="space-y-4" onSubmit={submit}>
                <BirthdayFields
                    month={form.data.birth_month}
                    day={form.data.birth_day}
                    onMonth={(value) => form.setData('birth_month', value)}
                    onDay={(value) => form.setData('birth_day', value)}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={translate('Save')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

function StatusForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const paused = member.status === 'Paused';
    const form = useForm({ paused: !paused, note: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/status`, {
            preserveScroll: true,
            onSuccess: (page) => saved(page) && onClose(),
        });
    };
    return (
        <FormModal
            title={
                paused
                    ? translate('Make this membership active again')
                    : translate('Pause this membership')
            }
            onClose={onClose}
        >
            <form className="space-y-4" onSubmit={submit}>
                {!paused && (
                    <>
                        <p className="hr-muted">
                            {translate(
                                'A paused member keeps the points but cannot earn or use them.',
                            )}
                        </p>
                        <Field
                            label={translate('Reason')}
                            error={form.errors.note}
                        >
                            <Input
                                required
                                maxLength={255}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={
                        paused ? translate('Make active') : translate('Pause')
                    }
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

function MemberView({
    member,
    canEnroll,
    canManage,
}: {
    member: Member;
    canEnroll: boolean;
    canManage: boolean;
}) {
    const [open, setOpen] = useState<
        'points' | 'email' | 'birthday' | 'status' | null
    >(null);
    const close = () => setOpen(null);
    const paused = member.status === 'Paused';
    const button = (key: NonNullable<typeof open>, label: string) => (
        <button
            type="button"
            className="ui-button ui-button-secondary"
            onClick={() => setOpen(key)}
        >
            {label}
        </button>
    );
    const rows: [ReactNode, ReactNode][] = [
        [translate('Member number'), member.member_no],
        [translate('Email'), member.email],
        [translate('Phone'), member.phone || '—'],
        [
            translate('Birthday'),
            birthdayText(member.birth_month, member.birth_day),
        ],
        [
            translate('Joined'),
            `${date(member.joined_at)} · ${loyaltyWord(member.join_source)}`,
        ],
        [
            translate('Last earned or used points'),
            date(member.last_activity_at),
        ],
        [
            translate('Points good until'),
            member.use_by ? date(member.use_by) : '—',
        ],
    ];
    return (
        <>
            <p>
                <Link className="hr-link" href={base}>
                    {translate('← Members')}
                </Link>
            </p>
            <Stats>
                <Stat
                    label={translate('Points')}
                    value={whole(member.balance)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(member.worth),
                    })}
                />
                <Stat
                    label={translate('Level')}
                    value={loyaltyWord(member.level)}
                    detail={
                        member.next_level
                            ? translate(':amount more to reach :level', {
                                  amount: money(member.next_level.pesos),
                                  level: loyaltyWord(member.next_level.level),
                              })
                            : translate('The highest level')
                    }
                />
                <Stat
                    label={translate('Spent in the last 12 months')}
                    value={money(member.spent)}
                />
            </Stats>
            {paused && (
                <Notice tone="warning">
                    {translate('This membership is paused: :reason', {
                        reason: member.status_note ?? '—',
                    })}
                </Notice>
            )}
            <Panel
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        {member.guest_name} <LevelBadge level={member.level} />{' '}
                        <StatusBadge status={member.status} />
                    </span>
                }
                actions={
                    <>
                        {button('points', translate('Change points'))}
                        {button('email', translate('Change email'))}
                        {canEnroll && button('birthday', translate('Birthday'))}
                        {canManage &&
                            button(
                                'status',
                                paused
                                    ? translate('Make active')
                                    : translate('Pause'),
                            )}
                    </>
                }
            >
                <Details items={rows} />
            </Panel>
            <Panel title={translate('Points history')}>
                <DataTable
                    label={translate('Points history')}
                    rows={member.history}
                    rowKey={(entry) => String(entry.entry_id)}
                    empty={translate(
                        'No points yet. The first ones come with the next stay or restaurant bill.',
                    )}
                    columns={[
                        {
                            label: translate('Date'),
                            cell: (entry) => dateTime(entry.created_at),
                            sort: (entry) => entry.entry_id,
                        },
                        {
                            label: translate('What'),
                            cell: (entry) => (
                                <>
                                    <strong>{loyaltyWord(entry.kind)}</strong>
                                    <div className="hr-muted">
                                        {entry.description}
                                    </div>
                                </>
                            ),
                        },
                        {
                            label: translate('Amount'),
                            numeric: true,
                            cell: (entry) =>
                                Number(entry.amount) > 0
                                    ? money(entry.amount)
                                    : '',
                            sort: (entry) => Number(entry.amount),
                        },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (entry) => (
                                <strong>
                                    {entry.points > 0 ? '+' : ''}
                                    {whole(entry.points)}
                                </strong>
                            ),
                            sort: (entry) => entry.points,
                        },
                        {
                            label: translate('By'),
                            cell: (entry) =>
                                entry.approved_by
                                    ? translate(
                                          ':requester, approved by :approver',
                                          {
                                              requester:
                                                  entry.requested_by ?? '—',
                                              approver: entry.approved_by,
                                          },
                                      )
                                    : (entry.requested_by ?? ''),
                        },
                    ]}
                />
            </Panel>
            {open === 'points' && (
                <PointsForm member={member} onClose={close} />
            )}
            {open === 'email' && <EmailForm member={member} onClose={close} />}
            {open === 'birthday' && (
                <BirthdayForm member={member} onClose={close} />
            )}
            {open === 'status' && (
                <StatusForm member={member} onClose={close} />
            )}
        </>
    );
}

function SearchForm({
    search,
    tab,
    label,
    placeholder,
}: {
    search: string;
    tab: string;
    label: string;
    placeholder: string;
}) {
    return (
        <form
            className="flex max-w-lg gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                const q = formText(new FormData(event.currentTarget), 'q');
                router.get(base, q ? { tab, q } : { tab });
            }}
        >
            <Input
                key={search}
                type="search"
                name="q"
                aria-label={label}
                placeholder={placeholder}
                defaultValue={search}
                maxLength={80}
            />
            <button type="submit" className="ui-button ui-button-primary">
                {translate('Search')}
            </button>
        </form>
    );
}

function MembersTab({ data }: { data: MembersData }) {
    return (
        <>
            <Stats>
                <Stat
                    label={translate('Members')}
                    value={whole(data.counts.members)}
                    detail={translate(':count active', {
                        count: whole(data.counts.active),
                    })}
                />
                <Stat
                    label={translate('Points guests still have')}
                    value={whole(data.counts.owed)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(data.counts.owed * data.pointValue),
                    })}
                />
            </Stats>
            <Panel title={translate('Members')}>
                <SearchForm
                    search={data.search}
                    tab="members"
                    label={translate('Search members')}
                    placeholder={translate(
                        'Name, member number, email or phone',
                    )}
                />
                <DataTable
                    label={translate('Loyalty members')}
                    rows={data.members}
                    rowKey={(row) => row.member_id}
                    empty={
                        data.search
                            ? translate('No members match this search.')
                            : translate(
                                  'No members yet. Enroll a guest to start.',
                              )
                    }
                    columns={[
                        {
                            label: translate('Member'),
                            cell: (row) => (
                                <>
                                    <Link
                                        className="hr-link"
                                        href={memberUrl(row.member_id)}
                                    >
                                        {row.guest_name}
                                    </Link>
                                    <div className="hr-muted">
                                        {row.member_no}
                                    </div>
                                </>
                            ),
                        },
                        {
                            label: translate('Contact'),
                            cell: (row) => (
                                <>
                                    {row.email}
                                    <div className="hr-muted">{row.phone}</div>
                                </>
                            ),
                        },
                        {
                            label: translate('Level'),
                            cell: (row) => <LevelBadge level={row.level} />,
                        },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (row) => whole(row.balance),
                            sort: (row) => row.balance,
                        },
                        {
                            label: translate('Last activity'),
                            cell: (row) => date(row.last_activity_at),
                            sort: (row) => row.last_activity_at,
                        },
                        {
                            label: translate('Status'),
                            cell: (row) => <StatusBadge status={row.status} />,
                        },
                    ]}
                />
            </Panel>
        </>
    );
}

function EnrollForm({ guest }: { guest: Guest | null }) {
    const form = useForm({
        guest_id: guest?.guest_id ?? '',
        first_name: guest?.first_name ?? '',
        last_name: guest?.last_name ?? '',
        email: guest?.email ?? '',
        phone: guest?.phone ?? '',
        birth_month: '',
        birth_day: '',
        consent: false,
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    };
    const fields = [
        ['first_name', translate('First name'), 80, true],
        ['last_name', translate('Last name'), 80, true],
        ['email', translate('Email'), 128, true],
        ['phone', translate('Phone'), 40, false],
    ] as const;
    return (
        <form className="space-y-4" onSubmit={submit}>
            <div className="grid gap-3 sm:grid-cols-2">
                {fields.map(([key, label, max, required]) => (
                    <Field key={key} label={label} error={form.errors[key]}>
                        <Input
                            required={required}
                            type={key === 'email' ? 'email' : 'text'}
                            maxLength={max}
                            readOnly={
                                guest !== null &&
                                (key !== 'email' || Boolean(guest.email)) &&
                                key !== 'phone'
                            }
                            value={form.data[key]}
                            onChange={(event) =>
                                form.setData(key, event.target.value)
                            }
                        />
                    </Field>
                ))}
            </div>
            <BirthdayFields
                month={form.data.birth_month}
                day={form.data.birth_day}
                onMonth={(value) => form.setData('birth_month', value)}
                onDay={(value) => form.setData('birth_day', value)}
            />
            <label className="flex items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    required
                    className="mt-1"
                    checked={form.data.consent}
                    onChange={(event) =>
                        form.setData('consent', event.target.checked)
                    }
                />
                <span>
                    {translate(
                        'The guest agrees to join, and to ATIERA keeping their stays and restaurant bills to count points and emailing them about their points.',
                    )}
                </span>
            </label>
            {form.errors.consent && (
                <Notice tone="danger">{form.errors.consent}</Notice>
            )}
            <button
                type="submit"
                className="ui-button ui-button-primary"
                disabled={form.processing}
            >
                {translate('Enroll guest')}
            </button>
        </form>
    );
}

function EnrollTab({ data }: { data: EnrollData }) {
    return (
        <>
            {!data.guest && (
                <Panel title={translate('Find the guest')}>
                    <SearchForm
                        search={data.search}
                        tab="enroll"
                        label={translate('Search guests')}
                        placeholder={translate('Name, email or phone')}
                    />
                    {data.search !== '' && (
                        <DataTable
                            label={translate('Guests who are not members yet')}
                            rows={data.matches}
                            rowKey={(row) => row.guest_id}
                            empty={translate(
                                'No guest matches, or they are already a member. You can enroll a new guest below.',
                            )}
                            columns={[
                                {
                                    label: translate('Guest'),
                                    cell: (row) => (
                                        <Link
                                            className="hr-link"
                                            href={`${base}?tab=enroll&guest=${encodeURIComponent(row.guest_id)}`}
                                        >
                                            {row.first_name} {row.last_name}
                                        </Link>
                                    ),
                                },
                                {
                                    label: translate('Contact'),
                                    cell: (row) =>
                                        [row.email, row.phone]
                                            .filter(Boolean)
                                            .join(' · '),
                                },
                            ]}
                        />
                    )}
                </Panel>
            )}
            <Panel
                title={
                    data.guest
                        ? translate('Enroll :name', {
                              name: `${data.guest.first_name} ${data.guest.last_name}`,
                          })
                        : translate('Enroll a new guest')
                }
                actions={
                    data.guest && (
                        <Link className="hr-link" href={`${base}?tab=enroll`}>
                            {translate('Choose another guest')}
                        </Link>
                    )
                }
            >
                <EnrollForm
                    key={data.guest?.guest_id ?? 'new'}
                    guest={data.guest}
                />
            </Panel>
        </>
    );
}

const RULES: { title: string; fields: [string, string][] }[] = [
    {
        title: tk('Earning points'),
        fields: [
            ['loyalty_pesos_per_point', tk('Pesos paid for one point')],
            ['loyalty_birthday_points', tk('Birthday points (0: none)')],
        ],
    },
    {
        title: tk('Using points'),
        fields: [
            ['loyalty_point_value', tk('Pesos one point takes off')],
            ['loyalty_min_redeem', tk('Fewest points at a time')],
            ['loyalty_max_bill_percent', tk('Largest part of a bill (%)')],
        ],
    },
    {
        title: tk('Expiry'),
        fields: [
            [
                'loyalty_expiry_months',
                tk('Months without activity before points expire (0: never)'),
            ],
            [
                'loyalty_expiry_warning_days',
                tk('Days before expiry the guest is emailed'),
            ],
        ],
    },
    {
        title: tk('Levels'),
        fields: [
            ['loyalty_silver_spend', tk('Silver: pesos spent in 12 months')],
            ['loyalty_silver_bonus_percent', tk('Silver: extra points (%)')],
            ['loyalty_gold_spend', tk('Gold: pesos spent in 12 months')],
            ['loyalty_gold_bonus_percent', tk('Gold: extra points (%)')],
        ],
    },
];

function RulesTab({ data }: { data: RulesData }) {
    const form = useForm<Record<string, string | boolean>>({
        ...Object.fromEntries(
            Object.keys(data.limits).map((key) => [
                key,
                String(data.rules[key]),
            ]),
        ),
        loyalty_enabled: Boolean(data.rules.loyalty_enabled),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/rules`, { preserveScroll: true });
    };
    return (
        <Panel title={translate('Loyalty rules')}>
            <form className="space-y-6" onSubmit={submit}>
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1"
                        checked={Boolean(form.data.loyalty_enabled)}
                        onChange={(event) =>
                            form.setData(
                                'loyalty_enabled',
                                event.target.checked,
                            )
                        }
                    />
                    <span>
                        {translate(
                            'The program is on. Untick to pause it: nobody earns, uses or loses points, and balances are kept.',
                        )}
                    </span>
                </label>
                {RULES.map((group) => (
                    <fieldset key={group.title} className="space-y-3">
                        <legend className="font-semibold">
                            {translate(group.title)}
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {group.fields.map(([key, label]) => (
                                <Field key={key} label={translate(label)}>
                                    <Input
                                        required
                                        type="number"
                                        min={data.limits[key].min}
                                        max={data.limits[key].max}
                                        step={data.limits[key].whole ? 1 : 0.01}
                                        value={String(form.data[key])}
                                        onChange={(event) =>
                                            form.setData(
                                                key,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            ))}
                        </div>
                    </fieldset>
                ))}
                <p className="hr-muted">
                    {translate(
                        'New rules apply from the next bill. Points already given stay, and a new point value also applies to them.',
                    )}
                </p>
                <button
                    type="submit"
                    className="ui-button ui-button-primary"
                    disabled={form.processing}
                >
                    {translate('Save')}
                </button>
            </form>
        </Panel>
    );
}

function ReportsTab({ data }: { data: ReportData }) {
    const { totals } = data;
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get(base, {
            tab: 'reports',
            from: formText(form, 'from'),
            to: formText(form, 'to'),
        });
    };
    const member = (row: {
        member_id: string;
        guest_name: string;
        member_no: string;
    }) => (
        <>
            <Link className="hr-link" href={memberUrl(row.member_id)}>
                {row.guest_name}
            </Link>
            <div className="hr-muted">{row.member_no}</div>
        </>
    );
    return (
        <>
            <form
                onSubmit={submit}
                className="flex flex-wrap items-end gap-3"
                key={`${data.from}-${data.to}`}
            >
                <Field label={translate('From')}>
                    <Input type="date" name="from" defaultValue={data.from} />
                </Field>
                <Field label={translate('To')}>
                    <Input type="date" name="to" defaultValue={data.to} />
                </Field>
                <button type="submit" className="ui-button ui-button-secondary">
                    {translate('Show')}
                </button>
            </form>
            <Stats>
                <Stat
                    label={translate('Points given')}
                    value={whole(totals.given)}
                    detail={translate(':count new members', {
                        count: whole(totals.joined),
                    })}
                />
                <Stat
                    label={translate('Points used')}
                    value={whole(totals.used)}
                    detail={translate(':amount taken off bills', {
                        amount: money(totals.pesos),
                    })}
                />
                <Stat
                    label={translate('Points expired')}
                    value={whole(totals.expired)}
                />
                <Stat
                    label={translate('Points guests still have today')}
                    value={whole(totals.owed)}
                    detail={translate('Worth :amount off a bill', {
                        amount: money(totals.owed_worth),
                    })}
                />
            </Stats>
            <Panel title={translate('Points per month')}>
                <DataTable<MonthRow>
                    label={translate('Points per month')}
                    rows={data.months}
                    rowKey={(row) => row.month}
                    empty={translate('No points in this period.')}
                    columns={[
                        {
                            label: translate('Month'),
                            cell: (row) => {
                                const [month, , year] = date(row.month).split(
                                    ' ',
                                );
                                return `${month} ${year}`;
                            },
                            sort: (row) => row.month,
                        },
                        {
                            label: translate('Given'),
                            numeric: true,
                            cell: (row) => whole(row.given),
                            sort: (row) => row.given,
                        },
                        {
                            label: translate('Used'),
                            numeric: true,
                            cell: (row) => whole(row.used),
                            sort: (row) => row.used,
                        },
                        {
                            label: translate('Taken off bills'),
                            numeric: true,
                            cell: (row) => money(row.pesos),
                            sort: (row) => row.pesos,
                        },
                        {
                            label: translate('Removed by a manager'),
                            numeric: true,
                            cell: (row) => whole(row.removed),
                            sort: (row) => row.removed,
                        },
                        {
                            label: translate('Expired'),
                            numeric: true,
                            cell: (row) => whole(row.expired),
                            sort: (row) => row.expired,
                        },
                        {
                            label: translate('Still owed at month end'),
                            numeric: true,
                            cell: (row) => whole(row.owed),
                            sort: (row) => row.owed,
                        },
                    ]}
                />
            </Panel>
            <Panel title={translate('Members added to restaurant bills')}>
                <p className="hr-muted">
                    {translate(
                        'The same staff member adding the same member very often can mean points are collected on other guests’ bills. Check those bills.',
                    )}
                </p>
                <DataTable<StaffRow>
                    label={translate('Members added to restaurant bills')}
                    rows={data.staff}
                    rowKey={(row) => `${row.member_added_by}-${row.member_id}`}
                    empty={translate(
                        'No restaurant bills with a member in this period.',
                    )}
                    columns={[
                        {
                            label: translate('Added by'),
                            cell: (row) => row.staff_name,
                            sort: (row) => row.staff_name,
                        },
                        { label: translate('Member'), cell: member },
                        {
                            label: translate('Bills'),
                            numeric: true,
                            cell: (row) => whole(row.bills),
                            sort: (row) => Number(row.bills),
                        },
                        {
                            label: translate('Total'),
                            numeric: true,
                            cell: (row) => money(row.total),
                            sort: (row) => Number(row.total),
                        },
                        {
                            label: translate('Points used'),
                            numeric: true,
                            cell: (row) => whole(row.points_used),
                            sort: (row) => Number(row.points_used),
                        },
                    ]}
                />
            </Panel>
            <Panel title={translate('Points changed by hand')}>
                <DataTable<ChangeRow>
                    label={translate('Points changed by hand')}
                    rows={data.changes}
                    rowKey={(row) => String(row.entry_id)}
                    empty={translate(
                        'Nobody changed points by hand in this period.',
                    )}
                    columns={[
                        {
                            label: translate('Date'),
                            cell: (row) => dateTime(row.created_at),
                            sort: (row) => row.created_at,
                        },
                        { label: translate('Member'), cell: member },
                        {
                            label: translate('Points'),
                            numeric: true,
                            cell: (row) =>
                                (row.points > 0 ? '+' : '') + whole(row.points),
                            sort: (row) => Number(row.points),
                        },
                        {
                            label: translate('Reason'),
                            cell: (row) => row.description,
                        },
                        {
                            label: translate('Asked by'),
                            cell: (row) => row.requested_by ?? '—',
                        },
                        {
                            label: translate('Approved by'),
                            cell: (row) => row.approved_by ?? '—',
                        },
                    ]}
                />
            </Panel>
        </>
    );
}

export default function Loyalty({
    tab,
    enabled,
    canEnroll,
    canManage,
    member,
    data,
}: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: translate('Loyalty'), href: base }]}>
            <Head
                title={
                    member
                        ? `${member.guest_name} | ${translate('Loyalty')}`
                        : translate('Loyalty')
                }
            />
            <Page title={translate('Loyalty')}>
                {!enabled && (
                    <Notice tone="warning">
                        {translate(
                            'The loyalty program is paused. Members keep their points, but nobody can earn or use them.',
                        )}
                    </Notice>
                )}
                {member ? (
                    <MemberView
                        key={member.member_id}
                        member={member}
                        canEnroll={canEnroll}
                        canManage={canManage}
                    />
                ) : tab === 'enroll' ? (
                    <EnrollTab data={data as EnrollData} />
                ) : tab === 'reports' ? (
                    <ReportsTab data={data as ReportData} />
                ) : tab === 'rules' ? (
                    <RulesTab data={data as RulesData} />
                ) : (
                    <MembersTab data={data as MembersData} />
                )}
            </Page>
        </AppLayout>
    );
}
