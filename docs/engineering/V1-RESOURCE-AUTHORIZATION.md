# V1 gateway and DID authorization

CX07-003 remains Partial. PostgreSQL tests now cover 34 denied actions on existing synthetic SIP gateway and DID records. They compare the stored record before and after denial and fail on any switch or configuration call. Same-organization members and unrelated mobile grants receive 403. Foreign administrators receive 404. The focused suites passed 60 tests and 340 assertions.

Continue per-action coverage for other administrative resources, including positive grants and ownership checks. Security QA owns the remaining work.
