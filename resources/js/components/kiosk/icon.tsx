const icons = {
    food: (
        <>
            <path d="M7 2v8a3 3 0 0 0 6 0V2M10 2v20M17 2c-1.7 1.3-3 3.7-3 7s1.3 4 3 4v9" />
        </>
    ),
    bed: (
        <>
            <path d="M3 18V6M3 13h18v5M21 18v-3a4 4 0 0 0-4-4h-6v2" />
            <circle cx="7.5" cy="10.5" r="2" />
        </>
    ),
    spark: (
        <>
            <path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z" />
        </>
    ),
    back: (
        <>
            <path d="M15 18l-6-6 6-6" />
        </>
    ),
    plus: (
        <>
            <path d="M12 5v14M5 12h14" />
        </>
    ),
    check: (
        <>
            <path d="M5 12.5l4.5 4.5L19 7.5" />
        </>
    ),
    mic: (
        <>
            <rect x="9" y="3" width="6" height="11" rx="3" />
            <path d="M5 11a7 7 0 0 0 14 0M12 18v3" />
        </>
    ),
    send: (
        <>
            <path d="M4 12l16-8-6 16-2.5-6.5z" />
        </>
    ),
    speaker: (
        <>
            <path d="M4 9v6h4l5 4V5L8 9zM16.5 8.5a5 5 0 0 1 0 7" />
        </>
    ),
    x: (
        <>
            <path d="M6 6l12 12M18 6L6 18" />
        </>
    ),
    info: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v6M12 7.5v.5" />
        </>
    ),
    bag: (
        <>
            <path d="M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2" />
        </>
    ),
    plate: (
        <>
            <circle cx="12" cy="12" r="8" />
            <circle cx="12" cy="12" r="4" />
        </>
    ),
};
export function Icon({ name }: { name: keyof typeof icons }) {
    return (
        <svg className="k-icon" viewBox="0 0 24 24" aria-hidden="true">
            {icons[name]}
        </svg>
    );
}
