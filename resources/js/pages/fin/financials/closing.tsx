import { Head } from '@inertiajs/react';
import { Matching } from '@/components/closing/matching';
import { Months } from '@/components/closing/months';
import { Statements } from '@/components/closing/statements';
import type { BankData, Check, Month } from '@/components/closing/types';
import { Page } from '@/components/erp';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

type Props = {
    tabs: Record<string, string>;
    tab: string;
    today: string;
    canClose: boolean;
    canMatch: boolean;
    check?: Check;
    data: { months: Month[] } | BankData;
};

/** FIN Month closing (App\Http\Controllers\Fin\Financials\ClosingController). Its parts are in components/closing. */
export default function Closing({
    tab,
    today,
    canClose,
    canMatch,
    check,
    data,
}: Props) {
    return (
        <AppLayout>
            <Head
                title={tab === 'bank' ? t('Bank matching') : t('Month closing')}
            />
            <Page title={t('Month closing')}>
                {'months' in data ? (
                    <Months
                        months={data.months}
                        check={check}
                        canClose={canClose}
                    />
                ) : data.view ? (
                    <Matching
                        key={data.view.statement.statement_id}
                        view={data.view}
                        accounts={data.accountOptions}
                        canMatch={canMatch}
                    />
                ) : (
                    <Statements
                        key={data.account}
                        data={data}
                        today={today}
                        canMatch={canMatch}
                    />
                )}
            </Page>
        </AppLayout>
    );
}
