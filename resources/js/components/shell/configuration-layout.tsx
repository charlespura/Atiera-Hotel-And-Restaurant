import { t as translate } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { ChevronRight, Settings } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { TabIcon } from './tab-icon';
import type { Configuration, ShellTab } from './types';

const departments = [
    ['Employee', ['department_types', 'position_types', 'employment_types']],
    ['HR1 · Talent Acquisition', ['appraisal_cycle', 'recognition_badge']],
    ['HR2 · Talent Development', ['competency_category']],
    [
        'HR3 · Workforce',
        [
            'shift_request_type',
            'claim_event_type',
            'shift_status',
            'shifts',
            'holiday_types',
            'leave_types',
            'expense_types',
        ],
    ],
    [
        'HR4 · Compensation and HCM',
        ['benefit_types', 'loan_types', 'separation_types'],
    ],
    [
        'ADM · Administrative',
        ['facility_type', 'legal_type', 'record_category', 'visitor_id_type'],
    ],
    [
        'CORE1 · Hotel',
        ['housekeeping_task', 'lost_item_category', 'room_types'],
    ],
    ['CORE2 · Restaurant', ['restaurant_category', 'banquet_event_type']],
    ['LOG1 · Logistics', ['supplier_category', 'asset_category']],
    ['LOG2 · Fleet', ['vehicle_type', 'vehicle_fuel', 'fleet_trip_type']],
    ['FIN · Financials', ['customer_type']],
] as const;

export function departmentOf(key: string) {
    return (
        departments.find(([, keys]) => keys.some((k) => k === key))?.[0] ??
        'General'
    );
}

function TypeNavigation({ group, groups, paths, icons }: Configuration) {
    const [expanded, setExpanded] = useState<string | null>(
        departmentOf(group),
    );
    // The menu stays mounted from type to type, so its search and scroll stay put. When the type changes (the
    // phone select, the back button), open the new type's module.
    const [shown, setShown] = useState(group);
    if (shown !== group) {
        setShown(group);
        setExpanded(departmentOf(group));
    }
    const [query, setQuery] = useState('');
    const search = query.trim().toLowerCase();
    const allSections = [...departments.map(([name]) => name), 'General']
        .map((name) => ({
            name,
            entries: Object.entries(groups).filter(
                ([key]) => departmentOf(key) === name,
            ),
        }))
        .filter((section) => section.entries.length);
    const sections = allSections
        .map(({ name, entries }) => ({
            name,
            entries: entries.filter(([, label]) =>
                (name + ' ' + label).toLowerCase().includes(search),
            ),
        }))
        .filter((section) => section.entries.length);
    return (
        <nav aria-label={translate("Type groups")} className="min-w-0">
            <select
                aria-label={translate("Select type group")}
                className="hr-input w-full xl:hidden"
                value={group}
                onChange={(event) =>
                    router.get(
                        paths[event.target.value],
                        {},
                        { preserveScroll: true },
                    )
                }
            >
                {allSections.map(({ name, entries }) => (
                    <optgroup label={name} key={name}>
                        {entries.map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </optgroup>
                ))}
            </select>
            <div className="hidden rounded-xl border bg-card p-3 text-sm xl:block">
                <Input
                    type="search"
                    aria-label={translate("Search type groups")}
                    placeholder={translate("Search types or modules")}
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    className="mb-2"
                />
                {!sections.length && (
                    <p className="p-2 text-muted-foreground">
                        {translate("No matching types.")}</p>
                )}
                {sections.map(({ name, entries }) => {
                    const open = !!search || expanded === name;
                    return (
                        <div key={name}>
                            <button
                                type="button"
                                aria-expanded={open}
                                disabled={!!search}
                                onClick={() => setExpanded(open ? null : name)}
                                className="flex w-full items-center gap-1.5 rounded-md px-1 py-2.5 text-left font-medium hover:bg-muted"
                            >
                                <ChevronRight
                                    className={
                                        open
                                            ? 'size-4 shrink-0 rotate-90'
                                            : 'size-4 shrink-0'
                                    }
                                />
                                {name}
                                <span className="ml-auto text-xs text-muted-foreground">
                                    {entries.length}
                                </span>
                            </button>
                            {open &&
                                entries.map(([key, label]) => (
                                    <Link
                                        key={key}
                                        href={paths[key]}
                                        preserveScroll
                                        aria-current={
                                            key === group ? 'page' : undefined
                                        }
                                        className="group flex items-center gap-2 rounded-md py-2 pr-2 pl-6 hover:bg-muted aria-[current=page]:bg-primary/10 aria-[current=page]:font-semibold aria-[current=page]:text-primary"
                                    >
                                        <span className="flex shrink-0 text-muted-foreground group-aria-[current=page]:text-primary [&>svg]:size-4">
                                            <TabIcon
                                                name={
                                                    icons?.[key] ?? 'settings'
                                                }
                                            />
                                        </span>
                                        <span className="min-w-0">{label}</span>
                                    </Link>
                                ))}
                        </div>
                    );
                })}
            </div>
        </nav>
    );
}

export function ConfigurationLayout({
    configuration,
    tabs,
    children,
}: {
    configuration: Configuration;
    tabs: ShellTab[];
    children: ReactNode;
}) {
    const { group, groups } = configuration;
    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    {translate("Manage types and settings by module.")}</p>
                {tabs.length > 0 && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="outline" size="sm">
                                <Settings className="size-4" />
                                {translate("System settings")}</Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            className="max-h-[70vh] overflow-y-auto"
                        >
                            {tabs.map((tab) => (
                                <DropdownMenuItem key={tab.href} asChild>
                                    {tab.external ? (
                                        <a
                                            href={tab.href}
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            {tab.label}
                                        </a>
                                    ) : (
                                        <Link href={tab.href}>{tab.label}</Link>
                                    )}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>
            <div className="grid items-start gap-4 xl:grid-cols-[16rem_minmax(0,1fr)]">
                <TypeNavigation {...configuration} />
                <div className="min-w-0 space-y-3">
                    {configuration.dedicated && (
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-semibold">
                                {groups[group]}
                            </h2>
                            {group === 'room_types' && (
                                <Link
                                    className="hr-link text-sm"
                                    href="/core1/hotel/rooms"
                                >
                                    {translate("Rooms & rates")}</Link>
                            )}
                        </div>
                    )}
                    {children}
                </div>
            </div>
        </>
    );
}
