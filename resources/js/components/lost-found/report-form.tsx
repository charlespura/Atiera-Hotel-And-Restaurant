import { useForm } from '@inertiajs/react';
import { Field, Panel, Select, StepForm } from '@/components/erp';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { base } from './types';
import type { ReportData } from './types';

/** Report a found item in three short steps: the item, where and when, then a photo and notes. */
export function ReportForm({
    data: lists,
    canManage,
}: {
    data: ReportData;
    canManage: boolean;
}) {
    const form = useForm<{
        category: string;
        description: string;
        found_area: string;
        room_id: string;
        outlet_id: string;
        found_place: string;
        found_at: string;
        found_by_employee_id: string;
        notes: string;
        photo: File | null;
    }>({
        category: '',
        description: '',
        found_area: lists.defaultArea,
        room_id: lists.defaultRoomId,
        outlet_id: '',
        found_place: '',
        found_at: lists.defaultFoundAt,
        found_by_employee_id: '',
        notes: '',
        photo: null,
    });
    const { data, setData, errors } = form;

    const what = (
        <>
            <Field label={t('Category')} error={errors.category}>
                <Select
                    required
                    value={data.category}
                    blank={t('Choose a category')}
                    options={lists.categories}
                    onChange={(event) =>
                        setData('category', event.target.value)
                    }
                />
            </Field>
            <Field label={t('Description')} error={errors.description}>
                <textarea
                    className="hr-input"
                    rows={3}
                    maxLength={500}
                    required
                    placeholder={t('Colour, brand, what is inside…')}
                    value={data.description}
                    onChange={(event) =>
                        setData('description', event.target.value)
                    }
                />
            </Field>
        </>
    );
    const where = (
        <>
            <Field label={t('Where found')} error={errors.found_area}>
                <Select
                    value={data.found_area}
                    options={lists.areas.map((area) => ({
                        value: area,
                        label: t(area),
                    }))}
                    onChange={(event) =>
                        setData('found_area', event.target.value)
                    }
                />
            </Field>
            {data.found_area === 'Room' && (
                <Field label={t('Room')} error={errors.room_id}>
                    <Select
                        required
                        value={data.room_id}
                        blank={t('Select room…')}
                        options={lists.rooms.map((room) => ({
                            value: room.room_id,
                            label: t('Room :value1', { value1: room.room_no }),
                        }))}
                        onChange={(event) =>
                            setData('room_id', event.target.value)
                        }
                    />
                </Field>
            )}
            {data.found_area === 'Restaurant' && (
                <Field label={t('Restaurant or bar')} error={errors.outlet_id}>
                    <Select
                        required
                        value={data.outlet_id}
                        blank={t('Select outlet…')}
                        options={lists.outlets.map((outlet) => ({
                            value: outlet.outlet_id,
                            label: outlet.name,
                        }))}
                        onChange={(event) =>
                            setData('outlet_id', event.target.value)
                        }
                    />
                </Field>
            )}
            {data.found_area === 'Other' && (
                <Field label={t('Exact place')} error={errors.found_place}>
                    <Input
                        required
                        maxLength={160}
                        placeholder={t('Lobby, pool, parking…')}
                        value={data.found_place}
                        onChange={(event) =>
                            setData('found_place', event.target.value)
                        }
                    />
                </Field>
            )}
            <Field label={t('When found')} error={errors.found_at}>
                <Input
                    type="datetime-local"
                    required
                    value={data.found_at}
                    onChange={(event) =>
                        setData('found_at', event.target.value)
                    }
                />
            </Field>
        </>
    );
    const more = (
        <>
            <Field label={t('Photo (optional, JPG/PNG)')} error={errors.photo}>
                <Input
                    type="file"
                    accept=".jpg,.jpeg,.png"
                    onChange={(event) =>
                        setData('photo', event.target.files?.[0] ?? null)
                    }
                />
            </Field>
            {canManage && (
                <Field
                    label={t('Found by (optional)')}
                    error={errors.found_by_employee_id}
                >
                    <EmployeePicker
                        placeholder={t('Me')}
                        options={lists.employees}
                        value={data.found_by_employee_id}
                        onChange={(id) => setData('found_by_employee_id', id)}
                    />
                </Field>
            )}
            <Field label={t('Notes (optional)')} error={errors.notes}>
                <Input
                    maxLength={500}
                    value={data.notes}
                    onChange={(event) => setData('notes', event.target.value)}
                />
            </Field>
            <p className="hr-muted">
                {t('Standard items are held for :count days.', {
                    count: lists.holdDays,
                })}
            </p>
        </>
    );
    return (
        <Panel title={t('Report a found item')} className="max-w-2xl">
            <StepForm
                label={t('Report a found item')}
                submitLabel={t('Log found item')}
                errors={errors}
                processing={form.processing}
                onFinish={() =>
                    form.post(`${base}/report`, { forceFormData: true })
                }
                steps={[
                    {
                        title: t('The item'),
                        fields: ['category', 'description'],
                        content: what,
                    },
                    {
                        title: t('Where and when'),
                        fields: [
                            'found_area',
                            'room_id',
                            'outlet_id',
                            'found_place',
                            'found_at',
                        ],
                        content: where,
                    },
                    { title: t('Photo and notes'), content: more },
                ]}
            />
        </Panel>
    );
}
