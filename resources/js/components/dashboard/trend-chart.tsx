import {
    Area,
    Bar,
    CartesianGrid,
    ComposedChart,
    Line,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { t } from '@/lib/i18n';
import { shortDay, weekDay } from './parts';
import type { Trend } from './types';

const axis = {
    tick: { fill: 'var(--muted)', fontSize: 11 },
    tickLine: false,
    axisLine: false,
};

/** Attendance per day. In its own file, so the chart library loads after the page and never before the work on it. */
export default function TrendChart({
    trend,
}: {
    trend: Record<string, Trend>;
}) {
    const days = Object.entries(trend).map(([date, row]) => ({
        date,
        expected: row.scheduled - row.leave,
        present: row.present,
        late: row.late,
        absent: row.absent,
    }));
    return (
        <ResponsiveContainer width="100%" height="100%">
            <ComposedChart
                data={days}
                title={t('Daily attendance')}
                accessibilityLayer
                margin={{ top: 8, right: 8, bottom: 0, left: 0 }}
                maxBarSize={14}
                barGap={1}
            >
                <CartesianGrid stroke="var(--border)" vertical={false} />
                <XAxis
                    dataKey="date"
                    tickFormatter={shortDay}
                    minTickGap={16}
                    {...axis}
                />
                <YAxis allowDecimals={false} width="auto" {...axis} />
                <Tooltip
                    labelFormatter={(date) =>
                        typeof date === 'string' ? weekDay(date) : ''
                    }
                    cursor={{ stroke: 'var(--border)' }}
                    contentStyle={{
                        backgroundColor: 'var(--surface)',
                        borderColor: 'var(--border)',
                        borderRadius: 8,
                        color: 'var(--text)',
                        fontSize: 12,
                    }}
                />
                <Area
                    dataKey="present"
                    name={t('Present')}
                    fill="var(--accent)"
                    fillOpacity={0.1}
                    stroke="var(--accent)"
                    strokeWidth={2}
                    isAnimationActive={false}
                />
                <Bar
                    dataKey="late"
                    name={t('Late')}
                    fill="var(--warning-text)"
                    isAnimationActive={false}
                />
                <Bar
                    dataKey="absent"
                    name={t('Absent')}
                    fill="var(--danger-text)"
                    isAnimationActive={false}
                />
                <Line
                    dataKey="expected"
                    name={t('Expected')}
                    stroke="var(--muted)"
                    strokeWidth={1.5}
                    strokeDasharray="5 4"
                    dot={false}
                    isAnimationActive={false}
                />
            </ComposedChart>
        </ResponsiveContainer>
    );
}
