import { Head, router } from '@inertiajs/react';
import { Page, Select } from '@/components/erp';
import { Floor } from '@/components/pos/floor';
import { OrderScreen } from '@/components/pos/order';
import { Sales } from '@/components/pos/sales';
import { base } from '@/components/pos/types';
import type {
    Bill,
    Dish,
    FloorData,
    SalesData,
    Till,
} from '@/components/pos/types';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

type Props = {
    tabs: Record<string, string>;
    tab: string;
    outlets: { outlet_id: string; name: string }[];
    outletId: string;
    canUse: boolean;
    canSupervise: boolean;
    bill: Bill | null;
    menu: Dish[];
    till: Till;
    data: FloorData | SalesData;
};

/** CORE2 Point of sale (App\Http\Controllers\Core2\Restaurant\PosController). Its parts are in components/pos. */
export default function Pos({
    tabs,
    tab,
    outlets,
    outletId,
    canUse,
    bill,
    menu,
    till,
    data,
}: Props) {
    if (bill) {
        return (
            <AppLayout>
                <Head title={`${t('POS')} | ${bill.order.order_no}`} />
                <Page title={t('Point of sale')}>
                    <OrderScreen
                        key={bill.order.order_id}
                        bill={bill}
                        menu={menu}
                        till={till}
                        canUse={canUse}
                    />
                </Page>
            </AppLayout>
        );
    }
    const outletChoice = outlets.length > 1 && (
        <Select
            className="w-auto"
            aria-label={t('Outlet')}
            options={outlets.map((outlet) => ({
                value: outlet.outlet_id,
                label: outlet.name,
            }))}
            value={outletId}
            onChange={(event) =>
                router.get(base, { outlet: event.target.value, tab })
            }
        />
    );
    return (
        <AppLayout>
            <Head
                title={t('POS | :value1', {
                    value1: tabs[tab] ?? t('Point of sale'),
                })}
            />
            <Page title={t('Point of sale')}>
                {tab === 'sales' ? (
                    <>
                        {outletChoice}
                        <Sales data={data as SalesData} outletId={outletId} />
                    </>
                ) : (
                    <Floor
                        data={data as FloorData}
                        guests={till.inhouseGuests}
                        outletId={outletId}
                        canUse={canUse}
                    >
                        {outletChoice}
                    </Floor>
                )}
            </Page>
        </AppLayout>
    );
}
