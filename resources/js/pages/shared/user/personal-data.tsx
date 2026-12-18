import { useState } from 'react';
import { Download } from 'lucide-react';
import { Field, Panel, Select } from '@/components/erp';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dateTime } from '@/lib/format';
import { t } from '@/lib/i18n';

type Event = [string, string, string?];
export type PersonalDataProps = {
    today: string;
    dataSections: Record<string, string>;
    history: { changes: Event[]; activity: Event[] };
};

function History({ title, events }: { title: string; events: Event[] }) {
    return (
        <Panel title={title}>
            {events.length ? (
                <ul className="max-h-72 divide-y overflow-y-auto text-sm">
                    {events.map(([at, label, status], index) => (
                        <li
                            key={index}
                            className="flex items-center justify-between gap-3 py-2"
                        >
                            <div>
                                <p className="font-medium">{label}</p>
                                <time className="text-xs text-muted-foreground">
                                    {dateTime(at)}
                                </time>
                            </div>
                            {status && (
                                <span className="text-xs font-medium">
                                    {status}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {t('No recent activity')}
                </p>
            )}
        </Panel>
    );
}

export default function PersonalData({
    today,
    dataSections,
    history,
}: PersonalDataProps) {
    const [selected, setSelected] = useState(['personal']);
    const [from, setFrom] = useState(today.slice(0, 4) + '-01-01');
    const [to, setTo] = useState(today);
    const dated = selected.some(
        (key) => !['personal', 'employment'].includes(key),
    );

    return (
        <>
            <Panel title={t('Download my data')}>
                <form
                    data-identity="download your personal data"
                    action="/shared/user/profile/download"
                    method="get"
                    className="space-y-4"
                >
                    <fieldset className="grid gap-3 sm:grid-cols-2">
                        <legend className="mb-3 text-sm text-muted-foreground">
                            {t(
                                'Choose what to include in your protected file.',
                            )}
                        </legend>
                        {Object.entries(dataSections).map(([key, label]) => (
                            <label
                                key={key}
                                className="flex items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    name="sections[]"
                                    value={key}
                                    checked={selected.includes(key)}
                                    onChange={(e) =>
                                        setSelected(
                                            e.target.checked
                                                ? [...selected, key]
                                                : selected.filter(
                                                      (item) => item !== key,
                                                  ),
                                        )
                                    }
                                    className="size-4 accent-primary"
                                />
                                {t(label)}
                            </label>
                        ))}
                    </fieldset>
                    <div className="grid items-end gap-3 sm:grid-cols-3">
                        {dated && (
                            <>
                                <Field label={t('From')}>
                                    <Input
                                        name="from"
                                        type="date"
                                        required
                                        value={from}
                                        onChange={(e) =>
                                            setFrom(e.target.value)
                                        }
                                    />
                                </Field>
                                <Field label={t('To')}>
                                    <Input
                                        name="to"
                                        type="date"
                                        required
                                        min={from}
                                        value={to}
                                        onChange={(e) => setTo(e.target.value)}
                                    />
                                </Field>
                            </>
                        )}
                        <Field label={t('Format')}>
                            <Select
                                name="format"
                                options={[
                                    { value: 'pdf', label: 'PDF' },
                                    { value: 'xlsx', label: 'Excel' },
                                ]}
                            />
                        </Field>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button disabled={!selected.length} type="submit">
                            <Download aria-hidden />
                            {t('Download my data')}
                        </Button>
                        <p className="text-xs text-muted-foreground">
                            {t('You may be asked to confirm your password.')}
                        </p>
                    </div>
                </form>
            </Panel>
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <History
                    title={t('Profile change history')}
                    events={history.changes}
                />
                <History
                    title={t('Account activity and sign-ins')}
                    events={history.activity}
                />
            </div>
        </>
    );
}
