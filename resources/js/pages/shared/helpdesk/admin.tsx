import { t as translate } from '@/lib/i18n';
import { PageTitle } from '@/components/shell/page-title';
import { Head, useForm } from "@inertiajs/react";
import type { FormEvent, ReactNode } from "react";
import {
    DataTable,
    Field,
    FlashMessage,
    Panel,
    Select,
    StatusBadge,
} from "@/components/erp";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";

type Category = {
    category_id: string;
    department_id: string;
    department_name: string;
    name: string;
    is_active: number | string;
};
type Props = {
    departments: { department_id: string; name: string }[];
    categories: Category[];
    rules: Record<string, { response_hours: number; resolve_hours: number }>;
    priorities: string[];
};

function CategoryForm({
    departments,
    category,
}: {
    departments: Props["departments"];
    category?: Category;
}) {
    const form = useForm({
        action: "category",
        category_id: category?.category_id ?? "",
        department_id: category?.department_id ?? "",
        name: category?.name ?? "",
        is_active: category ? (Number(category.is_active) ? "1" : "") : "1",
    });
    function submit(event: FormEvent) {
        event.preventDefault();
        form.post("/shared/helpdesk/admin", {
            preserveScroll: true,
            onSuccess: () => !category && form.reset(),
        });
    }
    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            <Select
                aria-label={translate("Department")}
                required
                blank={translate("Department")}
                options={departments.map((d) => ({
                    value: d.department_id,
                    label: d.name,
                }))}
                value={form.data.department_id}
                onChange={(e) => form.setData("department_id", e.target.value)}
                className="h-9 w-48 rounded-md border bg-background px-3 text-sm"
            />
            <Input
                aria-label={translate("Category name")}
                required
                maxLength={100}
                className="w-48"
                value={form.data.name}
                onChange={(e) => form.setData("name", e.target.value)}
            />
            <label className="flex items-center gap-1 text-sm">
                <input
                    type="checkbox"
                    checked={form.data.is_active === "1"}
                    onChange={(e) =>
                        form.setData("is_active", e.target.checked ? "1" : "")
                    }
                />{" "}
                {translate("Active")}</label>
            <Button size="sm" disabled={form.processing}>
                {category ? translate("Save") : translate("Add category")}
            </Button>
        </form>
    );
}

function SlaForm({
    priority,
    rule,
}: {
    priority: string;
    rule?: { response_hours: number; resolve_hours: number };
}) {
    const form = useForm({
        action: "sla",
        priority,
        response_hours: String(rule?.response_hours ?? ""),
        resolve_hours: String(rule?.resolve_hours ?? ""),
    });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post("/shared/helpdesk/admin", { preserveScroll: true });
            }}
            className="flex flex-wrap items-end gap-2"
        >
            <strong className="w-20 text-sm">{priority}</strong>
            <Field label={translate("Response (hours)")}>
                <Input
                    type="number"
                    min={1}
                    max={720}
                    required
                    className="w-28"
                    value={form.data.response_hours}
                    onChange={(e) =>
                        form.setData("response_hours", e.target.value)
                    }
                />
            </Field>
            <Field label={translate("Resolution (hours)")}>
                <Input
                    type="number"
                    min={1}
                    max={2160}
                    required
                    className="w-28"
                    value={form.data.resolve_hours}
                    onChange={(e) =>
                        form.setData("resolve_hours", e.target.value)
                    }
                />
            </Field>
            <Button size="sm" variant="secondary" disabled={form.processing}>
                {translate("Save")}</Button>
        </form>
    );
}

export default function HelpdeskAdmin(props: Props) {
    return (
        <>
            <Head title={translate("Helpdesk settings")} />
            <div className="space-y-4">
                <PageTitle title={translate("Helpdesk settings")} fallback />
                <FlashMessage />
                <Panel title={translate("Target times (SLA)")}>
                    <div className="space-y-3">
                        {props.priorities.map((p) => (
                            <SlaForm
                                key={p}
                                priority={p}
                                rule={props.rules[p]}
                            />
                        ))}
                    </div>
                </Panel>
                <Panel title={translate("Categories")}>
                    <CategoryForm departments={props.departments} />
                    <DataTable
                        label={translate("Categories")}
                        rows={props.categories}
                        rowKey={(c) => c.category_id}
                        empty={translate("No categories.")}
                        columns={[
                            {
                                label: translate("Category"),
                                cell: (c) => (
                                    <CategoryForm
                                        departments={props.departments}
                                        category={c}
                                    />
                                ),
                            },
                            {
                                label: translate("Status"),
                                cell: (c) => (
                                    <StatusBadge
                                        status={
                                            Number(c.is_active)
                                                ? "Active"
                                                : "Inactive"
                                        }
                                    />
                                ),
                            },
                        ]}
                    />
                </Panel>
            </div>
        </>
    );
}

HelpdeskAdmin.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
