import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head } from "@inertiajs/react";
import type { ReactNode } from "react";
import { FlashMessage } from "@/components/erp";
import AppLayout from "@/layouts/app-layout";
import { TicketTable } from "./ticket-list";
import type { TicketRow } from "./ticket-list";

export default function Queue({ tickets }: { tickets: TicketRow[] }) {
    return (
        <>
            <Head title={translate("Helpdesk queue")} />
            <div className="space-y-4">
                <PageTitle title={translate("Helpdesk queue")} fallback />
                <FlashMessage />
                <TicketTable tickets={tickets} showPeople />
            </div>
        </>
    );
}

Queue.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
