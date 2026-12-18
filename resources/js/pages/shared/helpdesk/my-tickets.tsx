import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link } from "@inertiajs/react";
import type { ReactNode } from "react";
import { FlashMessage } from "@/components/erp";
import { Button } from "@/components/ui/button";
import AppLayout from "@/layouts/app-layout";
import { TicketTable } from "./ticket-list";
import type { TicketRow } from "./ticket-list";

export default function MyTickets({ tickets }: { tickets: TicketRow[] }) {
    return (
        <>
            <Head title={translate("My helpdesk requests")} />
            <div className="space-y-4">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <PageTitle title={translate("My helpdesk requests")} fallback />
                    <Button asChild>
                        <Link href="/shared/helpdesk/new">{translate("New request")}</Link>
                    </Button>
                </header>
                <FlashMessage />
                <TicketTable tickets={tickets} showPeople={false} />
            </div>
        </>
    );
}

MyTickets.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
