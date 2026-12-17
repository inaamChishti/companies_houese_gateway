# Development progress

Updated: 17 December 2026

## Completed in this development pass

### CSV import contract (Developer Pack v0.1)

- Updated the downloadable CSV template to the proposed header `field,current_year,previous_year`.
- Added all 17 identifiers from `02_blank_accounts.csv`.
- Enforced the three-column header, known identifiers, one row per identifier, and required current/prior values.
- Enforced whole-GBP numeric values without currency symbols, grouping separators, decimals, or formulas.
- Preserved blank-as-missing semantics; blank values are not converted to zero.
- Restricted negative input values; negative capital and reserves is permitted as required by the proposed contract.
- Made accounting period start and end mandatory for this two-year workflow.

### Preliminary arithmetic validation

- Calculates net current assets for both years.
- Calculates total assets less current liabilities for both years.
- Calculates net assets for both years.
- Calculates profit/loss for both years.
- Checks calculated net assets against capital and reserves for each year.
- Stores calculated values separately from imported values and displays them in the draft preview.

## Verification

- Developer Pack completed sample imports with expected totals:
  - Net current assets: £17,500 / £14,300.
  - Net assets: £22,000 / £18,000.
  - Profit: £4,000 / £4,000.
- Added feature tests for completed sample import, balance-sheet mismatch, missing comparative value, CSV template header, and existing access controls.
- Latest test run: 34 tests passed, 102 assertions.
- Laravel Pint applied to the changed PHP files.

## Important limitations

- CSV format remains proposed and is not accountant-approved.
- Arithmetic checks implement the Developer Pack formulas only; they do not establish FRS 105 compliance or filing eligibility.
- Statutory disclosure capture, period eligibility rules, accountant review, director approval, immutable approval snapshots, taxonomy QName verification, iXBRL generation, XML packaging, and gateway integration remain outstanding.
- No live or simulated submission was enabled by this change.
- Official XML gateway testing remains dependent on issued test credentials and confirmation of the current TIS requirements.
