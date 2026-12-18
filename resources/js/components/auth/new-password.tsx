import { t as translate } from '@/lib/i18n';
import { useState } from 'react';
function PasswordField({
    confirm = false,
    value,
    update,
}: {
    confirm?: boolean;
    value: string;
    update: (value: string) => void;
}) {
    const [visible, setVisible] = useState(false);
    const id = confirm ? 'confirm_password' : 'password';
    const label = confirm ? 'Confirm password' : 'New password';
    return (
        <>
            <label
                htmlFor={id}
                className="mb-2 block font-semibold text-gray-900 dark:text-gray-300"
            >
                {label} <span className="text-red-500">*</span>
            </label>
            <div className="relative mb-4">
                <input
                    type={visible ? 'text' : 'password'}
                    id={id}
                    name={confirm ? id : 'new_password'}
                    autoComplete="new-password"
                    minLength={8}
                    required
                    value={value}
                    onChange={(e) => update(e.target.value)}
                    aria-describedby={
                        confirm ? 'confirm-help' : 'password-rules'
                    }
                    className="ui-input pw-input w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-black focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-900 dark:text-white"
                    placeholder={
                        confirm ? translate("Type it again") : translate("At least 8 characters")
                    }
                />
                <button
                    type="button"
                    className="ui-field-action pw-toggle"
                    aria-label={
                        (visible ? 'Hide ' : 'Show ') + label.toLowerCase()
                    }
                    onClick={() => setVisible(!visible)}
                >
                    {visible ? translate("Hide") : translate("Show")}
                </button>
            </div>
        </>
    );
}
export default function NewPassword({
    csrf,
    resetToken,
}: {
    csrf: string;
    resetToken?: string;
}) {
    const [password, setPassword] = useState('');
    const [repeat, setRepeat] = useState('');
    const matches = password === repeat;
    return (
        <form method="post" id="resetForm">
            <input type="hidden" name="_token" value={csrf} />
            {resetToken && (
                <>
                    <input type="hidden" name="oobCode" value={resetToken} />
                    <input type="hidden" name="reset_password" value="1" />
                </>
            )}
            <PasswordField value={password} update={setPassword} />
            <PasswordField confirm value={repeat} update={setRepeat} />
            <p
                id="confirm-help"
                className="pw-help mb-4 text-xs"
                aria-live="polite"
            >
                {repeat &&
                    (matches ? 'Passwords match.' : 'Passwords do not match.')}
            </p>
            <div
                id="password-rules"
                className="ui-form-tip mb-5 rounded-xl border p-4"
            >
                <p className="mb-2 text-sm font-semibold">
                    {translate("Password requirements")}</p>
                <ul className="pw-rules text-sm">
                    <li>
                        {password.length >= 8 ? '✓' : '○'}  {translate("At least 8 characters")}</li>
                    <li>
                        {/[A-Z]/.test(password) && /[a-z]/.test(password)
                            ? '✓'
                            : '○'}{' '}
                        {translate("Uppercase and lowercase letters (recommended)")}</li>
                    <li>
                        {/\d/.test(password) ? '✓' : '○'}  {translate("At least one number (recommended)")}</li>
                </ul>
            </div>
            <button
                type="submit"
                disabled={!matches}
                className="ui-button ui-button-primary w-full"
            >
                {resetToken ? translate("Reset password") : translate("Save password")}
            </button>
        </form>
    );
}
