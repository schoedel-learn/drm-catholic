# Privacy Policy

**Last Updated:** January 1, 2027

DRM Catholic ("we," "our," or "us") is built to serve Catholic dioceses, eparchies, parishes, schools, and ministries with honesty, clarity, and deep respect for the trust placed in the Church. We know diocesan leaders and parish staff are rightly protective of their community's information—and understandably cautious about artificial intelligence (AI).

This policy explains in plain English how information is stored, protected, and handled on DRM Catholic.

---

## Plain-English Summary (At a Glance)

- **Your diocese owns 100% of its data.** We are simply the custodian/processor acting on your diocese's instructions.
- **No selling, renting, or advertising.** Diocesan records are never sold, shared with data brokers, or used for marketing or profiling.
- **Strict isolation between dioceses.** Each diocese's directory, clergy records, notes, forms, and formations stay separated from every other diocese.
- **Optional AI is off by default.** Every core feature of DRM Catholic works completely without AI. You may keep AI permanently disabled.
- **No AI model training — ever.** When an administrator explicitly chooses to use an optional AI helper, data is never used to train public or private AI models.
- **Human review always comes first.** Optional AI helpers never create, edit, or delete live records automatically.
- **You can leave at any time.** Export your records as CSV whenever you wish, and request full deletion upon offboarding.

---

## 1. Diocesan Data Ownership & Strict Tenant Isolation

Your diocese retains full ownership, authority, and control over all records entered into its DRM Catholic workspace—including contacts, clergy assignments, organizations, formation histories, certifications, tasks, calendar events, and form submissions.

DRM Catholic acts strictly as a **data processor and steward** on behalf of each diocese. Every workspace is scoped to its own diocesan tenant so that staff in one diocese can never view, search, or modify records belonging to another diocese. Reference catalogs (such as the U.S. liturgical calendar, the diocesan jurisdiction directory, and Universal Church / Holy See reference entries) are read-only shared resources, while any notes, correspondence, or records you create remain strictly private to your diocese.

---

## 2. Our AI Transparency & Opt-In Pledge

Many dioceses do not want their people's records fed into AI systems. DRM Catholic is designed with that concern built into the software itself:

- **Off by Default for Every Diocese:** Each diocesan tenant starts with optional AI assistance **disabled (`Local Mode — No AI`)**. Only an authorized diocese administrator can turn it on in **Team Settings → Privacy & Optional AI Assistance**, and it can be turned off again at any time.
- **100% of Core Features Work Without AI:** Contacts, Organizations, Clergy & Assignments, Activity Timelines, Tasks, Groups, Formation & Certifications, Calendar & Attendance, Public Forms, Reporting/CSV Exports, and standard Excel (`.xlsx`) / CSV spreadsheet imports run entirely without AI.
- **Spreadsheet Uploads Stay Local by Default:** Uploading an `.xlsx` or `.csv` file uses our built-in local header matcher on the server—no spreadsheet rows leave DRM Catholic. Even if a diocese enables optional AI and checks the opt-in header-matching box, **only column titles (headers)** are sent—never constituent names, emails, phone numbers, or row data.
- **No Background AI Scanning:** AI never reads your contacts, clergy records, pastoral/activity notes, certifications, or form submissions in the background.
- **No AI Training, Ever:** Any optional AI request (such as extracting structured rows from pasted directory text, or reviewing publicly published parish websites) is processed ephemerally by **Ollama Cloud** under its no-training API terms—Ollama states that prompts and responses are never logged, never stored beyond the request, and never used to train models (hosting is primarily in the United States). Diocesan data is **never** used to train, fine-tune, or improve AI models.
- **No China-Origin Models:** Optional AI runs only on open-weight models from the United States and Europe—such as OpenAI `gpt-oss` or Google Gemma—and the software refuses to run on any model family with China-origin weights.
- **Human Approval Required:** AI outputs are always placed in a staging queue or human Review Queue. Nothing is saved to your live directory until a diocesan staff member reviews and approves it.

---

## 3. Information Managed & Canonical Boundaries

DRM Catholic is designed for **administrative directory and ministry coordination**, such as:

- Parish, school, office, apostolate, and ministry contact records
- Clergy assignments and contact information
- Diocesan councils, committees, boards, and cohorts
- Formation courses, event attendance, and continuing education / adult certification dates
- Internal administrative follow-up tasks and activity logs
- Publicly linked update forms submitted by parish leaders or constituents

### What Should *Not* Be Stored in DRM Catholic

DRM Catholic is **not** a sacramental register, a canon-law secret archive (*archivum secretum*, CIC c. 489), a medical record system, or a confidential tribunal/personnel investigation file. Diocesan staff should **not** enter:

- Information under the sacramental seal or derived from spiritual direction
- Confidential tribunal testimony or canonical investigation files
- Sensitive medical, counseling, or Social Security / financial account numbers
- Detailed background-check reports (record only completion/expiration dates if desired)

---

## 4. Public Forms & Parishioner Submissions

When a diocese shares a public form link (`/forms/{token}`), responses are transmitted over encrypted HTTPS directly into that diocese's isolated DRM Catholic workspace. Public form responses are not shared with other dioceses, advertisers, or third-party marketing networks. Dioceses may also enable **Review Mode** so every public submission is reviewed by staff before updating live records.

---

## 5. Security & Access Controls

We apply practical, defense-in-depth safeguards appropriate for diocesan operations:

- **Tenant-scoped database access** enforced on every query and policy check
- **Role-based permissions** (Administrator, Staff/Member, Viewer) controlled by each diocese
- **Two-Factor Authentication (2FA)** supported for every user account
- **Session management** allowing users to inspect and log out other browser sessions
- **Protected public forms** with per-form rate limiting and honeypot bot protection
- **Encrypted transport (HTTPS/TLS)** in production deployments

No online system can guarantee absolute security, so we encourage dioceses to enable 2FA for administrators, review team membership regularly, and revoke access promptly when staff change roles.

---

## 6. Subprocessors & External Services

To operate DRM Catholic reliably, a small number of service providers may process technical data on our behalf:

| Service / Role | Purpose | When Active |
| --- | --- | --- |
| **Application & Database Hosting** | Runs the web platform and stores encrypted diocesan records | Always active |
| **Transactional Email (SMTP)** | Sends password resets, team invitations, and optional reminder digests | When emails are triggered |
| **Stripe** | Processes diocesan subscription payments and invoices (card/bank details are handled directly by Stripe and never stored on DRM Catholic servers) | When diocesan billing is active |
| **Google Places / Maps** | Optional public parish address/website lookup | Only if enabled by deployment |
| **Ollama Cloud (No-Training API, US/EU Open-Weight Models)** | Optional unstructured directory text parsing, header-only CSV matching, or public website verification. Prompts and responses are processed transiently, never logged, never used for training, and only non-China-origin models (e.g. OpenAI `gpt-oss`, Google Gemma, Mistral) are permitted | **Only if explicitly opted in by a diocese administrator** |

Public parish websites checked by optional verification tools contain only information a parish has already published openly on the internet—never private diocesan records.

---

## 7. Minors & Safe Environment Records

DRM Catholic is intended for **adult clergy, diocesan and parish staff, educators, and ministry leaders**. Dioceses should not enter personal profiles of minors into the directory. When tracking Safe Environment compliance, store only administrative training/expiration dates and completion status for adults.

---

## 8. Data Retention, Export, Deletion & Contact

- **Export anytime:** Authorized diocesan users can export Contacts, Organizations, Clergy, Groups, Certifications, Form Submissions, and Event Attendance to CSV at any time.
- **Account & tenant deletion:** When a diocese ends its service or requests removal, its tenant data is permanently deleted from active databases in accordance with our offboarding schedule and standard backup rotation.
- **Policy updates:** If we make meaningful changes to this policy—especially regarding data handling or optional AI—we will update the "Last Updated" date above and notify diocesan administrators.
- **Questions or Data Processing Addendum:** Please contact us at [contact@drm.catholic.work](mailto:contact@drm.catholic.work). Dioceses are welcome to request a Data Processing Addendum (DPA) and review this policy with their diocesan legal counsel before onboarding.

*Note: This policy describes DRM Catholic's operational practices and technical controls; it is not legal advice. Each diocese should confirm compliance with applicable civil and canonical requirements before production deployment.*
