import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    Field,
    FlashMessage,
    linkClass,
    Panel,
    Select,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Props = {
    departments: { department_id: string; name: string }[];
    categories: { category_id: string; department_id: string; name: string }[];
    rooms: { room_id: string; room_no: string; housekeeping_status: string }[];
    priorities: string[];
    canMarkRoom: boolean;
    form: {
        lost_item_id: string;
        title: string;
        description: string;
        location: string;
    };
};

export default function NewTicket(props: Props) {
    const form = useForm<{
        lost_item_id: string;
        department_id: string;
        category_id: string;
        priority: string;
        title: string;
        description: string;
        location: string;
        estimated_cost: string;
        room_id: string;
        mark_room_out_of_order: string;
        photo: File | null;
    }>({
        ...props.form,
        department_id: "",
        category_id: "",
        priority: "Normal",
        estimated_cost: "",
        room_id: "",
        mark_room_out_of_order: "",
        photo: null,
    });
    const categories = props.categories.filter(
        (c) => c.department_id === form.data.department_id,
    );
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/shared/helpdesk/new", { forceFormData: true });
    }
    return (
        <>
            <Head title={translate("New helpdesk request")} />
            <div className="space-y-4">
                <p>
                    <Link
                        className={linkClass}
                        href="/shared/helpdesk/my-tickets"
                    >
                        {translate("← My requests")}</Link>
                </p>
                <PageTitle title={translate("New helpdesk request")} fallback />
                <FlashMessage />
                <Panel className="max-w-3xl">
                    <form onSubmit={submit} className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Field label={translate("Send to")}>
                                <Select
                                    required
                                    blank={translate("Choose a department")}
                                    options={props.departments.map((d) => ({
                                        value: d.department_id,
                                        label: d.name,
                                    }))}
                                    value={form.data.department_id}
                                    onChange={(e) =>
                                        form.setData((d) => ({
                                            ...d,
                                            department_id: e.target.value,
                                            category_id: "",
                                        }))
                                    }
                                />
                            </Field>
                            <Field label={translate("Category")}>
                                <Select
                                    required
                                    blank={translate("Choose a category")}
                                    options={categories.map((c) => ({
                                        value: c.category_id,
                                        label: c.name,
                                    }))}
                                    value={form.data.category_id}
                                    onChange={(e) =>
                                        form.setData(
                                            "category_id",
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field label={translate("Priority")}>
                                <Select
                                    required
                                    options={props.priorities}
                                    value={form.data.priority}
                                    onChange={(e) =>
                                        form.setData("priority", e.target.value)
                                    }
                                />
                            </Field>
                        </div>
                        <Field label={translate("Title")}>
                            <Input
                                required
                                maxLength={200}
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData("title", e.target.value)
                                }
                            />
                        </Field>
                        <Field label={translate("Description")}>
                            <textarea
                                className="hr-input min-h-28 w-full"
                                required
                                maxLength={12000}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData("description", e.target.value)
                                }
                            />
                        </Field>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <Field label={translate("Location (optional)")}>
                                <Input
                                    maxLength={160}
                                    value={form.data.location}
                                    onChange={(e) =>
                                        form.setData("location", e.target.value)
                                    }
                                />
                            </Field>
                            <Field label={translate("Hotel room (optional)")}>
                                <Select
                                    blank={translate("No room")}
                                    options={props.rooms.map((r) => ({
                                        value: r.room_id,
                                        label: `${r.room_no} · ${r.housekeeping_status}`,
                                    }))}
                                    value={form.data.room_id}
                                    onChange={(e) =>
                                        form.setData("room_id", e.target.value)
                                    }
                                />
                            </Field>
                            <Field label={translate("Estimated cost (optional)")}>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min={0}
                                    value={form.data.estimated_cost}
                                    onChange={(e) =>
                                        form.setData(
                                            "estimated_cost",
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        {props.canMarkRoom && form.data.room_id && (
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={
                                        form.data.mark_room_out_of_order === "1"
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            "mark_room_out_of_order",
                                            e.target.checked ? "1" : "",
                                        )
                                    }
                                />
                                {translate("Mark the room Out of Order while this request is open")}</label>
                        )}
                        <Field label={translate("Photo (optional, JPG or PNG up to 5 MB)")}>
                            <Input
                                type="file"
                                accept="image/jpeg,image/png"
                                onChange={(e) =>
                                    form.setData(
                                        "photo",
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </Field>
                        <Button disabled={form.processing}>{translate("Send request")}</Button>
                    </form>
                </Panel>
            </div>
        </>
    );
}

NewTicket.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
