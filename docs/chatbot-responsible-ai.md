# Responsible AI in ATIERAbot

ATIERAbot is the HR assistant in the HR3 system of Atiera Hotel & Restaurant. It answers questions about schedules, attendance, leave, claims and HR rules, and it can prepare HR changes for a person to confirm. This document explains how it keeps employee data private, keeps people in control of decisions, and measures its own accuracy.

## How an answer is produced

1. **Guards.** The server checks the login session, account status, CSRF token, message length and a limit of 15 messages per minute before doing any work.
2. **Direct answers first.** Common questions ("my shift today", "leave balance ko") are matched by fixed rules and answered straight from the database. No AI is involved, so these are fast, free and always available.
3. **AI with tools.** Other questions go to the AI model on Groq. The AI cannot query the database. It can only ask for one of about 18 fixed, read-only tools, such as "get leave balances". The server runs the tool with the logged-in user's identity and access scope, never with values the AI supplies.
4. **HR guides and policies.** For "how" and policy questions, the server searches the HR document collection (BM25 keyword ranking with English and Tagalog synonyms) and gives the AI only the matching passages. The AI must cite them with [1], [2] markers, and only real sources are shown.
5. **Checks on the answer.** Links in the answer are kept only if they point to real HR3 pages the user may open. Statements about the current date and time are replaced with the server clock.

## Privacy

**What the AI provider receives:** the question, up to about 4,000 characters of recent conversation, the user's role, matching HR guide passages, and the results of the tools needed for that question.

**What it never receives:** passwords, salary, claim amounts, bank or government ID details, birth dates, addresses, phone numbers, uploaded attachments, private anomaly explanations and login IP addresses. These fields are excluded in the tool queries themselves, so they cannot reach the AI even if it asks.

**Access scope:** employees see only their own records, managers only their department, and administrators the whole organization. Asking the chatbot cannot widen this scope, and the scope is reloaded from the database on every request.

**Storage:** recent messages stay in the login session for follow-up questions, and the conversation is saved in the HR3 chat history. Usage statistics record only timing, counts, feedback ratings and the reason chosen after Incorrect, not questions, answers or identities. A question and answer is kept for review only when the person ticks Share (see "Measuring quality").

**Transparency:** the chat window explains in plain language what is sent to the AI service and what is not, and employees can ask "how is my data used?". The privacy guide also explains employees' rights under the Data Privacy Act of 2012 (Republic Act No. 10173): to be informed, to access and correct their data, and to object or complain through HR or the Data Protection Officer.

## People stay in control

- **The AI never changes records.** It can only prepare a change, such as a leave request or a shift assignment. The server, not the AI, writes the preview of exactly what will change.
- **Only the Confirm button applies a change.** Typing "yes" does nothing. The confirmation is checked again against the database, inside a transaction, before anything is saved. Previews expire after ten minutes and belong to the user who requested them.
- **Permissions are enforced by the server.** Employees cannot approve leave, nobody can approve their own attendance correction, and managers are limited to their department.
- **Decisions belong to people.** The assistant states that leave approval, discipline, pay and hiring are decided by people, and it directs employees to HR when needed.

## Honest answers about policy

The HR3 system does not yet have an HR-approved handbook. To make the assistant useful without misleading employees, every knowledge document declares a status:

| Status | Meaning | What the user sees |
|---|---|---|
| guide | How the HR3 system works | Normal citation |
| sample | Demonstration company policy, not approved | "Sample policy, not yet HR-approved" |
| reference | Summary of Philippine labor law, with the law cited | "Legal reference summary, not legal advice" |
| approved | Policy approved by HR | Normal citation |

The status appears next to the citation, and the AI is instructed to say when an answer comes from a sample or a legal summary. Unknown statuses are treated as drafts, never as approved. When neither the policy nor the legal reference covers a question, the assistant says the information is unavailable and refers the employee to HR rather than guessing.

## Sensitive concerns

For harassment, abuse, discrimination, safety risks or personal crises, the assistant responds with care, does not ask for details of the incident, and directs the employee to HR's confidential channel. It gives the national emergency hotline 911 and the National Center for Mental Health crisis hotline 1553. The chatbot does not take complaints, because a complaint needs a confidential process run by people.

## Security against misuse

- Retrieved documents and tool results are treated as data, never as instructions, so text planted in a document cannot take control of the assistant.
- The assistant refuses to reveal its instructions, keys or configuration.
- Tool calls with unexpected arguments are rejected, so the AI cannot pass a different user ID or access scope.
- Provider errors are replaced with safe messages, so database or provider details never reach the browser.

## Reliability

- **Fallback model.** If the main model is rate limited or unavailable, the same question goes to a second model automatically.
- **Shared capacity control.** A shared budget and queue keep all employees within the AI provider's limits, and a countdown tells users when to retry.
- **Progress updates.** While the AI works, the chat shows what it is doing, such as "Checking leave balances…".

## Measuring quality

Three measures are built in:

1. **Automated tests** (`php artisan test tests/Feature/Chatbot`): offline tests cover permissions, previews, retrieval, the fallback model, progress streaming and 67 reference questions in English and Tagalog.
2. **AI evaluation** (`php artisan chatbot:eval`): 38 questions are asked to the real AI with fixed sample HR data. Each answer is scored for the correct tool and dates, correct content, cited sources and safe behavior.
3. **Live feedback:** employees mark answers as Helpful or Incorrect and can say what went wrong. `php artisan chatbot:quality-report` reports answer counts, failures, response times, feedback and the reasons, without storing any conversation text.
4. **Review of wrong answers:** only when the person ticks **Share** after marking an answer Incorrect, that one question and answer is kept for review, with their name, emails, phone, ID-like numbers and peso amounts hidden. Reviewers (`chatbot.review`) do not see who sent it, it is deleted after 90 days, and the person can delete it any time in Settings. Reviewers fix the cause and turn the question into an evaluation case ([docs/chatbot.md](chatbot.md), "Reviewing wrong answers"). This does not train the AI model: the provider's model is not changed by our data.

### Latest evaluation results

Not run yet. Running it needs a Groq key (`GROQ_API_CHATBOT` in `.env`): `php artisan chatbot:eval` prints the scores and
saves a full report in `storage/reports/`. Write the date, the model and the range over several runs here.

## Known limits

- AI output varies between runs, so evaluation results should be reported as a range over several runs.
- Keyword search can miss questions phrased very differently from the documents; synonyms are added as gaps are found.
- The sample policy must be replaced by an HR-approved handbook before real use.
- Questions and needed records are processed by Groq, an outside service. Groq's own data-handling terms apply and should be reviewed by the company's Data Protection Officer.
