import { t as translate } from '@/lib/i18n';
import { RowAction } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type Account = { account_code: string; name: string };
type Item = { item_id: string; sku: string; name: string; unit: string; category: string };
type Department = { department_id: string; name: string };
type Line = { item_id: string; description: string; unit: string; qty: number | string; cost: number | string; account: string };
type Props = { departmentId: string | null; departments: Department[]; accounts: Account[]; items: Item[]; prefill: Partial<Line>[]; helpdeskTicket: { ticket_id: string; ticket_no: string; title: string } | null };
const base = '/log1/logistics/requests';
const blankLine = (): Line => ({ item_id: '', description: '', unit: 'pc', qty: 1, cost: '', account: '5900' });

export default function CreatePurchaseRequest({ departmentId, departments, accounts, items, prefill, helpdeskTicket }: Props) {
    const form = useForm({ department_id: departmentId ?? '', purpose: '', needed_by: '', helpdesk_ticket_id: helpdeskTicket?.ticket_id ?? '', lines: (prefill.length ? prefill : [blankLine()]).map((line) => ({ ...blankLine(), ...line })) as Line[] });
    const updateLine = (index: number, field: keyof Line, value: string) => form.setData('lines', form.data.lines.map((line, row) => row === index ? { ...line, [field]: value } : line));
    const selectItem = (index: number, itemId: string) => {
        const item = items.find((value) => value.item_id === itemId);
        form.setData('lines', form.data.lines.map((line, row) => row === index
            ? { ...line, item_id: itemId, ...(item ? { description: item.name, unit: item.unit } : {}) }
            : line));
    };
    const addLine = () => form.setData('lines', [...form.data.lines, blankLine()]);
    const removeLine = (index: number) => form.setData('lines', form.data.lines.length > 1 ? form.data.lines.filter((_, row) => row !== index) : form.data.lines);

    return (
        <>
            <Head title={translate("New purchase request")} />
            <div className="space-y-6">
                <header><Link href={base} className="text-sm text-muted-foreground hover:underline">{translate("Purchase requests")}</Link><PageTitle title={translate("New purchase request")} fallback /></header>
                {helpdeskTicket && <p className="rounded-md border bg-muted/40 p-3 text-sm">{translate("Related ticket")} {helpdeskTicket.ticket_no}: {helpdeskTicket.title}</p>}
                <form onSubmit={(event) => { event.preventDefault(); form.post(base); }} className="space-y-5">
                    <Card><CardHeader><CardTitle>{translate("Request details")}</CardTitle></CardHeader><CardContent className="grid gap-4 md:grid-cols-2">
                        {departments.length > 0 && <label className="space-y-1 text-sm">{translate("Department")}<select className="hr-input h-9 w-full" value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}><option value="">{translate("Choose department")}</option>{departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}</select>{form.errors.department_id && <span className="text-destructive">{form.errors.department_id}</span>}</label>}
                        <label className="space-y-1 text-sm">{translate("Needed by")}<Input type="date" value={form.data.needed_by} onChange={(event) => form.setData('needed_by', event.target.value)} />{form.errors.needed_by && <span className="text-destructive">{form.errors.needed_by}</span>}</label>
                        <label className="space-y-1 text-sm md:col-span-2">{translate("Purpose")}<Input maxLength={255} value={form.data.purpose} onChange={(event) => form.setData('purpose', event.target.value)} placeholder={translate("What is being purchased and why?")} />{form.errors.purpose && <span className="text-destructive">{form.errors.purpose}</span>}</label>
                    </CardContent></Card>
                    <Card><CardHeader><CardTitle>{translate("Items and estimates")}</CardTitle></CardHeader><CardContent className="space-y-4">
                        {form.data.lines.map((line, index) => <div key={index} className="grid gap-3 rounded-md border p-4 md:grid-cols-12">
                            <label className="space-y-1 text-sm md:col-span-4">{translate("Stock item (optional)")}<select className="hr-input h-9 w-full" value={line.item_id} onChange={(event) => selectItem(index, event.target.value)}><option value="">{translate("Not a stock item")}</option>{items.map((item) => <option key={item.item_id} value={item.item_id}>{item.name} ({item.unit}) · {item.sku}</option>)}</select></label>
                            <label className="space-y-1 text-sm md:col-span-4">{translate("Description")}<Input maxLength={255} value={line.description} onChange={(event) => updateLine(index, 'description', event.target.value)} /></label>
                            <label className="space-y-1 text-sm md:col-span-2">{translate("Quantity")}<Input type="number" min="0.001" step="0.001" value={line.qty} onChange={(event) => updateLine(index, 'qty', event.target.value)} /></label>
                            <label className="space-y-1 text-sm md:col-span-2">{translate("Unit cost")}<Input type="number" min="0.01" step="0.01" value={line.cost} onChange={(event) => updateLine(index, 'cost', event.target.value)} /></label>
                            <label className="space-y-1 text-sm md:col-span-10">{translate("Expense / asset account")}<select className="hr-input h-9 w-full" value={line.account} onChange={(event) => updateLine(index, 'account', event.target.value)}>{accounts.map((account) => <option key={account.account_code} value={account.account_code}>{account.account_code}  {translate("·")} {account.name}</option>)}</select></label>
                            <div className="flex items-end justify-end md:col-span-2"><RowAction kind="delete" label={translate("Remove line")} onClick={() => removeLine(index)} /></div>
                            {Object.entries(form.errors).filter(([key]) => key.startsWith(`lines.${index}.`)).map(([key, message]) => <p key={key} className="text-sm text-destructive md:col-span-12">{message}</p>)}
                        </div>)}
                        {form.errors.lines && <p className="text-sm text-destructive">{form.errors.lines}</p>}
                        <Button type="button" variant="outline" onClick={addLine}><Plus />  {translate("Add line")}</Button>
                    </CardContent></Card>
                    <div className="flex justify-end gap-3"><Button asChild variant="outline"><Link href={base}>{translate("Cancel")}</Link></Button><Button type="submit" disabled={form.processing}>{translate("Send for approval")}</Button></div>
                </form>
            </div>
        </>
    );
}

CreatePurchaseRequest.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
