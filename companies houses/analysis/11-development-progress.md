# Development progress

Updated: 17 December 2026

## Implemented

### 1. Statutory disclosures
- Structured capture covers company identity/legal form, accounting and comparative periods, GBP/rounding, trading and excluded-entity confirmations, micro-entity evidence, audit exemption, s476, directors' responsibilities, FRS 105 basis, employees, off-balance-sheet matters, director advances/guarantees, commitments, pensions, security, going concern/restatements, filing-copy basis, board approval, signing director and authorised filer.
- Company authentication code is encrypted at rest and excluded from approved snapshots and change logs.
- Editing figures or disclosures clears prior accountant and director approvals.

### 2. Financial and eligibility validation
- Period/comparative continuity and length checks, whole-GBP CSV validation, balance sheet reconciliation and comparative-value checks.
- Micro-entity tests use post-6-April-2025 thresholds and transitional comparative-year treatment where applicable.
- Two-consecutive-year qualification and proportionate turnover limits for non-annual periods.
- Non-standard periods and cases requiring professional judgement remain blocked pending a documented accountant review note.

### 3. Director approval workflow
- Director approval requires the signed-in user to confirm the named signing director.
- Approval date, user and timestamp are recorded.
- Figure/disclosure changes invalidate previous approvals.

### 4-5. Approved snapshot and SHA-256
- Stores a separate immutable snapshot record containing source figures, calculations, disclosures, director/accountant approval evidence and taxonomy mapping version.
- SHA-256 is checked against both the draft and immutable snapshot record.
- Approved filing data cannot be edited/deleted through Eloquent model operations; user deletion is blocked where it would break snapshot ownership/creator references.

### 6. Taxonomy mapping technical verification
- 26 candidate mappings: 21 financial/calculated fields, company identity and 3 narrative disclosure candidates.
- QName, namespace, context type, unit, dimension QName and dimension member declarations are checked against the local FRC 2026 taxonomy XSD set.
- Current local technical check: all 26 mappings resolve against the local taxonomy.
- All mappings remain PENDING; no mapping is auto-approved. Accountant approval of accounting meaning, sign rules and disclosure suitability remains outstanding.
- December 2026 Companies House accounts TIS states FRS 105 submissions use the FRS 102 entry point.

### 7. iXBRL generation
- Generates two-year numeric facts, company identity facts, instant/duration contexts, GBP/pure units, sign rules and explicit creditor maturity dimensions from the frozen snapshot.
- Adds mapped narrative tags for off-balance-sheet arrangements, going-concern/critical-estimate matters and directors' guarantees.
- Generates a human-readable XHTML document with current/comparative periods and labelled financial facts.
- Blocks generation unless required mappings are approved and the confirmed taxonomy schema is configured.
- Arelle integration test now validates a generated iXBRL instance against the local FRC 2026 FRS 102 entry point with no validation errors.
- Accountant still needs to approve the narrative wording, taxonomy semantics, final accounts presentation and accounting treatment.

### 8. Arelle integration
- Installed arelle-release 2.48.1 on the development machine.
- Laravel invokes the configurable Arelle CLI, captures its version, exit code and log, and records the SHA-256 of the exact validated file.
- Error-level log entries fail validation even if the CLI exits with code zero.
- XML packaging refuses to proceed unless the exact iXBRL file has a passing Arelle result.
- Added requirements-arelle.txt and docs/ARELLE-SETUP.md for repeatable installation/configuration.

### 9. XML packaging
- Builds a test-mode GovTalk v2.0 envelope containing a FormSubmission v2.11 payload and the base64 iXBRL attachment.
- Added the GovTalk Egov_ch-v2-0.xsd and validates both the FormSubmission payload and complete envelope against their XSDs.
- Envelope structure includes GovTalkDetails/Keys, schema-ordered message details, Class=Accounts, unique six-character submission number and unique uppercase-hex transaction ID.
- Test presenter credentials are read only from environment configuration. No external HTTP request is made.

### 10. Simulated gateway and submission history
- Idempotent simulated submission creation, queued/processing/accepted test states and append-only status events.
- Simulated acceptance is not official Companies House acceptance.

## Verification

- All 16 project migrations applied.
- Laravel Pint passed on changed PHP files.
- Full test suite: **56 tests passed, 207 assertions**.
- Includes actual Arelle CLI integration test against generated iXBRL and local FRC taxonomy.
- FormSubmission v2.11 and GovTalk envelope v2.0 XSD checks pass in the XML packaging feature test.
- git diff --check must pass before commit.

## External dependencies / not release-ready

1. Accountant must approve the 26 candidate taxonomy mappings, their accounting meaning, sign/context choices, disclosures and eligibility rules.
2. Official Companies House test presenter credentials, issued package reference and test endpoint are still required for an official test submission.
3. Official test submission and Companies House response/review are not yet complete.
4. Production presenter credentials and release approval are not available.

Live filing remains disabled. Local Arelle validation, local XSD validation and simulated acceptance do not prove Companies House gateway acceptance.
