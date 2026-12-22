import { t as translate } from '@/lib/i18n';
import { EmptyState } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

type Cell = [string, string];
type ReportRow = { employee_id: string; name: string; cells: Cell[] };
type Report = {
    department: string;
    departmentId: string;
    position: string;
    positionId: string;
    days: string[];
    rows: ReportRow[];
};
type Props = { allDepartments: boolean; csrfToken: string; report: Report };

function dateLabel(date: string, options: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric' }): string {
    return new Intl.DateTimeFormat('en', options).format(new Date(`${date}T12:00:00`));
}

function dateValue(date: Date): string {
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

function reportUrl(report: Report, allDepartments: boolean, weekStart: string): string {
    const query = new URLSearchParams();
    if (allDepartments && report.departmentId !== '') query.set('department', report.departmentId);
    if (report.positionId !== '') query.set('role', report.positionId);
    query.set('week_start', weekStart);

    return `/hr3/shift/pdfreport?${query}`;
}

export default function Pdfreport({ allDepartments, csrfToken, report }: Props) {
    const previous = new Date(`${report.days[0]}T12:00:00`);
    previous.setDate(previous.getDate() - 7);
    const next = new Date(`${report.days[0]}T12:00:00`);
    next.setDate(next.getDate() + 7);
    const weekLabel = `${dateLabel(report.days[0], { month: 'long', day: 'numeric', year: 'numeric' })} – ${dateLabel(report.days[6], { month: 'long', day: 'numeric', year: 'numeric' })}`;
    const rosterUrl = `/hr3/shift/assign-shift?${new URLSearchParams({
        ...(allDepartments && report.departmentId !== '' ? { department: report.departmentId } : {}),
        ...(report.positionId !== '' ? { role: report.positionId } : {}),
        week_start: report.days[0],
    })}`;

    return <><Head title={translate("Shift report")} /><div className="space-y-6 print:p-0">
        <header><PageTitle title={translate("Shift report")} fallback /><p className="text-sm text-muted-foreground">{weekLabel}</p></header>

        <Card className="print:shadow-none"><CardContent className="pt-6">
            <dl className="grid gap-3 sm:grid-cols-3">
                <div><dt className="text-sm text-muted-foreground">{translate("Department")}</dt><dd>{report.department || '—'}</dd></div>
                <div><dt className="text-sm text-muted-foreground">{translate("Position")}</dt><dd>{report.position || '—'}</dd></div>
                <div><dt className="text-sm text-muted-foreground">{translate("Week")}</dt><dd>{weekLabel}</dd></div>
            </dl>
            <div className="mt-4 flex flex-wrap gap-2 print:hidden">
                <Button asChild variant="outline"><Link href={reportUrl(report, allDepartments, dateValue(previous))}>{translate("‹ Previous")}</Link></Button>
                <Button asChild variant="outline"><Link href={reportUrl(report, allDepartments, dateValue(next))}>{translate("Next ›")}</Link></Button>
                <Button type="button" variant="outline" onClick={() => window.print()}>{translate("Print")}</Button>
                <form data-identity="export the shift report" data-report="shift_report" method="post" action="/hr3/shift/exportpdf" target="_blank">
                    <input type="hidden" name="_token" value={csrfToken} />
                    <input type="hidden" name="department" value={report.departmentId} />
                    <input type="hidden" name="role" value={report.positionId} />
                    <input type="hidden" name="week_start" value={report.days[0]} />
                    <Button type="submit">{translate("Download PDF")}</Button>
                </form>
                <Button asChild variant="outline"><Link href={rosterUrl}>{translate("Back to roster")}</Link></Button>
            </div>
        </CardContent></Card>

        <Card className="print:shadow-none"><CardContent className="pt-6">
            <div className="ui-table-scroll overflow-x-auto"><table className="ui-table w-full min-w-[1050px] text-left text-sm">
                <thead><tr className="border-b"><th className="min-w-44 p-2">{translate("Employee")}</th>{report.days.map((day) =>
                    <th key={day} className="p-2 text-center">{dateLabel(day, { weekday: 'short' })}<small className="block text-muted-foreground">{dateLabel(day)}</small></th>)}</tr></thead>
                <tbody>{report.rows.map((row) => <tr key={row.employee_id} className="border-b">
                    <td className="p-2">{row.name}</td>{row.cells.map(([label, note], index) =>
                        <td key={`${row.employee_id}-${report.days[index]}`} className="p-2 text-center">
                            {label}{note !== '' && <small className="block text-muted-foreground">{note}</small>}
                        </td>)}
                </tr>)}</tbody>
            </table>
            {report.rows.length === 0 && <EmptyState>{report.positionId === '' ? translate("Pick a position on the roster first.") : translate("No employees found for this position.")}</EmptyState>}</div>
        </CardContent></Card>
    </div></>;
}

Pdfreport.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
