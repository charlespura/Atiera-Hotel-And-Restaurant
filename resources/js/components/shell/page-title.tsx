import { createContext, useContext, useEffect, useState } from 'react';
import type { ReactNode } from 'react';

/*
 * The heading in main's title row. Shell.php gives it for every page main had ("Module | Tab"). A page that shows one
 * record ("Trips | TR-0012") or that main never had renders <PageTitle title="…" /> to name its own heading, like a
 * page on main that passed its own "Module | Section" to hr_shell_open().
 */
type Setter = (title: string | null) => void;

const TitleContext = createContext<Setter | null>(null);

export function PageTitleProvider({
    children,
    onChange,
}: {
    children: ReactNode;
    onChange: Setter;
}) {
    return (
        <TitleContext.Provider value={onChange}>
            {children}
        </TitleContext.Provider>
    );
}

export function PageTitle({ title }: { title: string }) {
    const set = useContext(TitleContext);
    useEffect(() => {
        set?.(title);

        return () => set?.(null);
    }, [set, title]);

    return null;
}

/** The page's own heading, if it set one; cleared on the next page. */
export function usePageTitleState() {
    return useState<string | null>(null);
}

/** Closes a menu on a click outside it or on Escape. */
export function useDismiss(
    ref: React.RefObject<HTMLElement | null>,
    open: boolean,
    close: () => void,
) {
    useEffect(() => {
        if (!open) {
            return;
        }
        const onPointer = (event: PointerEvent) => {
            if (ref.current && !ref.current.contains(event.target as Node)) {
                close();
            }
        };
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                close();
            }
        };
        document.addEventListener('pointerdown', onPointer);
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('pointerdown', onPointer);
            document.removeEventListener('keydown', onKey);
        };
    }, [ref, open, close]);
}
