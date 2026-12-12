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
            <Head title="My helpdesk requests" />
            <main className="space-y-4 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-2xl font-semibold">
                        My helpdesk requests
                    </h1>
                    <Button asChild>
                        <Link href="/shared/helpdesk/new">New request</Link>
                    </Button>
                </header>
                <FlashMessage />
                <TicketTable tickets={tickets} showPeople={false} />
            </main>
        </>
    );
}

MyTickets.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
