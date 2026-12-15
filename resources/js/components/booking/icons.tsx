const paths = {
    flame: (
        <path d="M12 2c1 3.5-1.5 5-1.5 8a3 3 0 0 0 6 0c0-1-.4-2-1-2.8C19 9 20 12 20 14a8 8 0 0 1-16 0c0-4.5 4-7 8-12z" />
    ),
    clock: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
        </>
    ),
    guests: (
        <>
            <circle cx="9" cy="8" r="3.5" />
            <path d="M2.5 20a6.5 6.5 0 0 1 13 0" />
            <path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6" />
        </>
    ),
    pin: (
        <>
            <path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z" />
            <circle cx="12" cy="10" r="2.5" />
        </>
    ),
    phone: (
        <path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z" />
    ),
    key: (
        <>
            <circle cx="8" cy="15" r="4" />
            <path d="M11 12l9-9M17 6l3 3M14 9l2 2" />
        </>
    ),
} as const;

/** The guest website's small line icons. */
export default function Icon({ name }: { name: keyof typeof paths }) {
    return (
        <svg className="i" viewBox="0 0 24 24" aria-hidden="true">
            {paths[name]}
        </svg>
    );
}
