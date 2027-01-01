# Local Notify integration

Read-only contract at nexvary/NEXVARY-Notify 91ba3f2ad41592492a9ffbb252fa01856ad44ba6. The PHP helper retries internally and exposes a boolean. CX instead uses a small POST /api/v1/events adapter with response ID validation. No dependency on a floating branch. Disabled by default.

    NEXVARY_NOTIFY_ENABLED=false
    NEXVARY_NOTIFY_URL=
    NEXVARY_NOTIFY_APP_ID=
    NEXVARY_NOTIFY_TOKEN=
    NEXVARY_NOTIFY_TIMEOUT=3
    NEXVARY_NOTIFY_ENVIRONMENT=testing

Use isolated tenant applications and scoped sender credentials. HTTPS except loopback testing. Do not put a sender token in a device or URL. The receiver ID hashes environment, app, tenant, account user and installation token ID. Provision the same opaque ID in the local provider. Never send message contents, balances, numbers or document links. Resolve details only after fresh CX authorization.

Committed device_outbox rows are leased by nexvary:notify:deliver. One retry owner, four attempts maximum, 30/60/120 s delays, one minute lease, 15 minute local cutoff. Claims recheck tenant, token and privileges. QUEUED and SENDING are CX states. EVENT_ACCEPTED records a service response ID only. Provider acceptance is independently observable in the local inbox. A device ACK and a read action are separate API calls. These are not Android push receipts. Already accepted messages cannot be recalled by a CX logout.

Ran scripts/qa-rc5-notify.php with PostgreSQL and the pinned service binary, server, worker and synthetic device clients on isolated loopback. Verified transaction rollback, retry, stable IDs, one low alert, recovery, another crossing, exhaustion, all five media event kinds, tenant isolation, logout, revocation, ACK and read. Server accepted an unauthorized ACK request generically but the event's ACK remained unset. Supplemental process stop and restart verified resubscription, acceptance on attempt two and suppression after expiry. Initial tests used an unreachable loopback port to exercise the retry path. The media probes start at the CX outbox. Existing inbound discovery still depends on the respective recipient preferences. No device push or real mail sent. B83 V35 F39 remain partial.
