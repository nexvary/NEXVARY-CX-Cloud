# Nexvary Verify email API preview

The feature is off by default. Set NEXVARY_VERIFY_EMAIL only on an
authorized HTTPS installation with an active organization, working SMTP
and a shared cache with atomic locks. Keep the existing TOTP enrollment
and administrative recovery settings. This API cannot log in a user,
issue a session, change an email or assign permissions. No SMS is sent.

Provision an independent, randomly generated 32-byte client credential
encoded as 64 lowercase hex characters. Give it only to the integrating
backend. Feed it through a protected pipe to
`php artisan nexvary:verify:client <tenant-uuid>` under the application
account. The server stores its SHA-256 digest. Re-run with a fresh value
to rotate or use `--disable` to remove the credential. Do not share this
key with an end-user browser, mobile app or administrator login flow.

POST HTTPS JSON, without query parameters, under
`/api/v1/verify/email/{tenant}`. Use an Authorization bearer header
and require application/json in Accept and Content-Type.

- `/challenges` accepts email, purpose (contact or signup), and optional
  language (ar or en). On 202 retain challenge_id and expires_at (Unix
  seconds). SMTP submission does not prove mailbox delivery.
- `/confirm` accepts the same exact mailbox and purpose, challenge_id
  and the six-digit code as a string. Only HTTP 200 with verified true
  proves control for this request. Bind the challenge to the initiating
  application transaction. Reject every other result.
- Proofs are HMACs bound to the organization, credential, purpose,
  exact email and challenge. Valid for five minutes and one successful
  use. Five incorrect codes retire the challenge. Limit sends to once
  per minute and five per hour per address within an organization.
  The organization also has send and confirmation limits. A replacement
  retires the prior code. Do not log request bodies or credentials.

Test coverage uses synthetic keys, isolated PostgreSQL, an array cache
and a fake mailer. Real mailbox delivery, shared-cache concurrency,
optional passkeys and recovery qualification remain separate gates.
