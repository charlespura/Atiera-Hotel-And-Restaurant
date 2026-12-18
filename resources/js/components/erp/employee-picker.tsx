import { t as translate } from '@/lib/i18n';
import { X } from 'lucide-react';
import {
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { CSSProperties, KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';

export type PickerOption = { value: string; label: string };

export const PICKER_LIMIT = 50;

/** Lower-case and strip accents so "jose" finds "José". */
export function normalizeLabel(text: string): string {
    return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

/** Every typed word must appear somewhere in the label (name, code or department). Returns at most `limit` rows plus the total. */
export function matchOptions(
    options: PickerOption[],
    query: string,
    limit: number = PICKER_LIMIT,
): { rows: PickerOption[]; total: number } {
    const words = normalizeLabel(query).split(/\s+/).filter(Boolean);
    const hits =
        words.length === 0
            ? options
            : options.filter((option) => {
                  const haystack = normalizeLabel(option.label);

                  return words.every((word) => haystack.includes(word));
              });

    return { rows: hits.slice(0, limit), total: hits.length };
}

/** The id => label map the controllers send, as a list. */
export function optionsFromMap(
    map:
        | Record<string, string>
        | Array<string | PickerOption>
        | undefined
        | null,
): PickerOption[] {
    if (Array.isArray(map)) {
        return map.map((option) =>
            typeof option === 'string'
                ? { value: option, label: option }
                : { value: option.value, label: option.label || option.value },
        );
    }

    return Object.entries(map ?? {}).map(([value, label]) => ({
        value,
        label: label || value,
    }));
}

type Props = {
    name?: string;
    /** Controlled value; leave it out and pass defaultValue for a plain form field. */
    value?: string;
    defaultValue?: string;
    onChange?: (id: string) => void;
    options: Record<string, string> | Array<string | PickerOption>;
    /** Pinned at the top, for example Myself. */
    extraOptions?: PickerOption[];
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
    className?: string;
};

/** Type-to-search employee picker; a hidden input keeps plain GET/POST forms and Inertia useForm working. */
export function EmployeePicker({
    name,
    value: controlled,
    defaultValue = '',
    onChange,
    options,
    extraOptions = [],
    placeholder = 'Select employee…',
    required = false,
    disabled = false,
    className,
}: Props) {
    const uid = useId();
    const input = useRef<HTMLInputElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [own, setOwn] = useState(defaultValue);
    const value = controlled ?? own;
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const [box, setBox] = useState<CSSProperties>({});

    const all = useMemo(
        () => [...extraOptions, ...optionsFromMap(options)],
        [options, extraOptions],
    );
    const selected = all.find((option) => option.value === value);
    const { rows, total } = useMemo(
        () => matchOptions(all, query),
        [all, query],
    );

    const place = () => {
        const rect = input.current?.getBoundingClientRect();
        if (rect) {
            const below = window.innerHeight - rect.bottom;
            const up = below < 220 && rect.top > below;
            setBox({
                position: 'fixed',
                left: rect.left,
                width: rect.width,
                zIndex: 10050,
                ...(up
                    ? { bottom: window.innerHeight - rect.top + 4 }
                    : { top: rect.bottom + 4 }),
            });
        }
    };

    // Position before the browser paints, so the list never flashes at the bottom of the page.
    useLayoutEffect(() => {
        if (open) {
            place();
        }
    }, [open]);

    useEffect(() => {
        if (!open) {
            return;
        }
        const close = (event: MouseEvent) => {
            const target = event.target as Node;
            if (
                !input.current?.contains(target) &&
                !panel.current?.contains(target)
            ) {
                setOpen(false);
                setQuery('');
            }
        };
        document.addEventListener('mousedown', close);
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);

        return () => {
            document.removeEventListener('mousedown', close);
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [open]);

    useEffect(() => setActive(0), [query]);
    useEffect(() => {
        // Scroll only the list, never the page (scrollIntoView moved the whole page).
        const list = panel.current;
        const item = document.getElementById(`${uid}-${active}`);
        if (!open || !list || !item) {
            return;
        }
        if (item.offsetTop < list.scrollTop) {
            list.scrollTop = item.offsetTop;
        } else if (
            item.offsetTop + item.offsetHeight >
            list.scrollTop + list.clientHeight
        ) {
            list.scrollTop =
                item.offsetTop + item.offsetHeight - list.clientHeight;
        }
    }, [active, open, uid]);

    const change = (id: string) => {
        setOwn(id);
        onChange?.(id);
    };
    const pick = (id: string) => {
        change(id);
        setOpen(false);
        setQuery('');
    };

    const onKey = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(true);
            setActive((current) =>
                Math.max(
                    0,
                    Math.min(
                        rows.length - 1,
                        current + (event.key === 'ArrowDown' ? 1 : -1),
                    ),
                ),
            );
        } else if (event.key === 'Enter' && open) {
            event.preventDefault();
            if (rows[active]) {
                pick(rows[active].value);
            }
        } else if (event.key === 'Tab' && open) {
            // Let focus move on to the next field, just close the list.
            setOpen(false);
            setQuery('');
        } else if (event.key === 'Escape' && open) {
            event.preventDefault();
            event.stopPropagation();
            setOpen(false);
            setQuery('');
        }
    };

    return (
        <div className={`relative ${className ?? ''}`}>
            <input
                ref={input}
                className="hr-input w-full pr-8"
                role="combobox"
                aria-expanded={open}
                aria-controls={`${uid}-list`}
                aria-autocomplete="list"
                aria-activedescendant={
                    open && rows[active] ? `${uid}-${active}` : undefined
                }
                autoComplete="off"
                disabled={disabled}
                placeholder={selected ? selected.label : placeholder}
                value={open ? query : (selected?.label ?? '')}
                onFocus={() => setOpen(true)}
                onClick={() => setOpen(true)}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setOpen(true);
                }}
                onKeyDown={onKey}
                // Native "required" can't see the hidden value, so mirror it on the visible field.
                required={required && value === ''}
            />
            {name && <input type="hidden" name={name} value={value} />}
            {value !== '' && !disabled && (
                <button
                    type="button"
                    aria-label={translate("Clear")}
                    className="absolute top-1/2 right-2 -translate-y-1/2 opacity-60 hover:opacity-100"
                    onClick={() => {
                        change('');
                        input.current?.focus();
                    }}
                >
                    <X size={14} />
                </button>
            )}
            {open &&
                createPortal(
                    <div
                        ref={panel}
                        id={`${uid}-list`}
                        role="listbox"
                        style={
                            box.position
                                ? box
                                : { position: 'fixed', visibility: 'hidden' }
                        }
                        className="max-h-72 overflow-auto rounded-md border bg-white text-sm shadow-lg dark:bg-neutral-900"
                        data-employee-picker-panel
                    >
                        {rows.length === 0 && (
                            <div className="px-3 py-2 opacity-60">
                                {translate("No employee matches.")}</div>
                        )}
                        {rows.map((row, index) => (
                            <div
                                key={row.value}
                                id={`${uid}-${index}`}
                                role="option"
                                aria-selected={row.value === value}
                                className={`cursor-pointer px-3 py-2 ${index === active ? 'bg-black/10 dark:bg-white/15' : ''} ${row.value === value ? 'font-semibold' : ''}`}
                                onMouseEnter={() => setActive(index)}
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                    pick(row.value);
                                }}
                            >
                                {row.label}
                            </div>
                        ))}
                        {total > rows.length && (
                            <div className="border-t px-3 py-2 text-xs opacity-60">
                                {translate("Showing")} {rows.length}  {translate("of")} {total}, keep typing to
                                narrow
                            </div>
                        )}
                    </div>,
                    document.body,
                )}
        </div>
    );
}
