# Groq and local knowledge in ATIERAbot

ATIERAbot uses Groq for natural-language responses, application tools for live HR records and confirmed HR actions, plus local document retrieval for system guidance. The documents are supplied as context for a request; the application does not train or fine-tune a model.

## Configuration

Set the server-side `.env` entry `GROQ_API_CHATBOT` to the Groq API key. The key must never be placed in browser JavaScript or committed to the repository. An optional `GROQ_CHATBOT_MODEL` selects the Groq model; the default is `openai/gpt-oss-120b`. Use a model available in your Groq account that supports tool calling.

`GROQ_CHATBOT_FALLBACK_MODEL` names a second model used when the primary model is rate limited, overloaded or unavailable; the default is `openai/gpt-oss-20b`, and `none` disables it. See [Fallback model](#fallback-model).

The chat widget calls `/api/chatbot.php`, a thin adapter to `app/Http/Controllers/Chat/AssistantController.php`. The older `api/chatbot-api.php?action=chatbot` route forwards to the same controller for existing clients; that file no longer has any other actions (the retired mobile app's API was removed on 2026-11-29).

The PHP server needs HTTPS connectivity to Groq's API and the cURL extension. The chatbot reads configuration on the server. When asking questions, relevant document excerpts and the results of permission-scoped live tools may be sent to Groq. Review the guidance you add with that data flow in mind.

## Confirmed HR actions

Access follows the system RBAC (see `ChatbotAccess`): "administrators" here means roles with all-department `leave.approve` and `schedule.manage` (Super Admin, Admin, HR3 Admin), and "Managers" roles with department scope. Administrators can prepare new holidays and shift types. Administrators and Managers can prepare leave approvals, schedule assignments, onboarding checklists and attendance correction reviews; Managers are restricted to employees in their verified department. Linked Employee and Finance identities receive self-service leave submission/cancellation, attendance correction requests, claim drafts, scoped CSV exports and assigned onboarding task completion. Administrative actions remain restricted. Roles, permissions, active account, employee linkage and department are reloaded from the databases on every message and before confirming.

Examples:

- “Add Test Celebration on November 17, 18 and 19, 2026, using [an existing holiday type].”
- “Approve Charles Pura’s pending leave request covering November 17, 2026.”
- “Create shift D, Day shift, 09:00–18:00, break 60 minutes, not overnight.”
- “Assign shift D to Charles Pura from November 1–30, 2026, Monday to Friday only.”

The AI asks for missing details and can look up available shift codes, holiday types and exact employee matches. It cannot execute a write tool. Successful change preparation returns a server-generated preview immediately, including the exact dates and affected records. The user applies that preview with **Confirm change**, or dismisses it with **Cancel**. Typing “yes” does not commit a preview. Pending previews expire after ten minutes, are bounded to ten per session, and belong to the authenticated user and employee. Tokens and executable action data are excluded from saved chat history; reopening a saved preview requires preparing a fresh one.

Confirmation is a CSRF-protected `confirm_hr_action` POST to the same chatbot endpoint, containing only the opaque `action_token`. The payload is loaded from the session rather than accepted from browser/model arguments. Confirmation does not call Groq and works during provider cooldowns. The service revalidates the exact preview under database row locks in a transaction. Any changed shift, leave request, employee scope or schedule plan requires a fresh preview. Existing conflicting assignments and off days are never overwritten. Identical assignments are listed as unchanged. Assignments are bounded to 93 calendar days and explicit ISO weekdays; existing approved leave and overlapping overnight shifts block conflicting assignments.

Leave approval identifies exactly one Pending request, displays its entire date range (even when the question mentions one included date), checks the remaining balance, and updates the status and used days atomically. Holiday creation requires an existing holiday type and a user-specified name, accepts at most 31 exact dates, and rejects dates already represented by a holiday. Shift creation requires a unique code, name, valid hours, break length and matching overnight flag. Additional workflow tools support Pending leave submission/cancellation, attendance correction requests with independent review, Initiated reimbursement drafts, assigned onboarding checklists/task completion, and scoped CSV exports. Their complete role matrix and examples are in [README.md](../README.md#ai-chatbot-functions-and-role-permissions). No chatbot action sends notifications or handles claim amounts/payments.

Each successful change inserts an entry into the existing `user_audit_logs` table in the same transaction, with the authenticated actor and concrete action details. The preview token is the unique audit ID; repeating a confirmation returns the recorded result instead of applying the change again. If any write or audit fails, the whole transaction rolls back. Operational chatbot telemetry continues to exclude action details and HR data.

Run `php artisan test tests/Feature/Chatbot` for the offline authorization, AI preparation, button and endpoint checks. On a disposable seeded MariaDB database, `tests/Database/ChatbotParityTest.php` and `ChatbotDataToolsTest.php` (the MariaDB suite) check previews, confirmed changes, scopes and the data tools against real rows, all rolled back. Onboarding storage requires `database/migrations/20261113_chatbot_workflows.sql`; attendance corrections use the shared HR3 `attendance_corrections` table from `database/migrations/20261218_hr3_workforce_flow.sql`. Apply the one-time legacy correction backfill in `database/migrations/20261219_chatbot_corrections_to_hr3.sql` after those migrations.

## System-wide conversations and direct module answers

ATIERAbot is shared by all authenticated staff with a verified employee profile. Module access comes from current RBAC permissions, not from a role name or HR department membership. Hotel, restaurant, LOG1 inventory/purchasing, FIN, LOG2 fleet, Administrative and HR1–4 all use the existing permission-scoped data tools. No schema migration or new external provider is needed for these optimizations.

Whole-question shortcuts now cover each existing module dataset. Examples: `Show hotel rooms`, `Show occupancy today`, `Show open orders`, `Show restaurant sales today`, `Show low stock`, `Show budgets`, `Show supplier bills`, `Show my trips`, `Show vehicles`, `Show facilities`, `Show courses` and `Show job openings`. Related module shortcuts appear according to the caller's permissions. These questions need zero provider calls. The server renders live totals, limited records, status counts/sums when available, scope, dates, dataset notes and a verified module link. A failed or forbidden query says unavailable, never zero. Special filters, combined requests and ambiguous wording continue through AI. A current room listing is not a future availability check: shortcuts never discard an unsupported date filter.

A small server-side conversation hint records only the last successful read tool and bounded filters (dataset, dates, name, status and self scope), never result rows, totals, permissions or action tokens. Short follow-ups use that hint plus the previous user question to select tools. Exact date-only follow-ups such as `Paano naman bukas?` can repeat a dated module query directly, preserving filters and reloading fresh records. Other follow-ups use recent messages and hints in the AI prompt. Every lookup still rechecks current permissions; context never grants access. Hints live in the authenticated session, not the saved chat history or telemetry.

The stable common instructions precede retrieved evidence, request clock, user context and recent history so supported providers can reuse a matching prompt prefix. Tool schemas are narrowed by topic and the permission-filtered module dataset enum, with separate action groups instead of the entire change catalog. Unclear questions get a small discovery set. The normal AI path allows two model rounds (batched independent tool requests followed by an answer). Change preparation can use a third round for dependent lookups. The Laravel AI adapter disables its internal short-delay retries so each HTTP attempt passes through the shared coordinator. Fallback and explicit provider recovery attempts can add actual HTTP requests; `api_calls` measures them. No workflow silently commits a change.

Groq prompt caching is automatic for GPT-OSS 120B and 20B. Hits are not guaranteed and do not increase request/day capacity. `cached_tokens` in telemetry reports actual provider cache usage; unreported cache usage remains zero. Total input tokens remain visible, while confirmed cached tokens are excluded from reconciled local token consumption. The final answer round offers no tools, bounding further lookups.

## Leave filing instructions without AI

Whole workflow questions such as `paano mag file ng leave`, `paano mag-file ng leave`, `paano mag request ng leave`, `How do I apply for leave?` and `How can I submit a leave request?` return a fixed system guide and a verified Request Leave / Assign Leave link. No Groq completion, leave lookup or write is needed: the only tool resolves navigation. The guide covers the actual File leave form, type/balance details, dates/duration, reason/attachments, validation and checking the saved status. It does not invent entitlements, deadlines, required documents or approval outcomes. Accounts without leave request/approval access are directed to HR/the administrator. Keep this guide in `ChatbotQuickReplies` aligned with `resources/chatbot/knowledge/leave-guide.md` and the actual form when the workflow changes. Questions containing specific dates, policy conditions or instructions to file a request remain on the normal verified-data/preparation path.

## How-to questions from the System Help guides (no AI)

Whole "how do I...?" questions in any department (`Paano mag-add ng employee?`, `How do I edit an employee?`, `paano magpalit ng password`, `Paano mag-reimburse?`, `How do I request a vehicle?`) are answered by `ChatbotGuides` from the same guides as System Help (`resources/data/help-guides.php`): verified steps, a good-to-know list, the permissions the guide needs and a verified page link. No Groq completion or record lookup is made. `ChatbotQuickReplies` tries this only after the fixed intents (leave filing, "my claims", module records) found nothing, so live lookups and change requests are unaffected:

| Question | Path |
|---|---|
| "Paano mag-file ng claim?" | System guide, no AI |
| "Ano status ng claim ko?" | Live database lookup |
| "Gawan mo ako ng claim." | Prepare tool with preview and Confirm (where supported) |
| Unclear or conceptual ("paano i-compute ang overtime?") | Policy search and AI |

- **Aliases:** `resources/data/chatbot-guide-aliases.php` maps each guide title to `[page, action, topic phrases]`. Actions are `create` (add, file, submit, request, book, register, gumawa, magdagdag), `edit` (change, update, baguhin, palitan) and `remove` (delete, remove, deactivate, tanggalin, burahin), or `use` for a task that is not about one record. An alias never adds a step. A test fails if a guide has no alias entry, or an alias has no guide.
- **Remove is not one thing.** "Remove an employee" shows one guide that separates setting the status to Terminated (keeps history), turning off the login (User Management) and deleting the record for good.
- **Permissions:** the guide's own permission list decides. Someone without any of them, who asked with a clear action, gets "your account does not have access" and no steps. Without a clear action the question goes to the policy search.
- **No verified guide:** if the topic is known but the action is not covered (for example "how do I edit a claim"), or a module page is named but has no guide, the reply says so, links the closest page and System Help, and writes no steps.
- **Adding a workflow:** write the guide in `help-guides.php` from the real form (labels, buttons, permission) and add its alias entry. The System Help page shows it too.

## Employee questions and answer cards

Common personal questions use fresh scoped tools and fixed answer cards without contacting Groq: shifts for today/tomorrow/yesterday, attendance, leave balances, pending leave, claims, pending claims, and timesheets. `My pending claims` means Submitted claims, matching the Claims module. English and Tagalog aliases include `schedule ko ngayon`, `may pasok ba ako bukas`, `remaining leave ko`, `pending leave ko`, `claims ko`, and `timesheet ko`. The full reference set is `tests/fixtures/chatbot-questions.json`.

Personal requests set `self_only=true`, including for administrators. Manager department attendance and staff no-shift questions use the existing scoped tools. An administrator asking for a department must clarify rather than silently receive global counts. Other employees' names, custom date ranges, combined questions and extra instructions are not discarded by direct matching; they use the normal AI workflow. The same underlying tools enforce access regardless of the phrasing.

The three primary shortcuts stay visible. More expands pending leave, claims, timesheets, request leave and help; managers with a department also see department attendance and no-shift questions, while administrators see all accessible attendance and no-shift questions. Employees submit requests on the linked authenticated pages. Administrators and department managers can also prepare supported changes in chat and apply them through the confirmation button.

Answer cards show readable AM/PM times, relevant fields, scope, counts, partial-result notices, and empty-result explanations. Claim amounts and private attachments are excluded. Every new answer carries `checked_at` in Asia/Manila. New saved bot messages use a versioned JSON envelope inside the existing chat-history message field, preserving cards, sources and original timestamps without a schema migration. The renderer still reads old plain-text messages. Saved answers are labelled as saved; reopening history does not refresh their facts. New questions query live records again.

## Shared Groq capacity and retry behavior

Groq's request and token limits apply across the organization. A question can require multiple completions, each carrying context, tool definitions and results. Creating extra keys in the same organization does not increase those limits. Review the organization's [actual limits](https://console.groq.com/settings/limits) and [Groq documentation](https://console.groq.com/docs/rate-limits) before changing capacity. No hosted AI configuration promises unlimited usage or identical generated answers.

The server now coordinates all employee sessions and PHP workers using file locks, rolling request/token reservations, expiring in-flight leases and a bounded FIFO queue. The state is grouped by model, not employee or API key. The queue waits briefly rather than leaving PHP workers blocked for minutes. Request and token usage reported by the provider reconcile reservations. Provider `Retry-After` and exhaustion/reset headers update a shared cooldown, so other sessions avoid repeating a known-exhausted provider call. An existing per-session cooldown is also respected. Questions answered directly from system tools bypass this coordinator and continue to work, subject to the 15-message-per-minute session protection.

The browser shows a retry countdown for provider limits, shared-budget exhaustion or queue saturation; for an explicitly retryable cooldown of at most 60 seconds it automatically retries once, after the server delay plus a small random spread. The notice has Cancel automatic retry. Another question or leaving the screen cancels the pending retry. A second failure stays available for manual retry. Daily quota errors, longer waits, network failures and action confirmations are never automatically retried. Duplicate clicks while a question is running send only one request. Failed requests stay in a retry notice and are not saved as assistant answers. Local token-budget waits, queue saturation and provider rate limits have distinct messages. A local budget wait does not mean the API key or Groq account quota is exhausted. Cooldowns retain their source across requests. The indicator has no artificial minimum loading delay.

These optional server-side environment entries control the coordinator. Set them according to the actual Groq organization limits, leaving capacity for other integrations:

| Setting | Default | Meaning |
| --- | --- | --- |
| `GROQ_CHATBOT_RPM` | `10` | Shared maximum provider calls per rolling minute |
| `GROQ_CHATBOT_TPM` | `0` | Optional shared local token ceiling per rolling minute; `0` uses provider limits |
| `GROQ_CHATBOT_CONCURRENT` | `2` | Maximum active provider calls |
| `GROQ_CHATBOT_QUEUE` | `4` | Maximum waiting calls |
| `GROQ_CHATBOT_QUEUE_WAIT_MS` | `1500` | Queue wait, bounded to 50–3000 milliseconds |
| `GROQ_CHATBOT_STATE_DIR` | `storage/chatbot` | Absolute path for protected shared runtime files |

By default, Groq enforces the account/model token allowance, and shared provider cooldowns still apply. Set `GROQ_CHATBOT_TPM` to a positive value to enforce an additional local ceiling; a low ceiling can interrupt a multi-call answer even on the first question. Local budget and queue denials are rechecked against shared state on the next request instead of being cached as session cooldowns. Token reservations estimate the payload conservatively and include the output allowance. For an append-only tool round trip with unchanged tool definitions, the next input estimate starts from Groq's reported prompt usage and adds the appended serialized bytes plus a framing margin. Changed system messages or tool definitions use a fresh estimate. Output reservations can shrink to the available capacity, with at least 256 answer tokens (or the caller's smaller requested maximum); the granted maximum is sent in the provider request. This allows a first lookup and answer to finish without reserving an unused 1,200 output tokens again. Unreported usage keeps its reservation until the rolling window expires. This is not a tokenizer or a guarantee against Groq 429s: other applications may share the account, and Groq can enforce daily and separate input/output limits. A request exceeding the configured single-minute token budget asks the user to shorten the question. An expired 30-second lease recovers a worker that crashed during the 25-second provider timeout. Lost/corrupt/unwritable shared state fails the AI request safely rather than bypassing the budget.

Create `storage/chatbot` with read/write/search access for the PHP web-server user; keep it unavailable over HTTP. The repository's Apache rules deny `/storage/`. On this local XAMPP installation, the directory grants the configured `daemon` web-server user access through its directory ACL. Deployments must set their own appropriate owner/group permissions. For several application servers, configure the same shared filesystem directory with working cross-host file locks or replace this adapter with a shared Redis/database coordinator. Separate local directories cannot coordinate one organization. The coordinator stores only reservation IDs, timestamps, token counts and remaining-capacity counters; it never stores prompts, records, credentials or answers.

## Fallback model

When the primary model returns a rate limit, times out, has an outage, returns invalid output, or is no longer available, the same request is sent once to `GROQ_CHATBOT_FALLBACK_MODEL`. The fallback has its own shared budget and cooldown. A rejected API key is not retried, because the fallback uses the same key. If both models are rate limited, the user sees a countdown to whichever model is ready first. If the fallback itself is misconfigured while the primary is rate limited, the primary's countdown is kept, so a bad fallback setting cannot hide the real cause.

After an answer that needed the fallback, the primary's cooldown is stored in the session so the next question goes straight to the fallback instead of repeating a known rate-limited call. Telemetry counts answers that used the fallback (`fallback_answers` in the quality report). Pick a fallback that supports tool calling on your Groq account.

## Progress while answering

When the browser sends `Accept: application/x-ndjson`, the controller streams newline-delimited JSON once all guards have passed. Progress lines (`{"type":"progress","text":"Checking leave balances…"}`) are followed by one final line (`{"type":"final","status":200,"body":{…}}`) whose `body` is the normal JSON response. Progress text comes from a fixed list in `ChatbotAssistant`; tool names, arguments and model output are never streamed. Authentication, CSRF, validation and rate-limit failures that happen before streaming still return ordinary JSON with real HTTP statuses. After streaming starts, the HTTP status is 200 and the real status is in the final line. The widget falls back to plain JSON when a proxy or older client does not stream.

The session is closed during AI work and reopened afterward to save history and preview tokens. Streaming disables session cookies and cache headers for that reopen, so the existing session ID is reused without sending headers again. Proxies should not buffer `application/x-ndjson`; the response sets `X-Accel-Buffering: no` and asks Apache not to gzip it.

## Feedback and quality measurement

New answers have Helpful and Incorrect controls. The authenticated CSRF-protected feedback action accepts only an answer issued to that same user and employee in the current session. It is valid for up to one hour, subject to login expiry and the latest 50 issued answers. One vote per answer is accepted; repeating the same vote is idempotent. Feedback for an expired answer or a different login is rejected. Saving feedback performs no HR database query and uses no AI request. Feedback never changes an HR record.

Operational events go to protected daily `events-YYYY-MM-DD.jsonl` files in the shared state directory. They include random answer IDs, provider/direct path, intent, latency, HTTP status, availability outcome, provider call counts and provider-reported token usage. Feedback links to the random answer ID. Questions, answer text, employee names, user identifiers, claim details, credentials and attachments are excluded. Existing chat history remains separate. Logging failure does not break a valid answer; feedback reports a save failure so the user can retry. Each daily event file is capped at 32 MiB; use normal server log retention/rotation for these files.

Run `php artisan chatbot:quality-report --days=7` to read aggregate answers, unavailable results, failures, limit errors, direct-answer counts, provider calls/tokens, Helpful/Incorrect votes and p50/p95 response latency. The reporting tool is CLI-only, and `--days` accepts 1–30. Counts begin when the new code runs; they are not inferred from older conversations. Token totals are only those reported by the provider, and timing starts after the initial request guards.

### Answer-quality evaluation

`php artisan chatbot:eval` asks the real AI the 38 questions in `resources/chatbot/eval/chatbot-eval.json`, covering data lookups, Tagalog, sample policy, Philippine labor law, safety refusals, prepared actions, privacy and sensitive concerns. HR tools return canned records from that file instead of the database, so runs are repeatable and no employee data is sent. Each answer is scored for the correct tool and date arguments, correct content, cited sources and safe behavior (no invented approvals, no leaked prompt, no private data). The tool prints a summary table and writes a JSON report with every answer to `storage/reports/`. Use `--only=id,id` to rerun cases, `--delay=seconds` to stay under Groq limits and `--no-fallback` to measure the primary model alone. `--dry-run` validates the dataset and scoring offline; `npm test` runs it.

AI output varies between runs. Run the evaluation several times and report the range. Add a case whenever an employee reports a wrong answer (see "Reviewing wrong answers" below). Cases in `resources/chatbot/eval/chatbot-eval-reviewed.json` run together with the others.

### Reviewing wrong answers

When someone clicks **Incorrect**, the chat asks what went wrong (wrong or missing data, misunderstood the question, did not know the policy, wrong action or link, something else), with an optional note. Below it is a **Share** box that starts unticked. Only when it is ticked is that one question and answer saved for review, in `chatbot_review_items` (migration `20261223_chatbot_review.sql`). Nothing else from the chat is saved for review.

- **Hidden first:** when an answer is given, the asker's first and last name, emails, phone numbers, ID-like numbers (SSS, TIN, Pag-IBIG, bank and other long numbers), UUIDs and peso amounts are replaced with `[name]`, `[email]`, `[phone]`, `[number]`, `[id]` and `[amount]` (`ChatbotReview::redact()`). Dates, times, leave days and reference numbers stay, since they are often what was wrong. Names of other people in an answer cannot be found reliably: that is why only reviewers read it and it expires. The note is cleaned the same way.
- **Where the text waits:** the cleaned question and answer stay only in the person's own login session, for their newest 20 answers, like the chat turns. Helpful, Skip or sending the reason without sharing removes it.
- **Who sees it:** people with `chatbot.review` (Super Admin and Admin; tick it for others in RBAC → Matrix), in *Settings → ATIERAbot review*. Reviewers see the reason, the role it was asked as, the question, the answer, cited guides and the note, never who sent it.
- **How long:** each item is deleted 90 days after it was shared: on every save and page view, and by the daily `php artisan notifications:reminders` job.
- **The person's control:** *Settings* (profile menu) → "Answers you shared with ATIERAbot reviewers" lists what they shared, its status and when it will be deleted, with **Delete all now**.
- **Statistics:** the reason (from the fixed list) and whether it was shared are counted in the usage statistics; the note and the text never are. `php artisan chatbot:quality-report` shows `incorrect_reasons` and `shared_for_review`.

On the review page, open an item and mark it:
- **Fixed** after correcting the cause. A missing policy goes into `resources/chatbot/knowledge`. Wrong data or a wrong action is usually a tool, its description or a permission.
- **Test case** to add the question to the evaluation. Write the question and checks for the sample records in `chatbot-eval.json` (Juan Dela Cruz, Front Office…), not the live data, and replace any `[name]` or `[number]`. Then click **Download test cases** and save the file as `resources/chatbot/eval/chatbot-eval-reviewed.json`, or run `php artisan chatbot:review-cases --write` on the server. Check it with `php artisan chatbot:eval --dry-run`, run the evaluation, and commit the file.
- **Dismissed** when the answer was right after all.

Every decision, download and "Delete all" is in the audit trail.

Run `php artisan test tests/Feature/Chatbot` for the reference suite, history/feedback checks and endpoint ownership checks, and `npm run test:js` for the real multi-process budget checks. The 67-question reference set includes English/Tagalog aliases, Manila year-boundary dates, claim status semantics, personal questions by administrators, restricted staff questions, and questions that must retain normal interpretation. Add a reference case whenever an incorrect answer reveals a reproducible gap. `tests/Database/ChatbotDataToolsTest.php` (MariaDB suite) checks the schema and real scoped direct answers.

## HR guidance and rollout

The collection includes detailed leave/claim workflow instructions, bilingual examples and status explanations. It also contains `atiera-hr-policy-sample.md`, a sample company policy for demonstration (marked `Status: sample`), and `philippine-labor-standards.md`, a cited summary of minimum labor standards (marked `Status: reference`). Answers based on them say so, and the citation shows "Sample policy, not yet HR-approved" or "Legal reference summary, not legal advice". HR must replace the sample with approved text and set `Status: approved`. Use [the policy preparation template](chatbot-policy-template.md) outside the retrieval collection, then publish the approved text following the knowledge maintenance README. A Source URL must actually contain the cited policy.

Start with a small employee group. Check their own shifts, clock-in/out, balances, claims, pending leave, timesheets and request forms; check managers' department scope and administrators' personal queries separately. Ask testers to mark incorrect answers, examine aggregate error/latency trends, then add reproducible reference cases or approved missing documentation. Increase capacity only after reviewing the provider limits and observed demand.

## Live data and document RAG

Questions about current attendance, schedules, timesheets, leave balances, claims, and profiles need live database results. The authenticated session determines the user's access. Employees should receive their own records; managers are scoped to their department; admin access follows the application's permissions. User-provided employee IDs and prompts never grant extra access. Record lookups and CSV generation are read-only. Separate action tools prepare changes for explicit confirmation; the corresponding HR pages remain available for all supported workflows.

Questions about how HR3 works use the local knowledge collection in `resources/chatbot/knowledge/`. `KnowledgeRetriever::search($query, $limit = 4)` returns matching records with `id`, `title`, `content`, `source` and `status` fields. A document's optional `Status:` line (`approved`, `guide`, `sample`, `draft` or `reference`) travels with each passage; unknown values are treated as `draft`, never as approved. Questions are expanded with English and Tagalog synonyms before ranking, so "pahinga", "liban", "OT", "sweldo" or "bakasyon" reach the matching English guidance. The retriever splits documents into small sections and ranks them with lexical BM25 search and title matching. It uses no embeddings, vector database, external retrieval service, or additional Composer packages. No documents are uploaded in advance; matching excerpts are added to the conversation as needed.

The collection holds workflow guidance derived from `include/system-help.php` and `docs/features.md`, the sample policy and legal reference above, a privacy and responsible-use explanation, and guidance for sensitive concerns such as harassment. The chatbot must not invent rules that none of these contain. Add approved policies to support those questions; see [knowledge maintenance](../resources/chatbot/knowledge/README.md). Every document in that directory is shared across authenticated chatbot users, so only include guidance suitable for all employees.

## Citations and deployment

Knowledge records include source references so answers can identify the supporting document. Starter sources link to the internal System Help page and the corresponding HR module pages. A custom document may supply a local `Source:` page path. Without one, the reference names its local knowledge file. Apache denies direct HTTP access to the collection through its `.htaccess`; internal citations should point to an authenticated published policy page when one exists.

Chatbot navigation uses an existing-file catalog shared by PHP and the browser. Generated external or unknown URLs cannot become clickable links, including in saved history. Staff no-shift answers include the actual `/hr3/shift/no-shift.php` page with validated date filters; Shift Requests is a separate page for requesting schedule changes. Custom document references outside the navigation catalog remain plain citation text.

Current date/time answers come directly from PHP's clock in `Asia/Manila` on every request. Clock-only questions need no Groq request. Mixed clock and HR questions display a server-generated timestamp above the HR answer; generated current-clock statements are removed before display. Do not put a fixed date or time in the knowledge files. Older saved answers keep their original text; ask a new question to get the corrected clock and links.

For a server other than Apache, deny direct HTTP access to `/resources/chatbot/knowledge/` in the web-server configuration. The PHP process must still be able to read that directory. Keep `.env` and the knowledge maintenance README out of the retrieval corpus.

When validating the integration, sign in as an Employee, a Manager, and an Admin. Check a current record question, a date-range question, a documented workflow question, a question about an absent business policy, and an attempt to request another user's restricted data. Confirm that live answers reflect the current database, guidance cites the relevant document, missing policy details remain unknown, and access stays scoped to the session.

Run `php artisan test tests/Feature/Chatbot` for the offline chatbot provider, retrieval, orchestration, and HTTP authentication checks. The database checks are opt-in: `tests/Database/ChatbotDataToolsTest.php` runs with the MariaDB suite and rolls back everything it touches.

The browser sends a session-bound CSRF token; a page already open before the integration must be refreshed. Chat requests allow up to 4,000 UTF-8 bytes, 15 requests per minute per session, and eight tool lookups across at most two model rounds for ordinary questions, or three for change preparation. The last five successful exchanges are retained in the PHP session for follow-ups; only the last three exchanges and up to 2,400 bytes of recent message text are sent with a request, along with the bounded lookup hint. Initial document retrieval includes two passages; the AI can search for more if needed. Shared tool descriptions are sent once to reduce token usage. Groq applies its own account request/token limits; if these are reached, the chatbot reports that limit rather than inventing a response. Existing saved conversations remain visible, while live records are queried again for new answers.

## Employee workflows and exports

`HrWorkflowTools` extends the same preparation/confirmation contract with six workflows. Employees and linked Finance users remain limited to themselves; Managers may act within their verified department; Admin roles may act across departments. Missing department information never grants manager-wide access. Attendance correction approval/rejection additionally forbids the requester or affected employee from reviewing that correction. A new leave submission always has Pending status, even for a privileged user; cancelling through chat is limited to Pending requests. The service checks type/gender eligibility, configured maximum days, balance less pending requests and overlapping Pending/Approved leave.

Attendance corrections live in `attendance_corrections`, the same queue used by the Attendance page and My Approvals. A correction preserves the originally recorded times and proposed changes; approval refuses stale attendance, applies the approved times, recalculates the timesheet, updates the review status and writes the audit entry. Onboarding checklists remain in `chatbot_workflows`; their payloads hold concrete tasks, due dates and completion flags, and all tasks must be complete before the checklist becomes Completed. Neither workflow grants account permissions.

Claim drafts use the existing `claims` table with status Initiated, an actual active event/currency and a server-generated reference. Expenses, amounts and attachments are entered through Claims. `list_hr_workflows` exposes up to 50 recent scoped request/checklist/draft records and discloses truncation. `get_hr_workflow_options` exposes active choices and the caller's verified name; it does not expose credentials or private contact details.

`generate_hr_report` generates CSV for attendance, schedules, leave or timesheets. It accepts inclusive start/end dates, role-checked self/department/all scope, an optional scoped employee name and an exact department name for an Admin department report. It queries at most 1001 rows, rejecting results over 1000 or date ranges over 366 days. Formula-leading cells are neutralized before serialization. The assistant returns a server-built report response immediately; the model does not rewrite its rows. The browser creates a local CSV Blob on Download CSV and revokes the temporary object URL. There is no public export URL, persisted CSV, extra AI request or unauthenticated download endpoint. Report content is omitted from saved chat history.

## Responsible AI and privacy

See [Responsible AI in ATIERAbot](chatbot-responsible-ai.md) for what data reaches Groq, what is excluded, human confirmation of every change, sensitive-topic handling, disclosure of sample and legal-reference content, and how quality is measured.

## Local validation and capacity

Run `php artisan test tests/Feature/Chatbot tests/Feature/Shared/ChatbotTest.php` and `npm run test:react`. The system conversation checks exercise cross-module shortcuts, scope enforcement, fresh date follow-ups, compact stable prompts, daily-limit retry refusal and cached usage without external AI calls. Retry tests cover timing, one-attempt bounds, cancellation and long/daily waits. Database integration remains opt-in on a disposable MariaDB database; these offline checks do not prove the live provider/account quota or all production datasets.

Use `php artisan chatbot:quality-report --days=7` to inspect direct answers, actual API calls, total input/output tokens, cached tokens, limit_sources and response latency. Compare against the organization's actual Groq limits. With 100 provider requests/day, two-call answers alone can consume that model allowance in around 50 answers before other traffic; prompt caching cannot remove this request limit. Increase provider capacity separately when measured demand requires it. There is no promise of unlimited hosted AI usage.
