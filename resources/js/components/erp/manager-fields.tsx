import { Field, Notice } from '@/components/erp';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

export type ManagerPin = { manager_username: string; manager_pin: string };
export const noManager: ManagerPin = { manager_username: '', manager_pin: '' };

/** The manager who approves this types their username and PIN on the desk's screen. */
export function ManagerFields({
    value,
    onChange,
    reason,
}: {
    value: ManagerPin;
    onChange: (value: ManagerPin) => void;
    /** Why a manager is needed, in one sentence. */
    reason?: string;
}) {
    return (
        <>
            {reason && <Notice tone="info">{reason}</Notice>}
            <div className="hr-form-row">
                <Field label={t('Manager username')}>
                    <Input
                        required
                        maxLength={80}
                        autoComplete="off"
                        autoCapitalize="none"
                        value={value.manager_username}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                manager_username: event.target.value,
                            })
                        }
                    />
                </Field>
                <Field label={t('Manager 6-digit PIN')}>
                    <Input
                        required
                        type="password"
                        inputMode="numeric"
                        autoComplete="off"
                        pattern="\d{6}"
                        maxLength={6}
                        value={value.manager_pin}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                manager_pin: event.target.value,
                            })
                        }
                    />
                </Field>
            </div>
        </>
    );
}
