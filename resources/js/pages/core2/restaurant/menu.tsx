import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Money = string | number;
type Flag = boolean | number;

type MenuItem = {
    menu_item_id: string;
    code: string;
    name: string;
    category: string;
    kind: string;
    price: Money;
    description: string | null;
    is_available: Flag;
    cost?: Money;
    ingredients?: number;
};

type RecipeLine = {
    item_id: string;
    qty: Money;
    name: string;
    unit: string;
    avg_cost: Money;
};

type Photo = { id: string; url: string; caption: string | null; sample: boolean };

type Outlet = {
    outlet_id: string;
    name: string;
    storeroom_id: string | null;
    storeroom_name: string | null;
    department_id: string | null;
    department_name: string | null;
    is_active: Flag;
    description: string | null;
    opens_at: string | null;
    closes_at: string | null;
    show_online: Flag;
    takes_bookings: Flag;
};

type MenuTabData = {
    items: MenuItem[];
    photos: Record<string, string>;
    editing: Partial<MenuItem> | null;
    editingPhotos: Photo[];
    recipeLines: RecipeLine[];
    categories: string[];
    canManageCategories: boolean;
    stockItems: { item_id: string; name: string; unit: string }[];
    photoLimit: number;
};

type OutletsTabData = {
    outlets: Outlet[];
    outletPhotos: Record<string, Photo[]>;
    photoLimit: number;
    editingOutlet: Partial<Outlet> | null;
    storerooms: { storeroom_id: string; name: string }[];
    departments: { department_id: string; name: string }[];
};

type Props = {
    tabs: Record<string, string>;
    tab: string;
    data: MenuTabData | OutletsTabData;
};

const base = '/core2/restaurant/menu';
const selectClass = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
const muted = 'text-sm text-muted-foreground';
const linkClass = 'font-medium underline underline-offset-4';
const moneyFmt = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const money = (value: Money) => moneyFmt.format(Number(value));

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

function DishEditor({ data }: { data: MenuTabData }) {
    const editing = data.editing ?? {};
    const form = useForm({
        menu_item_id: editing.menu_item_id ?? '',
        name: editing.name ?? '',
        price: editing.price ? String(editing.price) : '',
        category: editing.category ?? data.categories[0] ?? '',
        description: editing.description ?? '',
        is_available: editing.is_available === undefined ? true : Boolean(editing.is_available),
    });

    const recipeForm = useForm({
        item_id: data.stockItems[0]?.item_id ?? '',
        qty: '',
    });

    const photoForm = useForm<{ photo: File | null; caption: string }>({ photo: null, caption: '' });

    return (
        <div className="space-y-4">
            <Card>
                <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle>{editing.menu_item_id ? `Edit ${editing.name}` : 'New menu item'}</CardTitle>
                    <Link className={linkClass} href={`${base}?tab=menu`}>
                        Close
                    </Link>
                </CardHeader>
                <CardContent>
                    <form
                        className="space-y-3"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            form.post(`${base}/items`);
                        }}
                    >
                        <Field label="Dish name" error={form.errors.name}>
                            <Input required maxLength={120} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        </Field>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Price (VAT incl.)" error={form.errors.price}>
                                <Input
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    value={form.data.price}
                                    onChange={(e) => form.setData('price', e.target.value)}
                                />
                            </Field>
                            <Field label="Category" error={form.errors.category}>
                                <select
                                    className={selectClass}
                                    required
                                    value={form.data.category}
                                    onChange={(e) => form.setData('category', e.target.value)}
                                >
                                    {data.categories.map((c) => (
                                        <option key={c} value={c}>
                                            {c}
                                        </option>
                                    ))}
                                </select>
                                {data.canManageCategories && (
                                    <Link className={linkClass} href="/shared/settings/configurable-types.php?group=restaurant_category">
                                        Manage categories
                                    </Link>
                                )}
                            </Field>
                        </div>
                        <Field label="Description (optional)" error={form.errors.description}>
                            <Input
                                maxLength={255}
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </Field>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.is_available}
                                onChange={(e) => form.setData('is_available', e.target.checked)}
                            />
                            Available to order
                        </label>
                        <Button type="submit" disabled={form.processing}>
                            Save dish
                        </Button>
                    </form>
                </CardContent>
            </Card>

            {editing.menu_item_id && (
                <>
                    <Card>
                        <CardHeader>
                            <CardTitle>Recipe (LOG1 stock per serving)</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                    <thead className="border-b bg-muted/40">
                                        <tr>
                                            <th>Stock item</th>
                                            <th className="text-right">Qty</th>
                                            <th className="text-right">Cost</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.recipeLines.map((line) => (
                                            <tr key={line.item_id} className="border-b last:border-0">
                                                <td>{line.name}</td>
                                                <td className="text-right tabular-nums">
                                                    {line.qty} {line.unit}
                                                </td>
                                                <td className="text-right tabular-nums">
                                                    {money(Number(line.qty) * Number(line.avg_cost))}
                                                </td>
                                                <td className="text-right">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.delete(`${base}/items/${editing.menu_item_id}/recipe/${line.item_id}`)
                                                        }
                                                    >
                                                        Remove
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                        {data.recipeLines.length === 0 && (
                                            <tr>
                                                <td colSpan={4} className={muted}>
                                                    No ingredients yet.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            <form
                                className="flex flex-wrap items-end gap-2"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    recipeForm.post(`${base}/items/${editing.menu_item_id}/recipe`, {
                                        onSuccess: () => recipeForm.setData('qty', ''),
                                    });
                                }}
                            >
                                <Field label="Ingredient" error={recipeForm.errors.item_id}>
                                    <select
                                        className={selectClass}
                                        value={recipeForm.data.item_id}
                                        onChange={(e) => recipeForm.setData('item_id', e.target.value)}
                                    >
                                        {data.stockItems.map((s) => (
                                            <option key={s.item_id} value={s.item_id}>
                                                {s.name} ({s.unit})
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Qty" error={recipeForm.errors.qty}>
                                    <Input
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        required
                                        className="w-28"
                                        value={recipeForm.data.qty}
                                        onChange={(e) => recipeForm.setData('qty', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="secondary" disabled={recipeForm.processing}>
                                    Add
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Dish photos</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="grid gap-2 sm:grid-cols-2">
                                {data.editingPhotos.map((p, idx) => (
                                    <div key={p.id} className="overflow-hidden rounded border">
                                        <img src={p.url} alt={p.caption ?? editing.name ?? 'Dish'} className="h-28 w-full object-cover" />
                                        <div className="flex justify-between gap-1 p-2 text-xs">
                                            {idx > 0 ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(`${base}/photos/menu_item/${editing.menu_item_id}/${p.id}/first`)
                                                    }
                                                >
                                                    First
                                                </Button>
                                            ) : (
                                                <span className={muted}>Cover</span>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    router.delete(`${base}/photos/menu_item/${editing.menu_item_id}/${p.id}`)
                                                }
                                            >
                                                Remove
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                            {data.editingPhotos.length < data.photoLimit && (
                                <form
                                    className="flex flex-wrap items-end gap-2"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        photoForm.post(`${base}/photos/menu_item/${editing.menu_item_id}`, {
                                            forceFormData: true,
                                            onSuccess: () => photoForm.reset(),
                                        });
                                    }}
                                >
                                    <Input
                                        type="file"
                                        accept=".jpg,.jpeg,.png"
                                        required
                                        onChange={(e) => photoForm.setData('photo', e.target.files?.[0] ?? null)}
                                    />
                                    <Button type="submit" variant="secondary" disabled={photoForm.processing}>
                                        Upload photo
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </>
            )}
        </div>
    );
}

function OutletEditor({ data }: { data: OutletsTabData }) {
    const o = data.editingOutlet ?? {};
    const form = useForm({
        outlet_id: o.outlet_id ?? '',
        name: o.name ?? '',
        storeroom_id: o.storeroom_id ?? '',
        department_id: o.department_id ?? '',
        is_active: o.is_active === undefined ? true : Boolean(o.is_active),
        description: o.description ?? '',
        opens_at: o.opens_at ? o.opens_at.slice(0, 5) : '',
        closes_at: o.closes_at ? o.closes_at.slice(0, 5) : '',
        show_online: Boolean(o.show_online),
        takes_bookings: Boolean(o.takes_bookings),
    });

    return (
        <Card>
            <CardHeader className="flex flex-wrap items-center justify-between gap-2">
                <CardTitle>{o.outlet_id ? `Edit ${o.name}` : 'New outlet'}</CardTitle>
                <Link className={linkClass} href={`${base}?tab=outlets`}>
                    Close
                </Link>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-3"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.post(`${base}/outlets`);
                    }}
                >
                    <Field label="Outlet name" error={form.errors.name}>
                        <Input required maxLength={80} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Kitchen storeroom (LOG1)" error={form.errors.storeroom_id}>
                            <select
                                className={selectClass}
                                value={form.data.storeroom_id}
                                onChange={(e) => form.setData('storeroom_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {data.storerooms.map((s) => (
                                    <option key={s.storeroom_id} value={s.storeroom_id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Revenue department (FIN)" error={form.errors.department_id}>
                            <select
                                className={selectClass}
                                value={form.data.department_id}
                                onChange={(e) => form.setData('department_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {data.departments.map((d) => (
                                    <option key={d.department_id} value={d.department_id}>
                                        {d.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <Field label="Website description" error={form.errors.description}>
                        <textarea
                            className="w-full rounded-md border bg-background p-2 text-sm"
                            rows={2}
                            maxLength={500}
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Opens at" error={form.errors.opens_at}>
                            <Input type="time" value={form.data.opens_at} onChange={(e) => form.setData('opens_at', e.target.value)} />
                        </Field>
                        <Field label="Closes at" error={form.errors.closes_at}>
                            <Input type="time" value={form.data.closes_at} onChange={(e) => form.setData('closes_at', e.target.value)} />
                        </Field>
                    </div>
                    <div className="flex flex-wrap gap-4 text-sm">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.is_active}
                                onChange={(e) => form.setData('is_active', e.target.checked)}
                            />
                            Active
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.show_online}
                                onChange={(e) => form.setData('show_online', e.target.checked)}
                            />
                            Show on /booking/
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.takes_bookings}
                                onChange={(e) => form.setData('takes_bookings', e.target.checked)}
                            />
                            Accept online table requests
                        </label>
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Save outlet
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Menu({ tabs, tab, data }: Props) {
    const menuData = tab === 'menu' ? (data as MenuTabData) : null;
    const outletsData = tab === 'outlets' ? (data as OutletsTabData) : null;

    return (
        <AppLayout>
            <Head title={`Menu | ${tabs[tab] ?? 'Menu'}`} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(tabs).map(([key, label]) => (
                            <Button key={key} asChild size="sm" variant={tab === key ? 'default' : 'outline'}>
                                <Link href={`${base}?tab=${encodeURIComponent(key)}`}>{label}</Link>
                            </Button>
                        ))}
                    </div>
                    <Button asChild size="sm">
                        <Link href={tab === 'outlets' ? `${base}?tab=outlets&outlet=new` : `${base}?tab=menu&item=new`}>
                            {tab === 'outlets' ? 'New outlet' : 'New dish'}
                        </Link>
                    </Button>
                </div>

                {tab === 'outlets' && outletsData ? (
                    <div className={outletsData.editingOutlet ? 'grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}>
                        <Card>
                            <CardHeader>
                                <CardTitle>Outlets</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                        <thead className="border-b bg-muted/40">
                                            <tr>
                                                <th>Outlet</th>
                                                <th>Storeroom</th>
                                                <th>Department</th>
                                                <th>Website</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {outletsData.outlets.map((o) => (
                                                <tr key={o.outlet_id} className="border-b last:border-0">
                                                    <td>
                                                        <strong>{o.name}</strong>
                                                        {!o.is_active && <Badge variant="outline">Inactive</Badge>}
                                                    </td>
                                                    <td>{o.storeroom_name ?? '—'}</td>
                                                    <td>{o.department_name ?? '—'}</td>
                                                    <td>
                                                        {o.show_online ? (o.takes_bookings ? 'Shown + bookings' : 'Shown') : 'Hidden'}
                                                    </td>
                                                    <td>
                                                        <Link className={linkClass} href={`${base}?tab=outlets&outlet=${encodeURIComponent(o.outlet_id)}`}>
                                                            Edit
                                                        </Link>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                        {outletsData.editingOutlet && <OutletEditor data={outletsData} />}
                    </div>
                ) : (
                    menuData && (
                        <div className={menuData.editing ? 'grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : ''}>
                            <Card>
                                <CardHeader>
                                    <CardTitle>Menu and recipes</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full text-left text-sm [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2">
                                            <thead className="border-b bg-muted/40">
                                                <tr>
                                                    <th>Dish</th>
                                                    <th>Category</th>
                                                    <th className="text-right">Price</th>
                                                    <th className="text-right">Food cost</th>
                                                    <th>Status</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {menuData.items.map((item) => {
                                                    const priceNum = Number(item.price);
                                                    const costNum = Number(item.cost ?? 0);
                                                    const pct = priceNum > 0 ? Math.round((costNum / priceNum) * 100) : 0;
                                                    return (
                                                        <tr key={item.menu_item_id} className="border-b last:border-0">
                                                            <td>
                                                                <div className="flex items-center gap-2">
                                                                    {menuData.photos[item.menu_item_id] && (
                                                                        <img
                                                                            src={menuData.photos[item.menu_item_id]}
                                                                            alt=""
                                                                            className="h-9 w-9 rounded object-cover"
                                                                        />
                                                                    )}
                                                                    <div>
                                                                        <strong>{item.name}</strong>
                                                                        <div className={muted}>{item.code}</div>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                {item.category}
                                                                <div className={muted}>{item.kind}</div>
                                                            </td>
                                                            <td className="text-right tabular-nums">{money(item.price)}</td>
                                                            <td className="text-right tabular-nums">
                                                                {money(costNum)}{' '}
                                                                <span className={muted}>({pct}% · {item.ingredients ?? 0} ing.)</span>
                                                            </td>
                                                            <td>
                                                                <Button
                                                                    size="sm"
                                                                    variant={item.is_available ? 'default' : 'outline'}
                                                                    onClick={() => router.post(`${base}/items/${item.menu_item_id}/toggle`)}
                                                                >
                                                                    {item.is_available ? 'Available' : '86 / Off'}
                                                                </Button>
                                                            </td>
                                                            <td>
                                                                <Link
                                                                    className={linkClass}
                                                                    href={`${base}?tab=menu&item=${encodeURIComponent(item.menu_item_id)}`}
                                                                >
                                                                    Edit / Recipe
                                                                </Link>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                                {menuData.items.length === 0 && (
                                                    <tr>
                                                        <td colSpan={6} className={muted}>
                                                            No menu items yet.
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>
                            {menuData.editing && <DishEditor data={menuData} />}
                        </div>
                    )
                )}
            </div>
        </AppLayout>
    );
}
