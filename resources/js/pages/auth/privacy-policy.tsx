import { t as translate } from '@/lib/i18n';
import LegalPage from '@/components/auth/legal-page';

export default function PrivacyPolicy() {
    return (
        <LegalPage
            current="privacy"
            title={translate("Privacy Policy")}
            heroCopy="How we handle personal information across ATIERA’s hotel, restaurant, careers, and team services."
            updated={{ iso: '2026-12-22', text: translate("December 22, 2026") }}
            intro="This notice covers the ATIERA Hotel & Restaurant workspace and public services, including the careers portal, hotel and restaurant booking website, guest accounts, and staff systems used for hotel operations, human resources, administration, finance, and logistics. It applies when you are an applicant, employee, guest, diner, event or business customer, supplier, visitor, or an authorized user of the workspace."
            note={translate("Before public production use, ATIERA should publish its legal operating entity, a direct Data Protection Officer or privacy contact, the applicable service-provider details, and a complete retention schedule.")}
            sections={[
                {
                    id: 'personal-data',
                    title: translate("Personal data we handle"),
                    body: (
                        <ul>
                            <li>
                                <strong>{translate("Guests and customers:")}</strong>  {translate("name, email, mobile number, booking dates, party size, room or restaurant requests, stay and service records, feedback, and messages you choose to send. A room or table request can be made without a customer account; a verified account can show requests associated with its email.")}</li>
                            <li>
                                <strong>{translate("Applicants:")}</strong>  {translate("contact details, application answers, employment history, interview and hiring records, resume and other files you submit, and pre-employment requirements when requested.")}</li>
                            <li>
                                <strong>{translate("Employees and authorized users:")}</strong>{' '}
                                {translate("account and contact details, job and department information, schedules, attendance, leave, performance, training, claims, payroll and benefit records, and government or financial details needed for employment administration.")}</li>
                            <li>
                                <strong>
                                    {translate("Suppliers, business contacts and visitors:")}</strong>{' '}
                                {translate("contact details and records needed to manage purchasing, invoices, contracts, deliveries, facilities, events, and visitor access.")}</li>
                            <li>
                                <strong>{translate("System and security records:")}</strong>{' '}
                                {translate("sign-in and audit events; the page a staff member has open right now (only the latest page is kept, it is replaced when they open another one and deleted when they sign out, and only management sees it on the Live Office); device or browser information, and information submitted to security checks. Face photos for clock-in are compared on ATIERA's own computer and are not sent to any outside company.")}</li>
                            <li>
                                <strong>{translate("ATIERAbot:")}</strong>  {translate("if an employee uses the AI assistant, the question, recent conversation and limited role-scoped information needed to answer it may be processed by Groq. The assistant’s staff interface explains what it sends.")}</li>
                        </ul>
                    ),
                },
                {
                    id: 'face-recognition',
                    title: translate("Face recognition for attendance"),
                    body: (
                        <p>
                            {translate("Face recognition at the staff time clock is used only for employees who agree to it. The first sign-in asks for a yes or no, and the answer can be changed at any time under Data privacy in the account menu. For employees who agree, one reference photo and a numeric face template made from it are kept on ATIERA’s own computer, and the camera photo taken at clock-in or clock-out is kept with the attendance record. When an employee says no or withdraws consent, the reference photo is deleted, the template is removed the next time the time clock updates its list, and HR enters the attendance instead. Attendance records already made are kept.")}</p>
                    ),
                },
                {
                    id: 'why-we-use-data',
                    title: translate("Why we use the data"),
                    body: (
                        <p>
                            {translate("We use information to respond to booking and event requests; manage reservations, stays, dining, feedback and customer support; recruit and onboard staff; administer employment, payroll, scheduling, attendance, benefits and training; operate purchasing, finance, facilities and visitor services; protect accounts and prevent misuse; meet legal duties; and answer questions or resolve disputes. Processing is based on the lawful basis that applies to the activity, which may include fulfilling a request or agreement, a legal obligation, legitimate interests, or consent where required.")}</p>
                    ),
                },
                {
                    id: 'who-receives-data',
                    title: translate("Who may receive information"),
                    body: (
                        <p>
                            {translate("Access is limited to authorized ATIERA personnel and service providers who need the information for their assigned work. Depending on the feature used, information may be processed by email and hosting providers, Google reCAPTCHA for staff sign-in security, Groq for the staff AI assistant, or Discord for staff notifications when that option is connected. A link you choose to open, such as Google Maps, is subject to that provider’s own privacy terms. We may also disclose information to public authorities or other parties where the law requires it or where needed to protect people, rights, or property. We do not sell personal information.")}</p>
                    ),
                },
                {
                    id: 'booking-choices',
                    title: translate("Booking and account choices"),
                    body: (
                        <p>
                            {translate("Online room and table submissions are requests. Staff confirm or decline them, and no online payment is taken through the booking request form. You can check a request using its reference number and booking email, or create a guest account and verify your email to see requests linked to it. Creating an account is optional and is not required to make a booking request.")}</p>
                    ),
                },
                {
                    id: 'retention-protection',
                    title: translate("Retention and protection"),
                    body: (
                        <p>
                            {translate("We keep each category of information for the period needed for its stated purpose, applicable legal and recordkeeping duties, security, and the handling of claims or disputes. Retention differs by record type; some system records have configurable limits, and rejected or withdrawn applicant records are configured for deletion after one year when the retention process is run. We use safeguards such as authenticated access, role and permission checks, restricted file access, and security logging. No online system can guarantee absolute security.")}</p>
                    ),
                },
                {
                    id: 'privacy-rights',
                    title: translate("Your privacy rights"),
                    body: (
                        <p>
                            {translate("Subject to the Data Privacy Act of 2012 and its rules, you may ask to be informed about processing, access or correct your information, object to certain processing, request erasure or blocking where allowed, request data portability where applicable, or raise a complaint. Some requests may be limited where the law permits or requires us to retain a record. We may need to verify your identity before responding.")}</p>
                    ),
                },
                {
                    id: 'contact-updates',
                    title: translate("Contact and updates"),
                    body: (
                        <p>
                            {translate("For a privacy request, use ATIERA’s official hotel contact channels and ask for the person responsible for privacy matters. Employees and applicants may also contact HR; guests may contact the hotel or restaurant using the contact details published on the official website. This notice may be updated as services, legal requirements, or data practices change.")}</p>
                    ),
                },
            ]}
        />
    );
}
