# Groq and local knowledge in ATIERAbot

ATIERAbot uses Groq for natural-language responses, read-only application tools for live HR records, and local document retrieval for system guidance. The documents are supplied as context for a request; the application does not train or fine-tune a model.

## Configuration

Set the server-side `.env` entry `GROQ_API_CHATBOT` to the Groq API key. The key must never be placed in browser JavaScript or committed to the repository. An optional `GROQ_CHATBOT_MODEL` selects the Groq model; the default is `openai/gpt-oss-120b`. Use a model available in your Groq account that supports tool calling.

The PHP server needs HTTPS connectivity to Groq's API and the cURL extension. The chatbot reads configuration on the server. When asking questions, relevant document excerpts and the results of permission-scoped live tools may be sent to Groq. Review the guidance you add with that data flow in mind.

## Employee questions and answer cards

Common personal questions use fresh scoped tools and fixed answer cards without contacting Groq: shifts for today/tomorrow/yesterday, attendance, leave balances, pending leave, claims, pending claims, and timesheets. `My pending claims` means Submitted claims, matching the Claims module. English and Tagalog aliases include `schedule ko ngayon`, `may pasok ba ako bukas`, `remaining leave ko`, `pending leave ko`, `claims ko`, and `timesheet ko`. The full reference set is `tests/fixtures/chatbot-questions.json`.

Personal requests set `self_only=true`, including for administrators. Manager department attendance and staff no-shift questions use the existing scoped tools. An administrator asking for a department must clarify rather than silently receive global counts. Other employees' names, custom date ranges, combined questions and extra instructions are not discarded by direct matching; they use the normal AI workflow. The same underlying tools enforce access regardless of the phrasing.

The three primary shortcuts stay visible. More expands pending leave, claims, timesheets, request leave and help; managers with a department also see department attendance and no-shift questions, while administrators see all accessible attendance and no-shift questions. Submissions and approvals remain on the linked authenticated pages.

Answer cards show readable AM/PM times, relevant fields, scope, counts, partial-result notices, and empty-result explanations. Claim amounts and private attachments are excluded. Every new answer carries `checked_at` in Asia/Manila. New saved bot messages use a versioned JSON envelope inside the existing chat-history message field, preserving cards, sources and original timestamps without a schema migration. The renderer still reads old plain-text messages. Saved answers are labelled as saved; reopening history does not refresh their facts. New questions query live records again.

## Shared Groq capacity and retry behavior

Groq's request and token limits apply across the organization. A question can require multiple completions, each carrying context, tool definitions and results. Creating extra keys in the same organization does not increase those limits. Review the organization's [actual limits](https://console.groq.com/settings/limits) and [Groq documentation](https://console.groq.com/docs/rate-limits) before changing capacity. No hosted AI configuration promises unlimited usage or identical generated answers.

The server now coordinates all employee sessions and PHP workers using file locks, rolling request/token reservations, expiring in-flight leases and a bounded FIFO queue. The state is grouped by model, not employee or API key. The queue waits briefly rather than leaving PHP workers blocked for minutes. Request and token usage reported by the provider reconcile reservations. Provider `Retry-After` and exhaustion/reset headers update a shared cooldown, so other sessions avoid repeating a known-exhausted provider call. An existing per-session cooldown is also respected. Questions answered directly from system tools bypass this coordinator and continue to work, subject to the 15-message-per-minute session protection.

The browser shows a retry countdown for provider limits, shared-budget exhaustion or queue saturation; it never automatically resends. Duplicate clicks while a question is running send only one request. Failed requests stay in a retry notice and are not saved as assistant answers. The indicator has no artificial minimum loading delay.

These optional server-side environment entries control the coordinator. Set them according to the actual Groq organization limits, leaving capacity for other integrations:

| Setting | Default | Meaning |
| --- | --- | --- |
| `GROQ_CHATBOT_RPM` | `20` | Shared maximum provider calls per rolling minute |
| `GROQ_CHATBOT_TPM` | `6000` | Shared estimated/reserved tokens per rolling minute |
| `GROQ_CHATBOT_CONCURRENT` | `2` | Maximum active provider calls |
| `GROQ_CHATBOT_QUEUE` | `4` | Maximum waiting calls |
| `GROQ_CHATBOT_QUEUE_WAIT_MS` | `1500` | Queue wait, bounded to 50–3000 milliseconds |
| `GROQ_CHATBOT_STATE_DIR` | `storage/chatbot` | Absolute path for protected shared runtime files |

Token reservations estimate the payload conservatively and include the output allowance. Unreported usage keeps its reservation until the rolling window expires. This is not a tokenizer or a guarantee against Groq 429s: other applications may share the account, and Groq can enforce daily and separate input/output limits. A request exceeding the configured single-minute token budget asks the user to shorten the question. An expired 30-second lease recovers a worker that crashed during the 25-second provider timeout. Lost/corrupt/unwritable shared state fails the AI request safely rather than bypassing the budget.

Create `storage/chatbot` with read/write/search access for the PHP web-server user; keep it unavailable over HTTP. The repository's Apache rules deny `/storage/`. On this local XAMPP installation, the directory grants the configured `daemon` web-server user access through its directory ACL. Deployments must set their own appropriate owner/group permissions. For several application servers, configure the same shared filesystem directory with working cross-host file locks or replace this adapter with a shared Redis/database coordinator. Separate local directories cannot coordinate one organization. The coordinator stores only reservation IDs, timestamps, token counts and remaining-capacity counters; it never stores prompts, records, credentials or answers.

## Feedback and quality measurement

New answers have Helpful and Incorrect controls. The authenticated CSRF-protected feedback action accepts only an answer issued to that same user and employee in the current session. It is valid for up to one hour, subject to login expiry and the latest 50 issued answers. One vote per answer is accepted; repeating the same vote is idempotent. Feedback for an expired answer or a different login is rejected. Saving feedback performs no HR database query and uses no AI request. Feedback never changes an HR record.

Operational events go to protected daily `events-YYYY-MM-DD.jsonl` files in the shared state directory. They include random answer IDs, provider/direct path, intent, latency, HTTP status, availability outcome, provider call counts and provider-reported token usage. Feedback links to the random answer ID. Questions, answer text, employee names, user identifiers, claim details, credentials and attachments are excluded. Existing chat history remains separate. Logging failure does not break a valid answer; feedback reports a save failure so the user can retry. Each daily event file is capped at 32 MiB; use normal server log retention/rotation for these files.

Run `php tools/chatbot-quality-report.php --days=7` to read aggregate answers, unavailable results, failures, limit errors, direct-answer counts, provider calls/tokens, Helpful/Incorrect votes and p50/p95 response latency. The reporting tool is CLI-only, and `--days` accepts 1–30. Counts begin when the new code runs; they are not inferred from older conversations. Token totals are only those reported by the provider, and timing starts after the initial request guards.

Run `npm test` for the reference suite, rendering/history/feedback checks, endpoint ownership checks, and real multi-process FIFO/queue-limit checks. The 67-question reference set includes English/Tagalog aliases, Manila year-boundary dates, claim status semantics, personal questions by administrators, restricted staff questions, and questions that must retain normal interpretation. Add a reference case whenever an incorrect answer reveals a reproducible gap. Run `HR3_CHATBOT_DB_TEST=1 php tests/chatbot-data-tools.php` for read-only schema and real scoped direct-answer checks.

## HR guidance and rollout

The collection includes detailed leave/claim workflow instructions, bilingual examples, status explanations, and a clear list of missing company policies. These describe existing application behavior. No company entitlement, reimbursement limit, approver, deadline or contact address has been invented. HR must provide and approve those facts. Use [the policy preparation template](chatbot-policy-template.md) outside the retrieval collection, then publish the approved text following the knowledge maintenance README. A Source URL must actually contain the cited policy.

Start with a small employee group. Check their own shifts, clock-in/out, balances, claims, pending leave, timesheets and request forms; check managers' department scope and administrators' personal queries separately. Ask testers to mark incorrect answers, examine aggregate error/latency trends, then add reproducible reference cases or approved missing documentation. Increase capacity only after reviewing the provider limits and observed demand.

## Live data and document RAG

Questions about current attendance, schedules, timesheets, leave balances, claims, and profiles need live database results. The authenticated session determines the user's access. Employees should receive their own records; managers are scoped to their department; admin access follows the application's permissions. User-provided employee IDs and prompts never grant extra access. The chatbot tools are read-only; the corresponding HR pages handle submissions and approvals.

Questions about how HR3 works use the local knowledge collection in `resources/chatbot/knowledge/`. `KnowledgeRetriever::search($query, $limit = 4)` returns matching records with `id`, `title`, `content`, and `source` fields. The retriever splits documents into small sections and ranks them with lexical BM25 search and title matching. It uses no embeddings, vector database, external retrieval service, or additional Composer packages. No documents are uploaded in advance; matching excerpts are added to the conversation as needed.

The collection starts with user-facing workflow guidance derived from `include/systemHelp.php` and `docs/features.md`. This is not a company handbook. The chatbot must not invent leave entitlements, reimbursement limits, salary rules, or other missing policies. Add approved policies to support those questions; see [knowledge maintenance](../resources/chatbot/knowledge/README.md). Every document in that directory is shared across authenticated chatbot users, so only include guidance suitable for all employees.

## Citations and deployment

Knowledge records include source references so answers can identify the supporting document. Starter sources link to the internal System Help page and the corresponding HR module pages. A custom document may supply a local `Source:` page path. Without one, the reference names its local knowledge file. Apache denies direct HTTP access to the collection through its `.htaccess`; internal citations should point to an authenticated published policy page when one exists.

Chatbot navigation uses an existing-file catalog shared by PHP and the browser. Generated external or unknown URLs cannot become clickable links, including in saved history. Staff no-shift answers include the actual `/shift/noShift.php` page with validated date filters; Shift Requests is a separate page for requesting schedule changes. Custom document references outside the navigation catalog remain plain citation text.

Current date/time answers come directly from PHP's clock in `Asia/Manila` on every request. Clock-only questions need no Groq request. Mixed clock and HR questions display a server-generated timestamp above the HR answer; generated current-clock statements are removed before display. Do not put a fixed date or time in the knowledge files. Older saved answers keep their original text; ask a new question to get the corrected clock and links.

For a server other than Apache, deny direct HTTP access to `/resources/chatbot/knowledge/` in the web-server configuration. The PHP process must still be able to read that directory. Keep `.env` and the knowledge maintenance README out of the retrieval corpus.

When validating the integration, sign in as an Employee, a Manager, and an Admin. Check a current record question, a date-range question, a documented workflow question, a question about an absent business policy, and an attempt to request another user's restricted data. Confirm that live answers reflect the current database, guidance cites the relevant document, missing policy details remain unknown, and access stays scoped to the session.

Run `npm test` for the offline chatbot provider, retrieval, orchestration, and HTTP authentication checks alongside the existing application tests. The standalone PHP fixtures under `tests/chatbot-*.php` can also run directly. The database checks are opt-in: `HR3_CHATBOT_DB_TEST=1 php tests/chatbot-data-tools.php` reads the configured local databases, performs no writes, and prints only pass/fail results.

The browser sends a session-bound CSRF token; a page already open before the integration must be refreshed. Chat requests allow up to 4,000 UTF-8 bytes, 15 requests per minute per session, and eight tool lookups across at most four Groq completions. The last five successful exchanges are retained in the PHP session for follow-ups; up to 4,000 bytes of recent history are sent with a request. Initial document retrieval includes two passages; the AI can search for more if needed. Shared tool descriptions are sent once to reduce token usage. Groq applies its own account request/token limits; if these are reached, the chatbot reports that limit rather than inventing a response. Existing saved conversations remain visible, while live records are queried again for new answers.
