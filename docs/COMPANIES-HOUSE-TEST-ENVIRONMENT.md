# Companies House test environment clarification

## Written clarification received

On 18 December 2026, Ali (Software Liaison Manager, XML Team) confirmed by email that real or fictional company details may be used for test submissions, provided the details are correctly formatted. The test environment does not link to or check the live Companies House register.

This clarification permits correctly formatted synthetic company details for test-environment use. It does not provide a specific test company number or company authentication code, and it is not an instruction to transmit a filing.

## Local development treatment

- Use synthetic company details only in local fixtures and mocked gateway tests until a separate transmission approval is given.
- Keep test and live transmission disabled in the local environment.
- Use HTTP fakes/mocks for acknowledgement, status polling, pending, accepted, rejected, parked, internal-failure and timeout-recovery scenarios.
- Never infer official acceptance from a local mock response.
- Do not store presenter authentication values or company authentication codes in source control, documentation, logs or chat transcripts.

Existing feature tests use synthetic records such as `Example Trading Ltd` and an eight-digit fixture company number. Synthetic presenter credentials in tests are placeholders only and must never be reused as real gateway credentials.

## Explicit operational restriction

No Companies House test submission or live submission has been made as part of this work. No external status polling has been performed. Both `CH_XML_TEST_SUBMISSION_ENABLED` and `CH_XML_LIVE_ENABLED` must remain false unless the business owner separately gives explicit permission for a real transmission.

## Current local test coverage

The mocked feature tests cover:
- Transmission disabled by default.
- Unsafe XML/DOCTYPE rejected before an HTTP request.
- Acknowledgement recorded as pending manual review.
- Status request shape and accepted response.
- Company-number mismatch rejected without changing filing status.
- Pending followed by rejection.
- Parked followed by internal failure.
- Transport timeout recorded as unknown and reconciled by a later mocked poll.
- GovTalk error response rejected without changing filing status.

These tests demonstrate local workflow behaviour only. They do not constitute Companies House software testing, gateway acceptance or accountant approval.
