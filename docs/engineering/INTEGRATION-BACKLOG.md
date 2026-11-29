# Integration work queue

The owner's standalone MVP scope and current acceptance gates are tracked in [V1 release scope](../V1_RELEASE_SCOPE.md). Use that scope for active release work. The ranking below preserves the long-term engineering register.

Baseline `a83fc91` on [draft PR #10](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/10). The baseline contains 226 requirements, with 25 Verified and 4 Blocked. The next checkpoint is 75 Verified. The complete per-requirement list, acceptance conditions, current status and evidence live in the [requirement register](../FEATURE-PARITY.md).

The [closure audit](CLOSURE-AUDIT.md) ranks the 120 near-complete rows at the second-phase baseline and records their original criteria and remaining tests.

The work queue prioritizes running dependencies and telephone media, then tenant authorization, core workflows and commercial functions. Use existing loopback and browser harnesses first. Each original row retains its existing acceptance conditions.

| Order | Work | Primary candidates | Acceptance to run |
| --- | --- | --- | --- |
| 1 | Initial implemented items | CX01-008, CX12-009, CX12-010 | Reuse a certificate on a disposable native host and exercise both information pages in the two themes and languages. |
| 2 | Call control and retention | CX03-001, CX03-002, CX03-003, CX03-005, CX03-006, CX03-007, CX03-008, CX03-009, CX03-010, CX03-013, CX03-014, CX04-008, CX04-009, CX04-010, CX04-012 | Run registered SIPp clients with media in two tenants. Exercise consultation and transfer under concurrent demand, ringing pickup, time-based routes and denied cross-tenant access. Process authentic CDRs and exercise recording consent, playback and retention. |
| 3 | Contact center and flow routing | CX04-001, CX04-002, CX04-003, CX04-004, CX04-005, CX04-006, CX04-014, CX04-016, CX04-017, CX11-005, CX11-007, CX11-009, CX11-010 | Verify RTP DTMF, round-trip provisioning, application-managed agent state and allocation, queue abandonment and overflow. Use a validated tenant graph with safe compilation and versioned deployment. |
| 4 | PBX and access controls | CX02-009, CX02-010, CX02-011, CX02-013, CX02-015, CX02-016, CX02-017, CX07-003, CX07-004, CX07-018 | Verify tenant number translation and profile rollbacks, negotiated transport/codecs, permission changes, step-up, MFA recovery and replay protection. |
| 5 | Android application and browser calling | CX09-001, CX09-002, CX09-009, CX09-010, CX10-006, CX10-007, CX10-008, CX10-012, CX10-017, CX10-018 | Use browser and emulator as actual SIP endpoints. Verify TLS, session continuity, DTMF, keystore, safe logout, scope parity, tenant isolation and bilingual controls. |
| 6 | Messaging, rating and CRM | CX06-005, CX06-010, CX08-003, CX08-004, CX08-005, CX08-009, CX08-010, CX08-011, CX08-014 | Verify synthetic provider replays and final states, then post deterministic and concurrent charges against finalized call records and attach calls to tenant CRM records. |
| 7 | UX and operational data | CX12-002, CX12-004, CX12-005, CX12-006, CX12-012, CX12-013, CX12-016 | Check web and native screens in both themes and languages, keyboard actions, contrast, live metrics, unavailability and empty states. |

Reserve candidates when a primary candidate depends on carrier access, a native host or a physical handset include CX07-009, CX07-011, CX07-013, CX08-006, CX08-012, CX10-013, CX10-023, CX11-001, CX11-006, CX11-008, CX11-011, CX11-013, CX12-008, CX12-011, CX13-006 and CX13-017. Build and exercise them with synthetic data on the isolated test stack. Keep the [external acceptance dependencies](../ACCEPTANCE-BLOCKERS.md) attached to their rows.

## نقطة الاستئناف

اجتازت موسيقى الانتظار قبول الصوت على FreeSWITCH 1.10.11 المبني لـDocker، واجتاز DND قبول توجيه المكالمات الفعلي. ابدأ بالتقاط مكالمة ترن باستخدام مطالبة ذرية ومجموعات مخوّلة، ثم اختبر إلغاء التحويل الاستشاري وحالات فشل الوجهة. واصل ربط حالة الوكلاء وتخصيص المكالمات بأحداث FreeSWITCH مع إثبات التعافي بعد إعادة التشغيل. يبقى التثبيت الأصلي الكامل بالشهادة المسبقة ضمن CX01-008.

The web and FreeSWITCH ring-group flows now reach all three configured fallback types. Exercise the equivalent Android workflow before closing CX04-002. Both historical `queue_agents` layouts now feed a tenant-constrained application membership relation. Review unresolved history with `php artisan nexvary:pbx:report-unresolved-queue-memberships <tenant-uuid>` before assigning those rows. Continue by wiring login and availability to switch events, then verify live assignment and interruption recovery.

Blind and attended transfer requests share a tenant lock. A live test rejected completion while the destination was ringing and measured continuing RTP on the original bridge. Continue CX03-001 at the operator start action: hold the original leg, open and supervise a distinct consultation leg, and observe hangup and answer events. Exercise busy, no-answer, cancellation, remote hangup and completion through the operator interface.

The opted-in feature code `*2<group number>` now claims a ringing-group call through FreeSWITCH. Live tests cover abandonment before a claim, rejection on an already answered bridge, and expiry with no remaining SIP legs. Resume CX03-005 inside FreeSWITCH's originate loop, where `CF_CHANNEL_SWAP` is currently consumed before the regular leg's answer check. Correlate the real SIP candidate to the same originate attempt and validate its alerting state at arbitration. Then add direct extension routing and exercise cancellation and restart while the claim is in flight.

The source installer verifies and applies the same hold patch as Docker. Its build dependencies still need to supply the required SpanDSP and Sofia-SIP versions and use the tested module manifest. Run the full installer on a disposable native system with an existing certificate, then measure decoded hold audio and tenant isolation.

CX03-008 is Verified after the SIP 603 and allowed-media run. The current checkpoint is 39 of 226 Verified. Continue CX03-005 at switch call-state arbitration, where the real outbound SIP leg can still change state before a pending pickup wins.

Bearer lifecycle checks cover server-side expiry, suspension, downgrade and revocation. Chromium covered password reset, suspension, downgrade, MFA completion and logout, as well as Redis idle expiry. Continue CX07-018 with factor replacement across concurrent sessions and HTTPS cookie acceptance. Continue CX10-012 with expired or revoked token recovery in the native client.
