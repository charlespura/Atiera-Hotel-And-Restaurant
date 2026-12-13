import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useState,
} from 'react';
import type { ReactNode } from 'react';

/*
 * The heading in main's title row. Shell.php gives it for every page main had ("Module | Tab"). A page that shows one
 * record ("Trips | TR-0012") or that main never had renders <PageTitle title="…" /> to name its own heading, like a
 * page on main that passed its own "Module | Section" to hr_shell_open().
 */
type Setter = (title: string | null, fallback: boolean) => void;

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

/** `fallback`: only when main's list (Shell.php) has no heading for this page. */
export function PageTitle({
    title,
    fallback = false,
}: {
    title: string;
    fallback?: boolean;
}) {
    const set = useContext(TitleContext);
    useEffect(() => {
        set?.(title, fallback);

        return () => set?.(null, fallback);
    }, [set, title, fallback]);

    return null;
}

/** The page's own heading and its fallback heading, if it set them; cleared on the next page. */
export function usePageTitleState() {
    const [own, setOwn] = useState<string | null>(null);
    const [fallback, setFallback] = useState<string | null>(null);
    const set: Setter = useCallback((title, isFallback) => {
        (isFallback ? setFallback : setOwn)(title);
    }, []);

    return { own, fallback, set };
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
