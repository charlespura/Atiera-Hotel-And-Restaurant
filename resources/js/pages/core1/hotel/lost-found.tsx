import { Head } from '@inertiajs/react';
import { Page } from '@/components/erp';
import { InquiryDetail, InquiryList } from '@/components/lost-found/inquiries';
import { ItemDetail } from '@/components/lost-found/item-detail';
import { ItemList } from '@/components/lost-found/item-list';
import { ReportForm } from '@/components/lost-found/report-form';
import type {
    InquiriesData,
    ItemsData,
    ReportData,
    Rights,
    ViewInquiry,
    ViewItem,
} from '@/components/lost-found/types';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';

type Props = Rights & {
    tabs: Record<string, string>;
    tab: string;
    viewItem: ViewItem | null;
    viewInquiry: ViewInquiry | null;
    data: ReportData | InquiriesData | ItemsData | Record<string, never>;
};

/** A list, one item or inquiry, or the report form; the tabs are in the frame's tab row. */
export default function LostFound({
    tabs,
    tab,
    viewItem,
    viewInquiry,
    data,
    ...rights
}: Props) {
    // "Found items (5)": the number is for the tab row only.
    const title = t((tabs[tab] ?? 'Lost & Found').replace(/ \(\d+\)$/, ''));
    return (
        <AppLayout>
            <Head title={t('Lost & Found | :value1', { value1: title })} />
            <Page title={t('Lost & Found')}>
                {viewItem ? (
                    <ItemDetail
                        key={viewItem.item.item_id}
                        view={viewItem}
                        rights={rights}
                    />
                ) : viewInquiry ? (
                    <InquiryDetail
                        key={viewInquiry.inquiry.inquiry_id}
                        view={viewInquiry}
                    />
                ) : tab === 'report' ? (
                    <ReportForm
                        data={data as ReportData}
                        canManage={rights.canManage}
                    />
                ) : tab === 'inquiries' ? (
                    <InquiryList data={data as InquiriesData} />
                ) : (
                    <ItemList
                        key={tab}
                        title={title}
                        data={{ rows: [], ...data } as ItemsData}
                    />
                )}
            </Page>
        </AppLayout>
    );
}
