# Development progress

Updated: 17 December 2026

## Implemented in this development pass

### 1. Statutory disclosures form
- Added a structured disclosure form and JSON persistence for company identity, legal form, accounting/comparative periods, currency and rounding, trading status, excluded-entity confirmation, micro-entity evidence, audit exemption, s476, director responsibilities, FRS 105 basis, employee confirmation, off-balance-sheet matters, director advances/guarantees, commitments, pensions, security, going concern/restatements, filing-copy basis, board approval, signing director and authorised filer.
- Editing disclosures clears prior accountant and director approvals.

### 2. Financial and eligibility validation
- Added period and comparative-period continuity/length checks.
- Added whole-GBP and two-year comparative checks from the proposed CSV contract.
- Added micro-entity size tests for turnover, balance-sheet total and average employees.
- Applied the 6 April 2025 thresholds and transitional treatment to the comparative year when assessing a current year beginning on/after that date.
- Added the two-consecutive-year size qualification logic and pro-rated turnover thresholds for non-annual periods.
- Non-standard periods and cases requiring professional judgement remain blocked pending a documented accountant review note.

### 3. Director approval workflow
- Added director approval action, signed-in account-name confirmation, timestamp and user reference.
- Changes to figures or disclosures clear previous approval.

### 4–5. Immutable snapshot and SHA-256
- Added a separate immutable filing_snapshots record containing the source figures, calculated figures, disclosures, approval evidence and the approved taxonomy mapping register.
- Added SHA-256 generation and verification against both the draft record and immutable snapshot record.
- Approved filing data cannot be edited or deleted through Eloquent model operations.
- User deletion is blocked where it would remove an approved snapshot's creator or owner reference.

### 6. Taxonomy mapping framework
- Added the 21-row mapping register, QName/namespace/version/context/unit/sign-rule fields, accountant-only mapping approval and readiness checks.
- Mapping data is frozen into the approved snapshot.
- All supplied mapping rows are still pending; no QName has been invented or auto-approved.

### 7. iXBRL generation framework
- Added two-year numeric fact generation from the frozen snapshot, with contexts, units, namespace declarations, sign rules and schemaRef configuration.
- Generation is blocked unless all mappings are approved and one confirmed taxonomy schema URI is configured.
- Dimensional mappings are explicitly blocked rather than silently ignored.
- This is not yet a complete statutory iXBRL report: narrative disclosures, full presentation/rendering, complete FRS 105 tagging and official taxonomy validation still require mapping and accountant review.

### 8. Arelle integration
- Added configurable Arelle CLI invocation, captured output, exit status and file SHA-256.
- Packaging requires a passing validation result for the exact generated file.
- Arelle is not installed/configured on this development machine yet; tests verify that the workflow fails closed instead of claiming validation passed.

### 9. XML package framework
- Added a local XML staging package containing the base64 iXBRL file, company number, snapshot hash, taxonomy version and file hash.
- This is deliberately labelled as a local staging format, not the official Companies House GovTalk envelope.
- The December 2026 TIS describes the iXBRL blob inside the FormSubmission Document/Data element within the GovTalk Body. The exact official envelope/schema and credentials must be applied before claiming protocol compliance.

### 10. Simulated gateway and history
- Added simulated submission creation, idempotency protection, queued/processing/accepted test states and append-only status events.
- No external Companies House XML request is sent. Simulated acceptance is not official acceptance.

## Verification

- Laravel migrations 000006–000011 ran successfully.
- Laravel Pint applied to changed PHP files.
- Full feature/unit suite: **47 tests passed, 153 assertions**.
- Tests cover accountant permission, disclosure approval invalidation, director approval, micro threshold transition logic, snapshot immutability, SHA-256 tamper detection, well-formed iXBRL XML, missing-Arelle fail-closed behaviour, local XML package creation, and simulated submission idempotency/history.
- git diff --check passed at the last check.

## Still blocked / requires external confirmation

1. Sir's taxonomy mapping information and confirmation of the exact taxonomy release/entry point accepted by the current TIS.
2. Qualified accountant's review of CSV fields, accounting treatments, eligibility rules, disclosures, validation rules and every QName/sign/context/unit mapping.
3. Arelle installation and a real validation run against the selected official taxonomy.
4. Exact official GovTalk/FormSubmission XML envelope/schema and issued XML test credentials.
5. Official test submission and response verification; production presenter credentials and release approvals.

The REST API key is separate from XML gateway presenter credentials. Live filing remains disabled; only the local simulator is implemented.
