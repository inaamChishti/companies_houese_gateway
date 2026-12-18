# Data retention, recovery and audit trail policy

Status: proposed operational policy; production activation requires business/legal approval.

## Data classification

- Filing identity, imported accounts figures, disclosures, approvals, snapshots, generated iXBRL and submission packages: confidential financial and company filing records.
- Company authentication codes, presenter authentication values and API credentials: restricted secrets. Store encrypted at rest; never place in audit payloads, exports, logs or support tickets.
- Audit events and gateway responses: restricted operational records. Redact credentials, authentication codes, personal contact details not required for traceability, and full iXBRL payloads.
- Synthetic test data: non-production only and must be visibly marked.

## Retention principles

1. Do not automatically delete approved filing snapshots, their hashes, accountant/director approval evidence, submission identifiers, acknowledgements, rejection details or status history. They are required to explain what was approved and filed.
2. Retain draft revisions and validation evidence while a filing is active. Drafts that were never approved may be removed only under an approved schedule and after checking legal holds and organisation ownership.
3. Keep credentials only while needed. Rotate exposed or expired credentials promptly and remove superseded secrets from active configuration. Never log secret values.
4. Keep backup copies under a separately approved schedule. Encrypted backups must have access logging, integrity verification, off-device copies and documented expiry/deletion evidence.
5. No purge job is enabled by this policy. A deletion schedule must not be automated until the company has approved statutory, contractual, privacy, limitation, litigation-hold and customer requirements with its qualified adviser.

## Proposed operational schedule (not yet approved)

The operations owner should approve an explicit schedule for: active drafts; abandoned drafts; approved snapshots and filings; audit events; gateway payloads; security logs; encrypted backups; temporary restore staging; and support exports. The schedule must state the retention trigger, duration, responsible owner, legal basis, legal-hold override, deletion method, and evidence retained. Do not infer statutory periods from this document.

## Audit trail requirements

For every material action record actor ID, organisation ID, filing draft ID, action, timestamp, outcome, and a minimal before/after diff. Required actions include CSV import/re-import, disclosure edits, accountant decisions, director approval, snapshot creation, iXBRL generation and validation, package creation, simulated/test submission attempts, each status poll, rejection/correction, settings changes, role changes, credential rotation and export/deletion actions.

Never store plaintext company authentication codes, presenter authentication values, passwords, session tokens or full credential-bearing XML in audit records. Keep approved snapshots immutable and verify their SHA-256 hash before package creation. Restrict audit-log read access to authorised roles and record access to sensitive audit exports.

## Recovery and continuity

- Maintain at least one encrypted off-device backup, separate from the application host.
- Store APP_KEY and backup passphrase in separate approved secret-management systems; losing either may make encrypted data unrecoverable.
- Define and approve recovery point objective (RPO) and recovery time objective (RTO).
- Run periodic restore drills into a disposable isolated database and staging directory. Record backup identifier, checksums, restore date, duration, row/table checks, storage-file checks, operator and outcome.
- A restore drill must never overwrite production data. Production recovery requires a separately approved change and a verified rollback plan.

## Ownership and approval

Business owner: approve data categories, retention schedule, RPO/RTO, off-site location, access list and deletion policy.
Qualified accountant: confirm filing-record evidence and retention needs.
Security/operations owner: implement access controls, secret rotation, backup monitoring, restore drills and audit-log access review.
Legal/privacy adviser: confirm applicable statutory, contractual, privacy and litigation-hold requirements.

Until these approvals are recorded, retention is manual and no automatic deletion is permitted.
