import { t as translate } from '@/lib/i18n';
import LegalPage from '@/components/auth/legal-page';

export default function Terms() {
    return (
        <LegalPage
            current="terms"
            title={translate("Terms & Conditions")}
            heroCopy="The terms for using ATIERA’s public services, booking requests, accounts, and team workspace."
            updated={{ iso: '2026-11-27', text: 'November 27, 2026' }}
            intro="These terms apply to ATIERA’s public hotel and restaurant website, room and table request services, careers portal, optional guest and applicant accounts, and the internal ATIERA workspace. Some services may also have booking, employment, application, event, supplier, or other separate terms that apply to that particular relationship."
            sections={[
                {
                    id: 'using-services',
                    title: 'Using ATIERA services',
                    body: (
                        <p>
                            Guests and customers may browse public information,
                            submit room or table requests, provide feedback, and
                            use optional accounts where available. Applicants
                            may use the careers service to submit and track
                            applications. Employees, suppliers, and other
                            authorized users may use the workspace features
                            assigned to them. You must use only the services and
                            records you are authorized to access.
                        </p>
                    ),
                },
                {
                    id: 'booking-requests',
                    title: 'Booking requests',
                    body: (
                        <p>
                            Submitting an online room or table form sends a
                            request; it does not itself confirm a reservation,
                            guarantee availability, or create an online charge.
                            The hotel or restaurant will review the request and
                            contact you to confirm, decline, or discuss the
                            details. Any deposit, cancellation, no-show, event,
                            or stay conditions will be communicated through the
                            applicable booking confirmation or separate
                            agreement. Check booking dates, guest counts,
                            contact details, and special requests before
                            submitting.
                        </p>
                    ),
                },
                {
                    id: 'accounts',
                    title: 'Accounts and accurate information',
                    body: (
                        <ul>
                            <li>
                                Provide accurate information and update it when
                                it changes.
                            </li>
                            <li>
                                Keep passwords and verification links private;
                                tell ATIERA promptly if you suspect unauthorized
                                account use.
                            </li>
                            <li>
                                Guest accounts are optional. A verified guest
                                account shows bookings associated with its
                                verified email address; do not use another
                                person’s email or account without permission.
                            </li>
                            <li>
                                Staff and other workspace accounts are assigned
                                for authorized work and may not be shared or
                                used to access information outside your role.
                            </li>
                        </ul>
                    ),
                },
                {
                    id: 'acceptable-use',
                    title: 'Acceptable use',
                    body: (
                        <p>
                            Do not interfere with the services, bypass security,
                            submit false or unlawful information, attempt to
                            access another person’s account or records, upload
                            harmful content, or use personal data you see in the
                            workspace for an unrelated purpose. ATIERA may
                            restrict access and investigate suspected misuse,
                            subject to applicable law and employment procedures.
                        </p>
                    ),
                },
                {
                    id: 'privacy-services',
                    title: 'Privacy and connected services',
                    body: (
                        <p>
                            Personal information is handled as described in the{' '}
                            <a href="privacy-policy.php" className="underline">
                                {translate("Privacy Policy")}</a>{' '}
                            and applicable law, including the Data Privacy Act
                            of 2012. Some features use external services for
                            email, sign-in security, facial verification, staff
                            AI assistance, maps, or staff notifications. Their
                            processing is described in the Privacy Policy and
                            may also be governed by those providers’ terms.
                        </p>
                    ),
                },
                {
                    id: 'availability',
                    title: 'Information and service availability',
                    body: (
                        <p>
                            We try to keep service descriptions, prices,
                            schedules, menus, and availability current, but they
                            can change and may contain errors. A booking is
                            subject to the details confirmed by ATIERA. Services
                            may be unavailable during maintenance, updates, or
                            technical interruptions. ATIERA may change or
                            discontinue a feature when reasonably needed for
                            operations, security, or legal compliance.
                        </p>
                    ),
                },
                {
                    id: 'staff-tools',
                    title: 'Staff tools and automated assistance',
                    body: (
                        <p>
                            Internal tools are for work purposes and are
                            governed by assigned permissions and applicable
                            workplace policies. ATIERAbot provides assistance
                            and may make mistakes; staff must check important
                            answers and follow the approved human review and
                            confirmation steps. It does not replace decisions by
                            authorized people about hiring, pay, discipline,
                            leave, bookings, or other matters.
                        </p>
                    ),
                },
                {
                    id: 'updates-contact',
                    title: 'Updates and contact',
                    body: (
                        <p>
                            We may update these terms when services or
                            requirements change. The version shown on this page
                            applies from its stated update date, subject to any
                            separate agreement or rights provided by law. For
                            guest or customer questions, use ATIERA’s official
                            hotel contact channels; applicants and employees may
                            contact HR, and workspace access matters may be
                            raised with the system administrator.
                        </p>
                    ),
                },
            ]}
        />
    );
}
