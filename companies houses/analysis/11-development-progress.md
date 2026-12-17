# Development progress

Updated: 17 December 2026

## Implemented

### 1. Statutory disclosures form
- Structured disclosure capture covers company identity/legal form, accounting and comparative periods, GBP/rounding, trading and excluded-entity confirmations, micro-entity evidence, audit exemption, s476, directors' responsibilities, FRS 105 basis, employees, off-balance-sheet matters, director advances/guarantees, commitments, pensions, security, going concern/restatements, filing-copy basis, board approval, signing director and authorised filer.
- Company authentication code is encrypted at rest and excluded from approved snapshots and change logs.
- Editing figures or disclosures clears prior accountant and director approvals.

### 2. Financial and eligibility validation
- Added period/comparative continuity and length checks, whole-GBP CSV validation, balance sheet reconciliation and comparative-value checks.
- Added micro-entity tests for turnover, balance-sheet total and average employees.
- Uses the post-6-April-2025 thresholds and transitional comparative-year treatment when the current financial year begins on/after that date.
- Applies the two-consecutive-year qualification rule and proportionate turnover limits for non-annual periods.
- Non-standard periods and cases requiring professional judgement remain blocked pending a documented accountant review note.

### 3. Director approval workflow
- Director approval requires the signed-in user to confirm the named signing director.
- Approval date, user and timestamp are recorded.
- Figure/disclosure changes invalidate previous approvals.

### 4–5. Immutable snapshot and SHA-256
- Stores a separate immutable snapshot record containing source figures, calculations, disclosures, director/accountant approval evidence and the taxonomy mapping version.
- SHA-256 is checked against both the draft and immutable snapshot record.
- Approved filing data cannot be edited/deleted through Eloquent model operations; user deletion is blocked where it would break snapshot ownership/creator references.

### 6. Taxonomy mapping framework and candidate mapping
- Added 23 mapping rows: the 21 proposed financial/calculated fields plus company name and Companies House number.
- Researched candidate QNames against the FRC 2026 FRS 102 taxonomy workbook, including the creditors current/non-current explicit dimensions.
- Candidate namespace, QName, context, unit and sign rule are stored with taxonomy version FRC-2026-v1.0.0.
- Every row remains PENDING. No mapping is auto-approved; an assigned accountant must verify the candidates.
- The TIS December 2026 states FRS 105 submissions use the FRS 102 entry point. The configured default schemaRef is the FRS 102 2026-01-01 entry point listed in that TIS.

### 7. iXBRL generation framework
- Generates two-year numeric facts, company identity facts, instant/duration contexts, GBP/pure units, sign rules, namespaces and explicit creditor maturity dimensions from the frozen snapshot.
- Blocks generation unless all 23 mappings are approved and a confirmed taxonomy schema is configured.
- Narrative disclosure tagging and final statutory visual rendering remain incomplete; generated XHTML is a technical draft, not a final filing document.

### 8. Arelle integration
- Added configurable Arelle CLI invocation, output capture, exit status and SHA-256 of the exact validated file.
- XML packaging refuses to proceed without a passing Arelle result for that exact file.
- Arelle is not installed/configured on this development machine; tests verify fail-closed behaviour.

### 9. GovTalk XML envelope
- Builds a test-mode GovTalk v2.0 envelope containing a FormSubmission v2.11 payload.
- Validates the FormSubmission payload against the live FormSubmission-v2-11 XSD before packaging.
- Includes company details/authentication code, package reference, unique six-digit submission number, transaction ID, DateSigned and base64 iXBRL Document/Data.
- Company authentication code is encrypted at rest. Presenter credentials are read only from test environment configuration.
- Envelope generation is local only. The GovTalk base-envelope XSD is not yet validated and no HTTP request is sent.

### 10. Simulated gateway and submission history
- Adds idempotent simulated submission creation, queued/processing/accepted test states and append-only status events.
- No external Companies House submission is sent. Simulated acceptance is not official acceptance.

## Verification

- Migrations 000006–000015 applied.
- Laravel Pint passed on the changed PHP files.
- Full test suite: **55 tests passed, 198 assertions**.
- Tests cover permissions, disclosure approval invalidation, director approval, micro-entity transition rules, 23 candidate mappings remaining pending, mapping approval roles, snapshot immutability/tamper detection, dimension contexts, Arelle fail-closed behaviour, GovTalk/FormSubmission XSD validation, encrypted company auth code, unique envelope identifiers and simulated submission history.
- git diff --check passed.

## Still blocked / not release-ready

1. Accountant must verify all 23 candidate QName, dimension, sign, context and unit mappings, plus accounting treatments, disclosures and eligibility rules.
2. Arelle must be installed and run against the accepted taxonomy.
3. GovTalk base-envelope schema validation and official test presenter credentials/test URL are still outstanding.
4. No official test submission/response has been received.
5. Production presenter credentials, live gateway integration, and release approvals are not available.

The Companies House REST API key is separate from XML gateway presenter credentials. Live filing remains disabled; only local envelope generation and the simulator are implemented.
