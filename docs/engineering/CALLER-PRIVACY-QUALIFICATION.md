# Privacy decisions

In SIP Center confirm native admission, approved gateway identity, authorized lines, outbound routes and Egyptian mobile privacy mode. In the identity pool use a separately verified number with permission for private requests. In Privacy set organization optional, required or disabled. In optional mode stricter line policy can require privacy. Recheck the review after any permission change.

| Status | Required evidence |
| --- | --- |
| Requested | Explicit dialer selection |
| Allowed by Policy | Server decision for the exact line, destination, route and grant |
| Rejected by Policy | Authenticated denial. Do not dial again visibly |
| Sent to Provider | Observed outbound leg. Loopback establishes only lab transmission |
| Accepted by Provider | Provider confirmation of privacy processing. SIP 200 alone is insufficient |
| Provider Rejected | Explicit provider rejection with a correlated reference |
| Recipient Private / Anonymous / Unknown — Field Verified | Authorized recipient independently confirms the exact displayed label |
| Recipient Number Displayed | Confirmed visible number, including a different one. This fails the privacy test |
| Carrier Rewritten Identity | Independent evidence identifies the carrier transformation. A different display alone is insufficient |
| Unverified | Any other case |

These are evidence classifications. The product reports only observations it possesses. The field-only states require the [test record](CARRIER-FIELD-TEST-MATRIX.md). No service code interception was added because *67 already exists. The authorized originating identity stays visible to the provider.
