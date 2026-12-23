import { useEffect, useRef, useState } from 'react';

export type ServerSearch = {
    /** What the server searched for. */
    value: string;
    /** What can be typed: "Reference, guest name or email". */
    label: string;
    onSearch: (text: string) => void;
};

/** The search box of a server-paged table: it asks the server a moment after the last key. */
export function ServerSearchBox({ value, label, onSearch }: ServerSearch) {
    const [text, setText] = useState(value);
    const search = useRef(onSearch);
    useEffect(() => {
        search.current = onSearch;
    });
    useEffect(() => {
        const wanted = text.trim();
        if (wanted === value) {
            return;
        }
        const timer = window.setTimeout(() => search.current(wanted), 350);
        return () => window.clearTimeout(timer);
    }, [text, value]);
    return (
        <input
            type="search"
            className="dt-input"
            aria-label={label}
            placeholder={label}
            maxLength={80}
            value={text}
            onChange={(event) => setText(event.target.value)}
        />
    );
}
