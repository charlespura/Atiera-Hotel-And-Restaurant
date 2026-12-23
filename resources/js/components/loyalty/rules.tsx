import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, Panel } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { t as translate, tk } from '@/lib/i18n';
import { base } from './types';
import type { RulesData } from './types';

const RULES: { title: string; fields: [string, string][] }[] = [
    {
        title: tk('Earning points'),
        fields: [
            ['loyalty_pesos_per_point', tk('Pesos paid for one point')],
            ['loyalty_birthday_points', tk('Birthday points (0: none)')],
        ],
    },
    {
        title: tk('Using points'),
        fields: [
            ['loyalty_point_value', tk('Pesos one point takes off')],
            ['loyalty_min_redeem', tk('Fewest points at a time')],
            ['loyalty_max_bill_percent', tk('Largest part of a bill (%)')],
        ],
    },
    {
        title: tk('Expiry'),
        fields: [
            [
                'loyalty_expiry_months',
                tk('Months without activity before points expire (0: never)'),
            ],
            [
                'loyalty_expiry_warning_days',
                tk('Days before expiry the guest is emailed'),
            ],
        ],
    },
    {
        title: tk('Levels'),
        fields: [
            ['loyalty_silver_spend', tk('Silver: pesos spent in 12 months')],
            ['loyalty_silver_bonus_percent', tk('Silver: extra points (%)')],
            ['loyalty_gold_spend', tk('Gold: pesos spent in 12 months')],
            ['loyalty_gold_bonus_percent', tk('Gold: extra points (%)')],
        ],
    },
];

export function Rules({ data }: { data: RulesData }) {
    const form = useForm<Record<string, string | boolean>>({
        ...Object.fromEntries(
            Object.keys(data.limits).map((key) => [
                key,
                String(data.rules[key]),
            ]),
        ),
        loyalty_enabled: Boolean(data.rules.loyalty_enabled),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/rules`, { preserveScroll: true });
    };
    return (
        <Panel title={translate('Loyalty rules')}>
            <form className="space-y-6" onSubmit={submit}>
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1"
                        checked={Boolean(form.data.loyalty_enabled)}
                        onChange={(event) =>
                            form.setData(
                                'loyalty_enabled',
                                event.target.checked,
                            )
                        }
                    />
                    <span>
                        {translate(
                            'The program is on. Untick to pause it: nobody earns, uses or loses points, and balances are kept.',
                        )}
                    </span>
                </label>
                {RULES.map((group) => (
                    <fieldset key={group.title} className="space-y-3">
                        <legend className="font-semibold">
                            {translate(group.title)}
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {group.fields.map(([key, label]) => (
                                <Field key={key} label={translate(label)}>
                                    <Input
                                        required
                                        type="number"
                                        min={data.limits[key].min}
                                        max={data.limits[key].max}
                                        step={data.limits[key].whole ? 1 : 0.01}
                                        value={String(form.data[key])}
                                        onChange={(event) =>
                                            form.setData(
                                                key,
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            ))}
                        </div>
                    </fieldset>
                ))}
                <p className="hr-muted">
                    {translate(
                        'New rules apply from the next bill. Points already given stay, and a new point value also applies to them.',
                    )}
                </p>
                <button
                    type="submit"
                    className="ui-button ui-button-primary"
                    disabled={form.processing}
                >
                    {translate('Save')}
                </button>
            </form>
        </Panel>
    );
}
