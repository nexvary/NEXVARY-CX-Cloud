# V1 outbound policy denial evidence

CX13-008 remains Partial. Authenticated destination, concurrency and spending denials now write an organization-scoped audit event. Retries retain one event per organization, call and denial reason. The event contains a reason code and omits dialing details. Unauthorized requests do not create events.

The focused PostgreSQL admission, CDR and audit suites passed 11 tests and 158 assertions. The replay test exercised the same call identity across two synthetic organizations and confirmed independent events, no duplicate event and no denied-call spending reservation. The existing CDR delivery and replay test also passed.

Telephony and operations owners must still verify alert delivery through an approved channel and repeat CDR outage recovery on the native candidate.
