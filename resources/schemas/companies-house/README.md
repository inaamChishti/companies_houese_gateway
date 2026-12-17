# Companies House XML schemas

- `Egov_ch-v2-0.xsd` is the GovTalk envelope v2.0 schema retrieved from `http://xmlgw.companieshouse.gov.uk/v1-0/schema/Egov_ch-v2-0.xsd`.
- `FormSubmission-v2-11.xsd` is the Companies House FormSubmission v2.11 payload schema supplied with this project.

The package builder validates the FormSubmission payload against v2.11 and then validates the complete GovTalk message against the v2.0 envelope schema. These local schema checks do not replace gateway test submissions or Companies House business-rule validation.
