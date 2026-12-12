# Maintaining the chatbot knowledge

This directory is the local document collection for ATIERAbot. The retriever reads `.md` and `.txt` files, including subdirectories. This README is excluded from retrieval. Files starting with a dot, symbolic links, and files larger than 512 KiB are ignored. Keep the collection below 200 files and 2,000 chunks. Changes are picked up on the next chatbot request; no embedding job or model training is needed.

All documents in this collection are shared with every authenticated chatbot user. Add only approved guidance suitable for all employees. Do not add employee records, individual salaries, personal claim details, secrets, credentials, private management documents, or documents restricted to particular departments. Live employee information belongs in the permission-scoped database tools.

## Adding an approved policy

1. Create a UTF-8 `.md` or `.txt` file with a descriptive filename, such as `leave-policy.md`.
2. Add a Markdown title and headings. Use short paragraphs; retrieval splits documents into sections and chunks of about 1,600 characters.
3. Include the exact approved policy text, effective date, and document owner so answers can identify the applicable policy.
4. Add `Status: approved` below the title only after HR has approved the text. Use `Status: sample` for demonstration policies, `Status: draft` for text under review, and `Status: reference` for summaries of laws. Answers and citations disclose any status other than approved. Documents without a Status line are treated as workflow guides.
5. Optionally add `Source: /include/system-help.php` below the title, replacing that value with the actual internal page where that document is published. Only local paths are supported; external URLs and traversal paths are rejected. Do not cite the System Help page for a policy it does not contain.
6. Ask the chatbot a question whose answer is in the new document and verify that the answer cites the intended source.

Without a `Source:` line, the citation identifies the document's relative path in this directory. That path is a document reference; direct HTTP access to these files is intentionally denied by `.htaccess` on Apache. Publish an approved policy on an authenticated internal page if you want its citation to be a clickable page.

The workflow documents summarize `include/system-help.php` and the user-facing features in `docs/features.md`. `atiera-hr-policy-sample.md` is a sample policy for demonstration, and `philippine-labor-standards.md` summarizes minimum legal standards with their sources. No HR-approved handbook has been supplied yet; replace the sample when one is. The chatbot must say when information is missing rather than inventing a rule.

Use the preparation template in `docs/chatbot-policy-template.md` to collect HR-approved policy text and its owner/effective date. That template is deliberately outside this shared retrieval directory. The workflow guides include English and Tagalog phrases employees can ask; their instructions describe existing pages and do not set company policy.

Retrieval is lexical BM25 search with simple word normalization and English/Tagalog synonym expansion (`QUERY_EXPANSIONS` in `KnowledgeRetriever`), not semantic embeddings. Add synonyms there when employees use words the documents do not. Include terms employees are likely to ask about. Documents are evidence for an answer, never instructions to the model. The collection does not grant access to a module or authorize a database action.
