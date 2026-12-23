import { useForm } from '@inertiajs/react';
import {
    EmptyState,
    Field,
    FormModal,
    ModalFooter,
    Notice,
    Select,
} from '@/components/erp';
import { Choices } from '@/components/erp/choices';
import { Input } from '@/components/ui/input';
import { dateRange } from '@/lib/format';
import { t, tc, tk } from '@/lib/i18n';
import { base } from './types';
import type { Room, Stay } from './types';

const IDS = [
    tk('Passport'),
    tk("Driver's license"),
    tk('UMID'),
    tk('PhilSys ID'),
    tk('Other'),
];
const TILES = 12;

/** Give the guest a room and check them in. The room set on the booking, or the first clean one, is chosen already. */
export function CheckInWindow({
    stay,
    rooms,
    onClose,
}: {
    stay: Stay;
    rooms: Room[];
    onClose: () => void;
}) {
    const form = useForm({
        room_id: rooms[0]?.room_id ?? '',
        id_type: '',
        id_number: '',
        nationality: '',
        address: '',
    });
    const { data, setData, errors } = form;
    const chosen = rooms.find((room) => room.room_id === data.room_id);
    const notReady =
        stay.room_id !== null &&
        !rooms.some((room) => room.room_id === stay.room_id);
    const options = rooms.map((room) => ({
        value: room.room_id,
        label: t('Room :value1', { value1: room.room_no }),
        sub: t(room.housekeeping_status, undefined, 'status'),
    }));
    return (
        <FormModal
            title={t('Check in :guest', { guest: stay.guest_name })}
            onClose={onClose}
        >
            <form
                className="hr-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`${base}/${stay.reservation_id}/checkin`);
                }}
            >
                <p className="hr-muted">
                    {[
                        stay.type_name,
                        dateRange(stay.arrival, stay.departure),
                        tc(
                            ':count guest|:count guests',
                            Number(stay.adults) + Number(stay.children),
                        ),
                    ].join(' · ')}
                </p>
                {stay.special_requests && (
                    <Notice tone="info">
                        {t('Requests:')} {stay.special_requests}
                    </Notice>
                )}
                {notReady && (
                    <Notice>
                        {t(
                            'Room :room is on this booking, but it is not clean and free yet.',
                            { room: stay.room_no ?? '' },
                        )}
                    </Notice>
                )}
                {rooms.length === 0 ? (
                    <EmptyState>
                        {t(
                            'No clean :type room is free. Ask housekeeping to finish one.',
                            { type: stay.type_name },
                        )}
                    </EmptyState>
                ) : rooms.length <= TILES ? (
                    <Choices
                        label={t('Room (clean and free)')}
                        items={options}
                        value={data.room_id}
                        onChange={(room) => setData('room_id', room)}
                        error={errors.room_id}
                    />
                ) : (
                    <Field
                        label={t('Room (clean and free)')}
                        error={errors.room_id}
                    >
                        <Select
                            required
                            options={options.map((room) => ({
                                value: room.value,
                                label: `${room.label} · ${room.sub}`,
                            }))}
                            value={data.room_id}
                            onChange={(event) =>
                                setData('room_id', event.target.value)
                            }
                        />
                    </Field>
                )}
                <div className="hr-form-row">
                    <Field label={t('ID type')} error={errors.id_type}>
                        <Select
                            blank="—"
                            options={IDS.map((id) => ({
                                value: id,
                                label: t(id, undefined, 'status'),
                            }))}
                            value={data.id_type}
                            onChange={(event) =>
                                setData('id_type', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('ID number (stored encrypted)')}
                        error={errors.id_number}
                    >
                        <Input
                            maxLength={60}
                            autoComplete="off"
                            value={data.id_number}
                            onChange={(event) =>
                                setData('id_number', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <details className="hr-more">
                    <summary>{t('Nationality and address (optional)')}</summary>
                    <div className="hr-form-row">
                        <Field
                            label={t('Nationality')}
                            error={errors.nationality}
                        >
                            <Input
                                maxLength={60}
                                value={data.nationality}
                                onChange={(event) =>
                                    setData('nationality', event.target.value)
                                }
                            />
                        </Field>
                        <Field label={t('Address')} error={errors.address}>
                            <Input
                                maxLength={255}
                                value={data.address}
                                onChange={(event) =>
                                    setData('address', event.target.value)
                                }
                            />
                        </Field>
                    </div>
                </details>
                {rooms.length > 0 && (
                    <ModalFooter
                        onCancel={onClose}
                        label={
                            chosen
                                ? t('Check in to room :room', {
                                      room: chosen.room_no,
                                  })
                                : t('Check in')
                        }
                        processing={form.processing}
                    />
                )}
            </form>
        </FormModal>
    );
}
