import { Head } from "@inertiajs/react";
import type { ReactNode } from "react";
import { FlashMessage } from "@/components/erp";
import AppLayout from "@/layouts/app-layout";
import { TicketTable } from "./ticket-list";
import type { TicketRow } from "./ticket-list";

export default function Queue({ tickets }: { tickets: TicketRow[] }) {
    return (
        <>
            <Head title="Helpdesk queue" />
            <main className="space-y-4 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">Helpdesk queue</h1>
                <FlashMessage />
                <TicketTable tickets={tickets} showPeople />
            </main>
        </>
    );
}

Queue.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
