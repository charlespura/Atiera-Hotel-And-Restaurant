import { useState, type ReactNode } from 'react';

const nextDay = (value: string) => {
    const d = new Date(value + 'T00:00:00');
    d.setDate(d.getDate() + 1);
    return [
        d.getFullYear(),
        String(d.getMonth() + 1).padStart(2, '0'),
        String(d.getDate()).padStart(2, '0'),
    ].join('-');
};

/** Arrival and departure inputs; the departure is always after the arrival (legacy site.js [data-arrival]). */
export default function DatePair({
    arrival,
    departure,
    arrivalMin,
    departureMin,
    wrap,
}: {
    arrival: string;
    departure: string;
    arrivalMin: string;
    departureMin?: string;
    wrap: (label: string, input: ReactNode) => ReactNode;
}) {
    const [from, setFrom] = useState(arrival);
    const [to, setTo] = useState(departure);
    return (
        <>
            {wrap(
                'Arrival',
                <input
                    type="date"
                    name="arrival"
                    required
                    min={arrivalMin}
                    value={from}
                    onChange={(event) => {
                        setFrom(event.target.value);
                        if (event.target.value) {
                            const least = nextDay(event.target.value);
                            if (!to || to < least) setTo(least);
                        }
                    }}
                />,
            )}
            {wrap(
                'Departure',
                <input
                    type="date"
                    name="departure"
                    required
                    min={from ? nextDay(from) : departureMin}
                    value={to}
                    onChange={(event) => setTo(event.target.value)}
                />,
            )}
        </>
    );
}
