# Current integration acceptance

Scope is limited to the listed checks. See the [previous revision](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/4220b838be23b549c5ba1c0e6b13491f8af5e577/docs/engineering/CURRENT-ACCEPTANCE.md), [module queue](INTEGRATION-BACKLOG.md) and [release gates](../ACCEPTANCE-BLOCKERS.md).

## G0.1 Emergency freeze authorization

Authorized web freeze and lift, with isolation verified in both languages. The focused suite passed 7 tests and 143 assertions. The full PHP suite passed 351 tests and 2,704 assertions. [Tested revision](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/886b5d18d5c4ec49ca9ac87fc9d2633c3068376c)

## Security and branch reconciliation

Combined the integration and default branch protections. Dedicated key and secret checks passed on the reconciled tree. Historical evidence and the broader scan findings remain tracked. G0.0 stays open. [Release gates](../ACCEPTANCE-BLOCKERS.md)

## G0.2 Ticket tenant isolation and schema

Scoped ticket listing, assignments, replies and transitions passed PHP and bilingual browser checks. The full PHP suite passed 355 tests and 2,841 assertions.

## G0.3 Browser RTC containment

Restricted access to incomplete communication paths. Existing SIP passed its regression checks.

## G0.4 Schedule validation and XML

Passed schedule validation, tenant scope and routing output checks.

## G0.5 Shared tariffs and mobile authorization

Passed shared rate calculation, usage visibility and bounded mobile authorization checks.

## G0.6 Managed outbound freeze

Verified authorized blocking and restoration of outgoing calls in an isolated lab. Native freeze controls remain open.

## G0.7 Signed messaging callbacks

Verified signed callbacks, tenant scope and duplicate handling. Provider interoperability remains open.

## M01 Installer entry and compatibility reporting

Verified supported installer entry and accurate reporting of compatibility test outcomes.

## M02 Observed gateway reconnect

Verified management and reconnect in an isolated switch lab. Authorized carrier interoperability remains open.

## M03 Forwarding and Follow Me

Verified tenant-scoped forwarding and Follow Me with two-way audio in an isolated switch lab.

## M04 Managed Sofia startup checkpoint

Verified startup with application-managed SIP profiles in an isolated switch lab.

## M04 Two-party secure media

Verified protected two-party SIP media in an isolated switch lab. Physical-device qualification remains open.

## M05 Web device inventory checkpoint

Verified scoped device inventory and revocation in the web workflow.

## M05 Concurrent authenticator replacement checkpoint

Verified concurrent replacement behavior and revocation of the replaced authenticator.

## M05 Android device inventory and recovery

Verified native inventory and recovery on an emulator. Physical-device qualification remains open.

## M06 Ring-group API checkpoint

Verified scoped ring-group editing with an isolated switch and native emulator acceptance.

## M07 Native IVR

Verified Arabic and English IVR in an isolated switch lab and the native editor on an emulator.

## M08 Number translation

Verified scoped number translation, ordering and recovery. Carrier interoperability remains open.

## M08 Calendar routing

Verified time zone and holiday routing. DST-boundary calls and broader destinations remain open.

## M08 Manual day/night routing

Verified scoped manual routing changes and rollback. Native controls remain open.

## M09 Interrupted SIP profile recovery

Verified recovery after an interrupted change in an isolated switch lab.

## M09 SIP profile and phone provisioning APIs

Verified SIP profile management and scoped provisioning with native emulator acceptance. Physical devices and vendor formats remain open.

## M10 Web operator consultation

Verified consultation, completion, cancellation and busy recovery with two-way audio.

## M10 Android operator consultation

Verified the native consultation workflow on an emulator. Physical-device acceptance remains open.

## M10 Direct extension pickup

Verified a single winner for concurrent pickup, tenant isolation, cancellation, restart recovery and two-way audio.

## M11 Managed queue allocation

Verified managed allocation, numeric skills, longest idle, overflow and restart recovery. Additional strategies and agent self-service remain open.

## M12 Recording retention and deletion

Verified private access, tenant retention, protected deletion and retry.

## M12 Private Android playback

Verified private playback on an Android emulator. Physical-device acceptance remains open. [Hosted run](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46799208437)

## M12 Consent-controlled inbound recording

Verified that inbound recording requires both participants' consent and that permitted recordings include both participants. Broader routing and storage cases remain open.

## M13 Scoped WSS registration

Verified assigned-extension registration on an isolated switch and the associated authorization checks. [Tested revision](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/14dd18bad6139b85c594ce2b52a14867bb82fdbe)

## M13 Browser registration client

Verified registration and disconnect in Chromium in both languages. The browser lab used a synthetic issuer. The application issuer passed separate PHP checks. [Tested revision](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4220b838be23b549c5ba1c0e6b13491f8af5e577)

## M13 Short-lived TURN credentials

Verified temporary credential issuance and expiry. Two Chromium contexts exchanged protected audio over a local TCP relay. PHP passed 390 tests and 3,506 assertions, including 46 focused assertions. RTC and frontend checks passed. SIP calls, external networks and immediate revocation remain open.

## M13 Outbound browser calling

Opt-in outbound calls and hangup passed in an isolated Chromium and switch lab. The browser exchanged protected two-way audio over a local relay. The switch cleared the call after browser transport loss. Local PHP passed 390 tests and 3,511 assertions. RTC and frontend checks passed. Inbound calls, additional call controls, external networks and immediate access revocation remain open.

## M13 Browser call controls

Chromium verified microphone mute and restore during an outbound call. The isolated SIP endpoint received keypad tones. Type checking, lint, both locale checks and the frontend build passed. Continue with incoming calls, hold and access revocation.

## M13 Incoming browser calls

Incoming calls, decline, hangup and two-way protected audio passed in the isolated lab. Two Chromium participants also called each other through the switch over local relays. PHP passed 390 tests and 3,516 assertions. Four RTC tests and frontend checks passed. Hold, reconnect, revocation and external networks remain open.

## M13 Hold and resume

Chromium verified hold and resume from both sides of a call in the isolated switch lab. Protected audio resumed in both directions. RTC and frontend checks passed. Reconnect, revocation and transfer remain open.

## M13 Browser reconnect

Chromium obtained a fresh grant and registered again after the isolated switch connection dropped. A repeat failure stopped the retry. Intentional disconnect cancelled a pending reconnect. Both locale checks and the frontend build passed. Access revocation remains open.
