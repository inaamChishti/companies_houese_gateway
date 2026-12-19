# Release readiness assessment

Assessment basis: local source, configured FRC 2026 taxonomy package, supplied December 2026 TIS notes, automated test suite and local environment. This is not a Companies House certification or accountant sign-off.

## Scope gate

- [x] England & Wales private limited companies, trading, audit-exempt, GBP, two-year micro-entity FRS 105 only.
- [x] Excluded workflows remain out of Phase 1: bookkeeping, payroll, VAT, CT600, CS01, LLPs, groups, charities, dormant/audited, first-year, complex adjustments and non-GBP.
- [x] Test and live transmission disabled in local environment.
- [ ] Formal Companies House software testing and written acceptance.
- [ ] Production credentials, security approval and controlled pilot approval.

## Taxonomy and accounting gates

- [x] FRC 2026 local taxonomy package selected; FRS 105 route cross-checked against supplied December 2026 TIS note for the FRS 102 entry point.
- [x] 44 candidate mapping records present in local database.
- [x] Local XSD concept/type/period/dimension structure scan: 43 candidates pass; `metadata_accounts_status` remains intentionally incomplete because the `AccountsStatusDimension` member depends on whether an accountants' report is attached to the specific filing.
- [ ] Confirm the per-filing accountants-report choice and implement the correct member (`AuditExempt-NoAccountantsReport` or `AuditExemptWithAccountantsReport`) for each filing; do not hard-code one member globally.
- [ ] Qualified accountant must approve all applicable mappings, their sign conventions, disclosure applicability and reporting-period compatibility. No approval has been fabricated; current local database shows 0 approved.
- [ ] Qualified accountant confirms all FRS 105 notes and statutory statements against the specific accounts and period.
- [ ] Reconcile generated iXBRL facts with the approved snapshot and inspect all extracted facts for a representative eligible synthetic filing.

## Automated and interface verification

- [x] Latest full Laravel test suite: 94 passed, 398 assertions.
- [x] Pint: 138 files passed.
- [x] Blade view cache compiled.
- [x] `git diff --check` passed (line-ending normalisation warnings only).
- [x] Arelle CLI validation runs against generated synthetic iXBRL in the local test suite.
- [ ] Browser-driven login, role separation, CSV import, disclosures, review, director approval, preview, package and history journey.
- [ ] Cross-browser responsive/accessibility checks and manual UI review.

## Security and tenancy gates

- [x] Security response headers, encrypted sessions, secure production cookie default and authenticated document downloads implemented.
- [x] Draft ownership and organisation-scoped accountant review covered by feature tests.
- [ ] Independent security review of registration/onboarding, role assignment, organisation creation, all controller policies, file access, logging, secret handling, rate limits and dependency vulnerabilities.
- [ ] Confirm organisation provisioning and accountant assignment model for real multi-tenant operation; the local default organisation is a development bootstrap, not proof of production tenant onboarding.
- [ ] Review CSP and add a complete nonce/hash policy if inline scripts or third-party assets are introduced. Current CSP intentionally only sets `frame-ancestors` and is not a complete script-source policy.

## Backup, recovery and operations gates

- [x] Encrypted AES-256-GCM backup/verify/isolated-restore utility and operating instructions implemented.
- [x] Retention and audit policy draft documented; no automatic purge job enabled.
- [ ] Run a real local backup with an operator-controlled passphrase, verify checksums, restore to a new disposable database and inspect restored rows/files. No passphrase is stored in source or `.env`.
- [ ] Copy encrypted backup off-device and prove access controls, integrity monitoring and expiry/deletion evidence.
- [ ] Approve retention periods, legal-hold process, RPO/RTO and incident response.
- [ ] Confirm log redaction, alerting, backup monitoring, credential rotation and recovery ownership.

## Gateway and release gates

- [x] Local test-mode envelope validation and mocked status-poll/rejection/timeout recovery.
- [x] External test and live submission flags remain false.
- [ ] Do not transmit until user explicitly authorises it and Companies House testing prerequisites and approvals are satisfied.
- [ ] Confirm official test-company number and company authentication code through authorised secure channel; rotate any presenter authentication value previously exposed in chat.
- [ ] Formal release sign-off from qualified accountant, security/operations owner and business owner.

## Current decision

**Not release-candidate ready.** Local application tests and build checks are passing, but accountant approval, per-filing accounts-status dimension handling, browser E2E, actual backup/restore verification, independent security review and operational approvals remain open. Production and all external filing remain blocked.

## Dependency audit findings (18 December 2026)

- `npm audit --omit=dev`: 0 vulnerabilities reported.
- `composer audit`: 38 security advisories affecting 3 installed PHP packages, including the Laravel framework, Laravel Pint and Carbon. This is a production release blocker.
- The project currently requires Laravel `^10.10` and the local CLI is PHP 8.1.12. The advisories include affected Laravel framework versions; a supported framework upgrade requires a PHP/runtime compatibility plan. Do not force an in-place major upgrade without reviewing Laravel upgrade guides, PHP extensions, deployment runtime, lockfile, and the complete regression suite.
- Public self-registration is now disabled by default (`ALLOW_PUBLIC_REGISTRATION=false`) because the current onboarding model assigns new users to the development default organisation. New production accounts must be provisioned through an approved controlled process until organisation invitations/tenant provisioning are implemented.
- The dependency audit was run locally; no package updates were applied as part of this assessment.

## Updated verification after per-filing accounts-status fix

- [x] Local taxonomy scan: 44/44 candidate mappings structurally valid; 0 invalid fields.
- [x] The AccountsStatusDimension member is selected from each filing's `accountants_report_attached` disclosure. Both member branches pass the new focused regression test.
- [x] Latest full Laravel test suite after the code change: 94 passed, 401 assertions.
- [x] Pint: 140 files passed after formatting the new test.
- [x] Frontend production asset build completed.
- [x] Encrypted backup verifier passed a synthetic archive checksum/authentication fixture (database checksum and one storage-file checksum). This does not substitute for a real database backup and isolated restore drill.
- [x] Migration 000026 applied locally.


## Companies House test-environment clarification (18 December 2026)

- [x] Ali (XML Team) confirmed that correctly formatted real or fictional company details may be used in the test environment, which does not check the live register.
- [x] Clarification recorded in `docs/COMPANIES-HOUSE-TEST-ENVIRONMENT.md`; synthetic values remain local fixtures only.
- [x] Mocked Companies House gateway/status-polling feature tests: 9 passed, 38 assertions.
- [x] Local environment checked: `CH_XML_TEST_SUBMISSION_ENABLED=false` and `CH_XML_LIVE_ENABLED=false`.
- [x] No external Companies House submission or status poll was performed.


## Runtime upgrade preparation (18 December 2026)

- [x] PHP 8.3.38 installed side-by-side at `C:\\xampp\\php83`; existing XAMPP PHP 8.1 runtime was not replaced.
- [x] PHP 8.3 CLI loads required extensions (curl, DOM, fileinfo, GD, intl, mbstring, mysqli, OpenSSL, PDO MySQL/SQLite, SQLite and ZIP) without startup warnings.
- [x] Global Composer TLS verification restored: `disable-tls=false`, `secure-http=true`.
- [ ] Create and verify an encrypted, operator-recoverable backup before changing Composer dependencies.
- [ ] Review dependency compatibility and perform staged Laravel/PHP upgrade with regression tests. The application remains on Laravel 10 and its active CLI/XAMPP runtime remains PHP 8.1 until the staged upgrade is completed and verified.


## Backup, restore and security review (18 December 2026)

- [x] Encrypted local backup created and AES-256-GCM authentication/checksums verified.
- [x] Isolated restore drill completed: 14 MySQL tables readable; 635 storage files staged and checksummed; live DB/storage not overwritten.
- [!] Local backup key is protected by Windows DPAPI for this user profile only; portable/off-device recovery key escrow and off-site backup copy remain pending.
- [x] External status polling now honours the same explicit disabled-by-default test-transmission switch; regression test asserts no HTTP request when disabled.
- [x] User role flags removed from mass-assignment allow-list; regression test added.
- [x] Admin seeder no longer contains a hard-coded weak password; new admin creation requires a strong environment-supplied password.
- [x] Production npm audit: 0 vulnerabilities.
- [!] Composer audit: 38 advisories affecting Laravel framework, Pint and Carbon. Laravel 10 / PHP 8.1 retained at owner instruction; do not deploy this baseline publicly.
- [ ] Browser E2E remains pending because the connected browser context was unavailable during this run.
- [ ] Independent third-party security/penetration review remains pending; internal findings are documented in `docs/SECURITY-REVIEW-2026-12-18.md`.
- [ ] Accountant must personally review and formally approve applicable FRC-2026 mappings and FRS 105 disclosures; current taxonomy approval count remains 0/44.
- [ ] Off-site backup copy, portable recovery-secret escrow, and production RPO/RTO approval remain pending.
- [x] User instruction: keep active runtime PHP 8.1 / Laravel 10. No upgrade performed; side-by-side PHP 8.3 remains inactive.


## Final local regression run (18 December 2026)

- [x] Full PHP 8.1 / Laravel 10 suite after backup, polling gate and role hardening: **96 tests passed, 405 assertions** (76.90s test runtime).
- [x] Pint check for modified PHP security files: 5 files passed.
- [x] PHP syntax checks passed for modified PHP files and backup script.
- [x] Route list enumerated 57 routes; protected filing routes are grouped under authentication middleware.
- [x] Accountant review instructions documented in `docs/ACCOUNTANT-APPROVAL-CHECKLIST.md`; this does not substitute for accountant sign-off.

## Developer execution close-out (18 December 2026)

The following developer-owned local tasks have been re-run or verified after the security and workflow changes. These checks use local synthetic fixtures and do not represent accountant approval or Companies House acceptance.

- [x] Full PHP 8.1 / Laravel 10 regression suite: 96 tests passed, 405 assertions (including Arelle CLI validation, iXBRL snapshot reconciliation, mocked gateway acknowledgement/status polling, rejection and timeout paths).
- [x] FRC-2026 candidate taxonomy structural scan: 44/44 records checked; 8,030 concepts indexed; no invalid fields or scan errors. This is structural validation only; it does not grant approval or establish accounting suitability.
- [x] Per-filing AccountsStatusDimension branch is covered by regression tests for both accountants-report disclosure values.
- [x] Frontend production build: `npm run build` passed.
- [x] Blade view cache compiled successfully.
- [x] Laravel Pint check: 140 files passed.
- [x] Local HTTP smoke: `/login` returned 200 and unauthenticated `/dashboard` returned 302.
- [x] Route inventory: 54 application route rows.
- [x] Local encrypted backup and isolated restore drill recorded above: 14 database tables and 635 storage files verified; live database/storage were not overwritten.
- [x] Companies House test and live transmission remain disabled; no external submission or status poll was made.

### Remaining items not assigned to developer execution

- Accountant must log in and personally approve applicable taxonomy mappings and FRS 105 disclosures. Current approval count remains 0/44.
- Admin/business owner must complete the interactive administration, operational and production sign-offs, and arrange portable/off-device backup-secret escrow and off-site backup custody.
- Independent third-party security review remains an external professional task.

### Developer limitation still open

- Browser-driven end-to-end journey was not executed: the connected browser extension did not provide an originating browser context, and no Playwright/Selenium automation package is installed in this project. Server-side feature coverage and HTTP smoke checks passed, but they are not represented as browser E2E.
- Composer audit still reports 38 advisories. PHP 8.1 / Laravel 10 remain unchanged as instructed; this baseline is not cleared for public production deployment.

**Decision remains: local developer verification is complete for the checks listed above, but production release is blocked by the outstanding accountant, owner, independent security and dependency-support gates.**
