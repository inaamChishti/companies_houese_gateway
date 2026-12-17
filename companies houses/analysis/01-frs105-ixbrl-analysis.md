# Companies House Gateway — FRS 105 / iXBRL Analysis (working report)

Date: 17 December 2026
Project: C:\xampp\htdocs\companies-house-gateway
Status: Research and draft mapping only. No Laravel source, database, environment or settings changed.

## 1. Sources inspected locally

- Companies House daily accounts data folder: Accounts_Bulk_Data-2026-12-16 (22,653 HTML files reported by directory listing).
- FRC 2027 taxonomy release folder: FRC-2027-Taxonomy-v1.0.0.
- FRC entry point: FRS-102/2027-01-01/FRS-102-2027-01-01.xsd.
- FRC core taxonomy files: frc-core-2027-01-01.xsd, label linkbase and presentation linkbase.
- Current Laravel import code and views: FilingImportController.php, filings/import.blade.php, filings/show.blade.php.
- Previously validated Companies House gateway XSDs and six dummy XML samples (schema validation only).

## 2. Genuine FRS 105 sample accounts inspected

Three public iXBRL accounts in the daily data folder contain explicit FRS 105 / micro-entity evidence:

| File | Filing taxonomy schemaRef | Distinct fact names |
|---|---|---:|
| Prod223_4373_00101765_20260331.html | FRS-102/2025-01-01 | 34 |
| Prod223_4373_00316505_20260331.html | FRS-102/2025-01-01 | 33 |
| Prod223_4373_00322250_20260405.html | FRS-102/2026-01-01 | 39 |

These are genuine filed examples, not synthetic samples. They demonstrate that real FRS 105 filings have used the FRS-102 taxonomy entry point, but the examples span taxonomy years 2025 and 2026. They do NOT prove which taxonomy version Companies House will accept for a future filing.

## 3. Observed iXBRL facts and structure

The inspected examples include:
- XHTML document containing Inline XBRL facts.
- ix:header, ix:references, ix:resources.
- link:schemaRef pointing to a dated FRS-102 entry point.
- xbrli:context records for entity, instant balance-sheet dates and duration periods.
- xbrli:unit records including GBP and Pure.
- ix:nonFraction numeric facts and ix:nonNumeric textual facts.
- Current and comparative values use separate contexts.
- Facts can require dimensions, not just a concept name. In one sample, the creditors figure is tagged as core:Creditors with current-financial-instrument and within-one-year maturity dimensions.
- Hidden facts are used for metadata/disclosures that are not necessarily printed as visible financial statement text.

Therefore, generating a valid instance requires a context/unit/dimension model, not just replacing four values in a static HTML template.

## 4. Current CSV template — exact limitation

The Laravel importer currently accepts only:
- fixed_assets
- current_assets
- creditors_due_within_one_year
- capital_and_reserves

The current header is:
field_code,current_amount,prior_amount

The importer validates CSV structure and decimal syntax only. It does not perform FRS 105 accounting validation, determine statutory eligibility, validate disclosures, or generate iXBRL.

A draft mapping is in 02-csv-to-taxonomy-draft.csv. It is explicitly provisional:
- fixed_assets -> core:FixedAssets
- current_assets -> core:CurrentAssets
- creditors_due_within_one_year -> core:Creditors plus a maturity/current dimension; this mapping needs full dimension and presentation validation.
- capital_and_reserves -> core:Equity

All four candidate concepts were found in the FRC 2027 core schema. The monetary concepts are instant facts; AverageNumberEmployeesDuringPeriod is a duration non-negative decimal fact and is an example of a disclosure fact, not currently part of the CSV template.

## 5. Taxonomy version decision — NOT FINAL

The local FRC 2027 release notes say:
- Release date: 17 November 2026.
- Formal version date: 1 January 2027.
- FRS-102 entry point: https://xbrl.frc.org.uk/FRS-102/2027-01-01/FRS-102-2027-01-01.xsd

The 2027 taxonomy entry point imports the FRC core 2027 taxonomy and points to presentation linkbases for FRS-102, business, accounts reports, directors reports and DPL.

The real FRS 105 sample files inspected use 2025 and 2026 entry points, not 2027. Do not hardcode the 2027 entry point solely because it is the newest downloaded taxonomy. Filing period, Companies House acceptance policy and the applicable FRC taxonomy release must be confirmed before implementation.

## 6. CSV and statutory data gaps

The four-field CSV is not enough to construct a filing-ready FRS 105 report. Additional input is likely needed for:
- entity and registered details, reporting dates and accounts type;
- director / approval / signature information;
- statutory audit-exemption and directors' responsibility statements;
- accounting framework and micro-entity statements;
- balance sheet line items and any required note disclosures;
- employee numbers and other applicable disclosures;
- comparative periods and dimensions where relevant;
- optional / conditional facts and statements, based on the company's circumstances.

This list is an analysis checklist, not a definitive legal checklist. Applicability must be mapped against the current FRS 105 standard, Companies Act filing requirements, Companies House TIS and the selected taxonomy.

## 7. Validation layers required

1. CSV parsing: header, rows, duplicates, numeric syntax and required fields.
2. Business/accounting validation: eligibility, period, balance sheet arithmetic, comparative consistency, statutory disclosures and conditional statements.
3. iXBRL validation: XHTML well-formedness, namespaces, schemaRef, concepts, contexts, units, dimensions, decimals/scale, transformation formats and taxonomy linkbase constraints.
4. Companies House gateway validation: GovTalk envelope, FormSubmission schema, presenter/company authentication, unique six-character submission number, package reference, document encoding and gateway response handling.
5. Filing lifecycle: acknowledgement, status polling, PENDING/PARKED handling, final ACCEPT/REJECT and rejection persistence.

The four Companies House XSDs and six dummy XML files previously compiled/validated locally only prove schema-level conformance for those test XML documents. They do not prove successful gateway submission or iXBRL acceptance.

## 8. Outstanding blockers before full specification / implementation

- Sir's final CSV structure and sample file.
- Confirmation whether the micro.accountstemplate.co.uk service is a reference, manual workflow or API integration; no API should be assumed.
- Companies House test account approval and test presenter credentials. The user's test account application was submitted but is not yet approved; Sir also said no approved account is available.
- Confirmation from Companies House of the accepted FRS-102 taxonomy entry point/version for the intended accounting period and filing date.
- Full FRS 105 statutory/disclosure rules and the exact filing variant from current TIS.
- Arelle availability and validation workflow still need to be checked.

## 9. Next recommended work

1. Confirm final CSV with Sir and obtain one representative prepared CSV.
2. Expand sample analysis across a representative range of FRS 105 accounts and periods.
3. Extract the 2027 taxonomy concept dictionary, labels, presentation and calculation/definition relationships into a structured mapping.
4. Complete the statutory disclosure and validation matrix with an accounting subject-matter review.
5. Only then implement the iXBRL generator and gateway submission adapter, behind tests and feature controls.

No production filing should be enabled on the basis of this working report.
