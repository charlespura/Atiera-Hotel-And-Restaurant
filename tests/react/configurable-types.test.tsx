import { renderToStaticMarkup } from "react-dom/server";
import { expect, test, vi } from "vitest";
import ConfigurableTypes from "@/pages/shared/settings/configurable-types";

vi.mock("@/layouts/app-layout", () => ({ default: () => null }));
vi.mock("@inertiajs/react", () => ({
    Head: () => null,
    Link: "a",
    router: {},
    usePage: () => ({ props: {} }),
}));

function renderGroup(group: string) {
    return renderToStaticMarkup(
        <ConfigurableTypes
            group={group}
            groups={{ [group]: "Available types" }}
            spec={{
                label: "Available types",
                description: false,
                behaviors: null,
                inactiveBehaviors: [],
                maxLength: 100,
            }}
            types={[]}
            related={[{ href: "/hr3/shifts", label: "Shifts" }]}
        />,
    );
}

test("shows only authorized groups and keeps HR3 links out of Financials", () => {
    const html = renderGroup("customer_type");
    expect(html).toContain("FIN · Financials");
    expect(html).not.toContain("HR3");
    expect(html).not.toContain("Shifts");
    expect(html).toContain("Filter by status");
});

test("HR3 groups expose related editors in collapsed details", () => {
    for (const group of ["shift_request_type", "claim_event_type"]) {
        const html = renderGroup(group);
        expect(html).toContain("Related HR3 settings");
        expect(html).toContain("Shifts");
        expect(html).not.toContain("<details open");
    }
});

test("unmapped types remain reachable under General", () => {
    expect(renderGroup("new_group")).toContain(
        'href="/shared/settings/configurable-types?group=new_group"',
    );
});
