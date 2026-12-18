# FRS 105 / FRC 2026 technical implementation notes

Date checked: 18 December 2026

## Verified local technical specification

The locally supplied Companies House Technical Interface Specification (TIS, December 2026, release 6.3) states that FRS 105 micro-entity submissions use the FRS 102 taxonomy entry point. The FRC 2026 package includes the corresponding local FRS 102 schema:

- Entry point: https://xbrl.frc.org.uk/FRS-102/2026-01-01/FRS-102-2026-01-01.xsd
- Local schema: `companies houses/FRC-2026-Taxonomy-v1.0.0/FRC-2026-Taxonomy-v1.0.0/FRS-102/2026-01-01/FRS-102-2026-01-01.xsd`
- Configured taxonomy version: `FRC-2026-v1.0.0`

This confirms the FRS 102 entry point is the correct taxonomy family for an FRS 105 filing. It does not establish that Companies House has formally accepted a particular software package or filing for production.

## TIS mandatory concepts reviewed

The TIS lists these current-period metadata concepts: company number, company name, balance-sheet date, date authorised for issue, director signing marker, dormant status, period start/end, trading status, audited/unaudited status, accounts type, accounting standards applied and average employees.

For unaudited micro-entity company accounts, the TIS also requires the relevant balance-sheet statements:

- Section 477 audit exemption statement.
- Members have not required an audit under section 476.
- Directors' responsibilities statement.
- Prepared in accordance with micro-entity provisions statement.

The statements must reflect the company's actual circumstances. The UI now asks for explicit confirmations for section 477 and the micro-entity provisions; it does not preselect those answers.

## Implemented in this change

- Added separate read-only members' accounts and Companies House filing-copy preview.
- Added FRC 2026 candidate mappings for ten metadata facts, four statutory statement facts and four further disclosure concepts: directors advances/credits, financial commitments, contingent liabilities, and the numeric amount paid/incurred under directors guarantees.
- Directors guarantee paid/incurred amounts are captured separately for current and comparative years and emitted as numeric GBP facts.
- Pension/group/participating-interest commitment and related security narratives are included in the financial commitments fact as a candidate mapping for accountant review; this aggregation is not yet approved.
- Added a mapping fact-type field so text, date, boolean and empty-marker facts are not incorrectly emitted as numeric facts.
- Technical register validation now checks the taxonomy element's declared XSD item type and period type, plus existence of dimension/member concepts and dimension-item substitution group.
- Added generation for the above metadata and statutory statement facts, gated by accountant-approved mappings and explicit disclosure confirmations.
- The FRC concept `DirectorSigningFinancialStatements` is a zero-length fixed item in the local taxonomy. It is emitted as an empty marker; the director's name is displayed separately as untagged text rather than incorrectly inserted into that fact.
- Added a check that board approval dates cannot be in the future.

All newly introduced mapping rows remain pending. No accountant approval has been fabricated.

## Mandatory taxonomy mapping status

Candidate mappings now exist for all TIS metadata concepts listed above. The accounts type candidate uses the FRC 2026 FullAccounts member; the accounting standards candidate uses Micro-entities (FRS 105); the trading-status candidate relies on the taxonomy's default trading member and intentionally does not report that default dimension.

The accounts status concept uses the `AccountsStatusDimension`. Its member is intentionally selected per filing from the required `accountants_report_attached` disclosure: `AuditExempt-NoAccountantsReport` when the answer is no, or `AuditExemptWithAccountantsReport` when the answer is yes. The mapping register therefore stores the dimension QName and segment context, not one globally hard-coded member. The generator selects the appropriate member from the filing snapshot and the test suite covers both paths.

All 44 mapping candidates remain pending in the real application database. The local technical scan checks the declared taxonomy concept types, period types, dimension concepts and the two allowed accounts-status members; after the per-filing dimension correction, all 44 candidates pass this structural scan. This is not accounting approval. The generated synthetic filing test covers both accountants-report choices. The taxonomy reviewer must still confirm exact QName, namespace, period, sign, filing applicability and reporting-period compatibility. These mappings must not be auto-approved.

## Additional local validation and security controls

- CSV import enforces a 2 MB limit, the exact 17-row contract, strict whole-GBP numeric input, and rejects formula-like values; uploaded filenames are reduced to a safe display-only basename.
- England and Wales filing preparation requires an eight-digit numeric company number, a 3–160 character company name, an ended accounting period and a six-character authentication code when supplied.
- iXBRL/GovTalk XML parsing rejects document type declarations; transport/HTTP failures remain Unknown rather than being treated as acknowledgements.
- Dashboard ready counts use the actual filing-readiness service rather than relying on a draft status label.

## Safety / release state

- Actual Companies House test submission has not been performed.
- Actual Companies House status polling has not been performed during this development work.
- Test and live transmission remain disabled in local configuration.
- Production release remains blocked pending accountant mapping approval, completion of mandatory dimensions, formal Companies House software testing and production credentials.
