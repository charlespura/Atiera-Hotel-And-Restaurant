import { t } from '@/lib/i18n';

/*
 * The words of the two privacy notices, shared by the first sign-in window (components/shell/privacy-step.tsx) and the
 * Data privacy page. When a change here must be read again, raise the version in App\Shared\User\PrivacyConsents.
 */

export const POLICY_URL = '/shared/user/privacy-policy.php';

export function PolicyLink() {
    return (
        <a
            className="hr-link"
            href={POLICY_URL}
            target="_blank"
            rel="noopener noreferrer"
        >
            {t('Read the full Privacy Policy')}
        </a>
    );
}

export function HrDataNotice() {
    return (
        <ul className="list-disc space-y-1 pl-5 text-sm">
            <li>
                {t(
                    'What we keep: your contact details, job and schedule, attendance, leave, performance, training, claims, pay, benefits and government numbers.',
                )}
            </li>
            <li>
                {t(
                    'Why: to manage your employment, pay you correctly and follow the law.',
                )}
            </li>
            <li>
                {t(
                    'Who can see it: you, and only the staff whose role needs it, such as HR, payroll and your manager.',
                )}
            </li>
            <li>
                {t(
                    'Your rights: you can ask HR to see, correct or explain your data, or raise a complaint.',
                )}
            </li>
        </ul>
    );
}

export function FaceNotice() {
    return (
        <ul className="list-disc space-y-1 pl-5 text-sm">
            <li>
                {t(
                    'If you agree, the time clock compares your face with one reference photo to record your attendance. The camera photo stays with that attendance record.',
                )}
            </li>
            <li>
                {t(
                    'The comparison runs on ATIERA’s own computer. Your photo is not sent to another company.',
                )}
            </li>
            <li>
                {t(
                    'It is your choice. If you say no, ask HR to enter your attendance instead.',
                )}
            </li>
            <li>
                {t(
                    'You can change your answer at any time under Data privacy in your account menu. Saying no deletes your reference photo, which is also your profile photo.',
                )}
            </li>
        </ul>
    );
}
