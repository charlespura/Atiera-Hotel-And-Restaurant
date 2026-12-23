import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    Field,
    FormModal,
    ModalFooter,
    StepForm,
    wasRefused,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { newFormKey } from '@/lib/form-key';
import { t as translate } from '@/lib/i18n';
import { BirthdayFields } from './fields';
import { base } from './types';
import type { Member } from './types';

function ManagerFields({
    username,
    pin,
    onChange,
}: {
    username: string;
    pin: string;
    onChange: (key: 'manager_username' | 'manager_pin', value: string) => void;
}) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Field label={translate('Manager username')}>
                <Input
                    required
                    autoComplete="off"
                    maxLength={80}
                    value={username}
                    onChange={(event) =>
                        onChange('manager_username', event.target.value)
                    }
                />
            </Field>
            <Field label={translate('Manager 6-digit PIN')}>
                <Input
                    required
                    type="password"
                    autoComplete="off"
                    inputMode="numeric"
                    pattern="\d{6}"
                    maxLength={6}
                    value={pin}
                    onChange={(event) =>
                        onChange('manager_pin', event.target.value)
                    }
                />
            </Field>
        </div>
    );
}

const managerStep = (
    data: { manager_username: string; manager_pin: string },
    onChange: (key: 'manager_username' | 'manager_pin', value: string) => void,
) => ({
    title: translate('Manager approval'),
    fields: ['manager_username', 'manager_pin'],
    content: (
        <ManagerFields
            username={data.manager_username}
            pin={data.manager_pin}
            onChange={onChange}
        />
    ),
});

export function PointsForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        points: '',
        reason: '',
        manager_username: '',
        manager_pin: '',
        form_key: newFormKey(),
    });
    const { data, setData, errors } = form;
    return (
        <FormModal title={translate('Change points')} onClose={onClose}>
            <StepForm
                label={translate('Change points')}
                submitLabel={translate('Change points')}
                errors={errors}
                processing={form.processing}
                onCancel={onClose}
                onFinish={() =>
                    form.post(`${base}/${member.member_id}/points`, {
                        preserveScroll: true,
                        onSuccess: (page) => !wasRefused(page) && onClose(),
                    })
                }
                steps={[
                    {
                        title: translate('Points and reason'),
                        fields: ['points', 'reason'],
                        content: (
                            <>
                                <p className="hr-muted">
                                    {translate(
                                        'Use a minus sign to take points away. A different manager approves with their PIN, and both names are kept in the history.',
                                    )}
                                </p>
                                <Field
                                    label={translate('Points')}
                                    error={errors.points}
                                >
                                    <Input
                                        required
                                        type="number"
                                        step={1}
                                        min={-member.balance}
                                        max={100000}
                                        value={data.points}
                                        onChange={(event) =>
                                            setData(
                                                'points',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label={translate('Reason')}
                                    error={errors.reason}
                                >
                                    <Input
                                        required
                                        maxLength={200}
                                        value={data.reason}
                                        onChange={(event) =>
                                            setData(
                                                'reason',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </>
                        ),
                    },
                    managerStep(data, (key, value) => setData(key, value)),
                ]}
            />
        </FormModal>
    );
}

export function EmailForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        email: member.email,
        manager_username: '',
        manager_pin: '',
    });
    const { data, setData, errors } = form;
    return (
        <FormModal
            title={translate('Change membership email')}
            onClose={onClose}
        >
            <StepForm
                label={translate('Change membership email')}
                submitLabel={translate('Save')}
                errors={errors}
                processing={form.processing}
                onCancel={onClose}
                onFinish={() =>
                    form.post(`${base}/${member.member_id}/email`, {
                        preserveScroll: true,
                        onSuccess: (page) => !wasRefused(page) && onClose(),
                    })
                }
                steps={[
                    {
                        title: translate('New email'),
                        fields: ['email'],
                        content: (
                            <>
                                <p className="hr-muted">
                                    {translate(
                                        'The code for using points is sent to this email, so a manager approves the change.',
                                    )}
                                </p>
                                <Field
                                    label={translate('Email')}
                                    error={errors.email}
                                >
                                    <Input
                                        required
                                        type="email"
                                        maxLength={128}
                                        value={data.email}
                                        onChange={(event) =>
                                            setData('email', event.target.value)
                                        }
                                    />
                                </Field>
                            </>
                        ),
                    },
                    managerStep(data, (key, value) => setData(key, value)),
                ]}
            />
        </FormModal>
    );
}

export function BirthdayForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const form = useForm({
        birth_month: String(member.birth_month ?? ''),
        birth_day: String(member.birth_day ?? ''),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/birthday`, {
            preserveScroll: true,
            onSuccess: (page) => !wasRefused(page) && onClose(),
        });
    };
    return (
        <FormModal title={translate('Birthday')} onClose={onClose}>
            <form className="space-y-4" onSubmit={submit}>
                <BirthdayFields
                    month={form.data.birth_month}
                    day={form.data.birth_day}
                    onMonth={(value) => form.setData('birth_month', value)}
                    onDay={(value) => form.setData('birth_day', value)}
                />
                <ModalFooter
                    onCancel={onClose}
                    label={translate('Save')}
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}

export function StatusForm({
    member,
    onClose,
}: {
    member: Member;
    onClose: () => void;
}) {
    const paused = member.status === 'Paused';
    const form = useForm({ paused: !paused, note: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/${member.member_id}/status`, {
            preserveScroll: true,
            onSuccess: (page) => !wasRefused(page) && onClose(),
        });
    };
    return (
        <FormModal
            title={
                paused
                    ? translate('Make this membership active again')
                    : translate('Pause this membership')
            }
            onClose={onClose}
        >
            <form className="space-y-4" onSubmit={submit}>
                {!paused && (
                    <>
                        <p className="hr-muted">
                            {translate(
                                'A paused member keeps the points but cannot earn or use them.',
                            )}
                        </p>
                        <Field
                            label={translate('Reason')}
                            error={form.errors.note}
                        >
                            <Input
                                required
                                maxLength={255}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                            />
                        </Field>
                    </>
                )}
                <ModalFooter
                    onCancel={onClose}
                    label={
                        paused ? translate('Make active') : translate('Pause')
                    }
                    processing={form.processing}
                />
            </form>
        </FormModal>
    );
}
