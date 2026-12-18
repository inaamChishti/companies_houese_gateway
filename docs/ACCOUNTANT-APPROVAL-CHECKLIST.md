# Accountant approval checklist — FRC-2026 / FRS 105

## Current state

- Configured taxonomy: `FRC-2026-v1.0.0`.
- Structural taxonomy register check: 44 mappings checked; 8,030 concepts indexed; zero structural errors.
- Formal accountant approvals: 0 of 44.
- The structural check confirms only that mapping fields and referenced concepts are structurally valid. It does not confirm accounting meaning, disclosure suitability or Companies House acceptance.

## Required reviewer

The designated accountant reviewer must sign in using their own authorised accountant account (currently provisioned in the workspace as `accountant@gmail.com`). The developer/admin must not record the accountant's decision or enter approval notes on the accountant's behalf.

## Mapping review sequence

1. Open `/admin/taxonomy-mappings`.
2. For each of the 44 rows, compare the source field and statement with the FRC-2026 concept definition and relevant presentation/definition/calculation relationships.
3. Confirm QName, namespace URI, taxonomy version, period applicability, instant/duration context, unit, sign rule and every required dimension/member/context element.
4. Confirm that the concept is appropriate for the specific FRS 105 micro-entity disclosure and not merely a structurally matching concept.
5. For conditional mappings, verify that the correct branch is selected for the filing's disclosure values. In particular, `metadata_accounts_status` must use the accounts-status member that matches whether an accountants' report is attached.
6. Enter meaningful verification notes describing the accounting and taxonomy evidence, then record APPROVED or REJECTED from the accountant account only.
7. Confirm the readiness count and record any rejected or unresolved mappings for remediation.

## FRS 105 disclosure review

The accountant must also review the disclosure questionnaire and generated filing copy against the supplied December 2026 Companies House TIS and the applicable FRS 105 requirements. Confirm required statements, comparative periods, audit-exemption basis, director responsibilities, off-balance-sheet/commitment/guarantee disclosures, employees, approval/signature and filing-copy basis. A completed questionnaire or successful schema validation is not professional approval.

## Evidence to retain

Retain reviewer identity, timestamp, decision, field/mapping identifier, verification notes and the exact taxonomy version reviewed. Any change to filing disclosures must invalidate the previous review/approval and trigger a fresh review.

No mapping or disclosure has been approved by this document. This is a review checklist, not an accountant's sign-off.
