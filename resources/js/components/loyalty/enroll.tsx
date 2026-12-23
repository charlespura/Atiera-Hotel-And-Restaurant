import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    EmptyState,
    Field,
    List,
    ListRow,
    Notice,
    Panel,
    StepForm,
    Steps,
} from '@/components/erp';
import { Input } from '@/components/ui/input';
import { t as translate } from '@/lib/i18n';
import { BirthdayFields, SearchForm } from './fields';
import { base } from './types';
import type { EnrollData, Guest } from './types';

/** Steps 2 and 3: the guest's details, then their birthday and agreement. */
function EnrollForm({ guest }: { guest: Guest | null }) {
    const form = useForm({
        guest_id: guest?.guest_id ?? '',
        first_name: guest?.first_name ?? '',
        last_name: guest?.last_name ?? '',
        email: guest?.email ?? '',
        phone: guest?.phone ?? '',
        birth_month: '',
        birth_day: '',
        consent: false,
    });
    const { data, setData, errors } = form;
    const fields = [
        ['first_name', translate('First name'), 80, true],
        ['last_name', translate('Last name'), 80, true],
        ['email', translate('Email'), 128, true],
        ['phone', translate('Phone'), 40, false],
    ] as const;
    return (
        <StepForm
            label={translate('Enroll a guest')}
            submitLabel={translate('Enroll guest')}
            before={[translate('Find the guest')]}
            errors={errors}
            processing={form.processing}
            onFinish={() => form.post(base, { preserveScroll: true })}
            steps={[
                {
                    title: translate('Their details'),
                    fields: ['first_name', 'last_name', 'email', 'phone'],
                    content: (
                        <div className="hr-form-row">
                            {fields.map(([key, label, max, required]) => (
                                <Field
                                    key={key}
                                    label={label}
                                    error={errors[key]}
                                >
                                    <Input
                                        required={required}
                                        type={
                                            key === 'email' ? 'email' : 'text'
                                        }
                                        maxLength={max}
                                        readOnly={
                                            guest !== null &&
                                            (key !== 'email' ||
                                                Boolean(guest.email)) &&
                                            key !== 'phone'
                                        }
                                        value={data[key]}
                                        onChange={(event) =>
                                            setData(key, event.target.value)
                                        }
                                    />
                                </Field>
                            ))}
                        </div>
                    ),
                },
                {
                    title: translate('Birthday and consent'),
                    fields: ['birth_month', 'birth_day', 'consent'],
                    content: (
                        <>
                            <BirthdayFields
                                month={data.birth_month}
                                day={data.birth_day}
                                onMonth={(value) =>
                                    setData('birth_month', value)
                                }
                                onDay={(value) => setData('birth_day', value)}
                            />
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    required
                                    className="mt-1"
                                    checked={data.consent}
                                    onChange={(event) =>
                                        setData('consent', event.target.checked)
                                    }
                                />
                                <span>
                                    {translate(
                                        'The guest agrees to join, and to ATIERA keeping their stays and restaurant bills to count points and emailing them about their points.',
                                    )}
                                </span>
                            </label>
                            {errors.consent && (
                                <Notice tone="danger">{errors.consent}</Notice>
                            )}
                        </>
                    ),
                },
            ]}
        />
    );
}

/** Step 1: look the guest up first, so nobody gets a second record; a new guest is one button away. */
function FindGuest({ data, onNew }: { data: EnrollData; onNew: () => void }) {
    return (
        <>
            <Steps
                label={translate('Enroll a guest')}
                steps={[
                    translate('Find the guest'),
                    translate('Their details'),
                    translate('Birthday and consent'),
                ]}
                current={0}
            />
            <SearchForm
                search={data.search}
                tab="enroll"
                label={translate('Search guests')}
                placeholder={translate('Name, email or phone')}
            />
            {data.search !== '' &&
                (data.matches.length === 0 ? (
                    <EmptyState>
                        {translate(
                            'No guest matches, or they are already a member.',
                        )}
                    </EmptyState>
                ) : (
                    <List label={translate('Guests who are not members yet')}>
                        {data.matches.map((guest) => (
                            <ListRow
                                key={guest.guest_id}
                                title={`${guest.first_name} ${guest.last_name}`}
                                sub={[guest.email, guest.phone]
                                    .filter(Boolean)
                                    .join(' · ')}
                                end={
                                    <Link
                                        className="ui-button ui-button-secondary"
                                        href={`${base}?tab=enroll&guest=${encodeURIComponent(guest.guest_id)}`}
                                    >
                                        {translate('Choose')}
                                    </Link>
                                }
                            />
                        ))}
                    </List>
                ))}
            <p className="hr-muted">
                {translate('Not in the list, or their first visit?')}{' '}
                <button type="button" className="hr-link" onClick={onNew}>
                    {translate('Enroll a new guest')}
                </button>
            </p>
        </>
    );
}

export function Enroll({ data }: { data: EnrollData }) {
    const [isNew, setIsNew] = useState(false);
    const { guest } = data;
    const chosen = guest !== null || isNew;
    return (
        <Panel
            className="max-w-2xl"
            title={
                guest
                    ? translate('Enroll :name', {
                          name: `${guest.first_name} ${guest.last_name}`,
                      })
                    : isNew
                      ? translate('Enroll a new guest')
                      : translate('Enroll a guest')
            }
            actions={
                chosen && (
                    <Link
                        className="hr-link"
                        href={`${base}?tab=enroll`}
                        onClick={() => setIsNew(false)}
                    >
                        {translate('Choose another guest')}
                    </Link>
                )
            }
        >
            {chosen ? (
                <EnrollForm key={guest?.guest_id ?? 'new'} guest={guest} />
            ) : (
                <FindGuest data={data} onNew={() => setIsNew(true)} />
            )}
        </Panel>
    );
}
