# Phase 12 closure register

## Update 17

Use the cumulative ID register for current scope. Historical rows below predate scoped promotions. Verified floor remains 109/152. All 43 open IDs remain open. [Evidence and handoff](update17/README.md).

## Update 16.5

[Current engineering floors](CURRENT-ACCEPTANCE.md#update-165) · Q 40/42, R 24/36, V 21/35, F 24/39. [Evidence](PUBLIC-QUALIFICATION-LEDGER.md#update-165). Historical rows below retain their original scope.

## Update 16.4

[Current engineering floors](CURRENT-ACCEPTANCE.md#update-164) · Q 39/42, R 21/36, V 18/35, F 22/39. [Evidence](PUBLIC-QUALIFICATION-LEDGER.md#update-164). Historical rows below retain their original scope.

## Update 16.3

[Current engineering floors](CURRENT-ACCEPTANCE.md#update-163) · Q 38/42, R 20/36, V 17/35, F 19/39. [Evidence](PUBLIC-QUALIFICATION-LEDGER.md#update-163). Historical rows below retain their original scope.

## Update 16.2

[Current engineering floors](CURRENT-ACCEPTANCE.md#update-162) · Q 33/42, R 17/36, V 15/35, F 12/39. [Evidence](PUBLIC-QUALIFICATION-LEDGER.md#update-162). Historical rows below retain their original scope.

## Update 16 checkpoint

[Verified IDs and remaining clauses](CURRENT-ACCEPTANCE.md#update-16) supersede the historical Q/R/V/F status for the candidate. The engineering floors are Q 25/42, R 14/36, V 12/35 and F 10/39. Keep the original phase counts below for audit. [Debian, Android and release status](PUBLIC-QUALIFICATION-LEDGER.md#update-16).

Initial baseline 2a35da0. Recovery evidence includes [server CI](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49410415128) and [CX 11 to 12 update rehearsal](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49408913830) on Debian 13. See the test results for revisions. The [original clauses](PHASE-12-ACCEPTANCE.md) control, including all sublists. Counts below are conservative evidence floors, not a code coverage measurement. BLOCKED means evidence or implementation mapping is missing. It does not establish absence of code. No historical V1 counts enter the 323. No field or release acceptance is inferred from component tests.

|Gate|All 323|Active 318|
|---|---:|---:|
|Implementation|66/323 (20.43%)|66/318 (20.75%)|
|Integration|7/323 (2.17%)|7/318 (2.20%)|
|Verification|61/323 (18.89%)|61/318 (19.18%)|
|Field|0/323 (0.00%)|0/318 (0.00%)|
|Production|0/323 (0.00%)|0/318 (0.00%)|

|Module|Count|Implemented|Integrated|Verified|Field|Release|
|---|---:|---:|---:|---:|---:|---:|
|Q|42|12|0|10|0|0|
|R|36|9|0|9|0|0|
|V|35|5|2|5|0|0|
|F|39|2|0|2|0|0|
|B|86|25|5|24|0|0|
|X|15|8|0|6|0|0|
|G|70|5|0|5|0|0|

## Recovery review

The 165 initial BLOCKED rows retain a provisional cause code even when evidence changes their decision. A covers existing paths needing evidence (39), B an implementation gap under review (54), C incomplete integration (42), D missing lab coverage (29), E original device or signing access (1), F a pending owner decision (0). No implementation is ruled out solely from a missing test. See the gap analysis for the distinction between engineering gaps and external qualification.

## Evidence index

Each row uses the module key below as the starting point for investigation. A related test does not prove every row. See [run notes](PHASE-12-TEST-RESULTS.md) and [remaining work](PHASE-12-GAP-ANALYSIS.md).

- **Q** - CallQueueController, QueueSnapshot. CallQueueAssignmentTest. Match published policy to member events and independent switch timestamps.
- **R** - RecordingService, WaveAudio. RecordingRetentionTest, WaveAudioTest. Compare decoded content and CDR identity, then try a foreign tenant and a concurrent hold.
- **V** - VoicemailMailbox. VoicemailMailboxTest, VoicemailEmailTest. Deposit a unique tone via SIP and compare MWI, decoded playback and synchronized state.
- **F** - FaxInbox, FaxOutbox. FaxInboxTest, FaxOutboxTest. Send two different pages both ways through CX and compare decoded pixels and final state.
- **B** - RatingEngine, BillingLedger. CallRatingTest, RatingEngineTest. Reconcile an independent decimal oracle against the posted ledger, including replay and concurrency.
- **X** - PhoneController, Calls.kt. PreviewDialTest, PhonePreviewContractTest. Correlate the request ID with approved digits, switch INVITE and device state.
- **G** - Cross-cutting gate. PHASE-12-TEST-RESULTS.md. Collect the exact release trace on an isolated installation and verify the negative path.

## Original requirements

|ID|Module|Original requirement|Implementation / cause of open status|Required action and test|Evidence|Decision|
|---|---|---|---|---|---|---|
|Q1|Q|إنشاء وتعديل وحذف وتعطيل الطوابير.|Created, renumbered, replaced member, changed tier, logged in/out, disabled, resumed and deleted. Duplicate extension denied|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q2|Q|تخصيص رقم داخلي لكل طابور.|Created, renumbered, replaced member, changed tier, logged in/out, disabled, resumed and deleted. Duplicate extension denied|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q3|Q|إضافة الموظفين والوكلاء وإزالتهم.|Created, renumbered, replaced member, changed tier, logged in/out, disabled, resumed and deleted. Duplicate extension denied|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q4|Q|دعم الوكلاء الثابتين والديناميكيين.|C - Integration incomplete|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q5|Q|تسجيل دخول وخروج الوكلاء.|Created, renumbered, replaced member, changed tier, logged in/out, disabled, resumed and deleted. Duplicate extension denied|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q6|Q|حالات الوكيل:|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q7|Q|دعم استراتيجيات توزيع المكالمات:|16 sequential calls, two local SIP agents, eight strategies with bridge UUID checks and 0 vs 6 s wrap-up. Random selection checked for eligibility only|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q8|Q|تحديد أولوية الوكلاء ومستوياتهم.|Created, renumbered, replaced member, changed tier, logged in/out, disabled, resumed and deleted. Duplicate extension denied|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q9|Q|تحديد الحد الأقصى للمتصلين المنتظرين.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q10|Q|تحديد الحد الأقصى لمدة الانتظار.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q11|Q|الموسيقى أثناء الانتظار.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q12|Q|رسائل الترحيب والتنبيهات الدورية.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q13|Q|إعلان ترتيب المتصل في الطابور.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q14|Q|تقدير مدة الانتظار.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q15|Q|إعادة الاتصال بالعميل Queue Callback.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q16|Q|التحويل التلقائي عند عدم الرد.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q17|Q|التحويل عند امتلاء الطابور.|C - Integration incomplete|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q18|Q|التحويل عند عدم وجود وكلاء.|C - Integration incomplete|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q19|Q|التحويل إلى البريد الصوتي أو طابور آخر أو IVR.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q20|Q|جداول ساعات العمل والعطلات.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q21|Q|تحديد وقت الراحة بين المكالمات.|16 sequential calls, two local SIP agents, eight strategies with bridge UUID checks and 0 vs 6 s wrap-up. Random selection checked for eligibility only|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, CallQueueAssignmentTest|VERIFIED|
|Q22|Q|التعامل مع انقطاع اتصال الوكيل.|D - Lab coverage needed|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q23|Q|منع فقد المكالمات أو توزيع المكالمة نفسها مرتين.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q24|Q|دعم تسجيل مكالمات الطابور وفق السياسات.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q25|Q|عدد المكالمات المنتظرة.|Live waiting count and oldest vs join time, one active bridge then empty. Inconsistent snapshots rejected|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, QueueSnapshot|VERIFIED|
|Q26|Q|عدد المكالمات النشطة.|Live waiting count and oldest vs join time, one active bridge then empty. Inconsistent snapshots rejected|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, QueueSnapshot|VERIFIED|
|Q27|Q|الوكلاء المتاحون والمشغولون.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q28|Q|أطول مدة انتظار.|Live waiting count and oldest vs join time, one active bridge then empty. Inconsistent snapshots rejected|Retain regression coverage for this clause|31fb4b3 scripts/queue-lab, QueueSnapshot|VERIFIED|
|Q29|Q|متوسط زمن الرد.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q30|Q|متوسط مدة المكالمة.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q31|Q|المكالمات المتروكة.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q32|Q|المكالمات المجابة.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q33|Q|Service Level.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q34|Q|SLA.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q35|Q|أداء كل وكيل.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q36|Q|الرسوم البيانية والتقارير اليومية والشهرية.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q37|Q|تصدير CSV وPDF.|B - Implementation gap to investigate|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q38|Q|عرض الطوابير.|MFA enrollment and scoped API operations. Native journey pending|Exercise full Q path above|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|IMPLEMENTED NOT VERIFIED|
|Q39|Q|عرض الإحصائيات اللحظية.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q40|Q|تغيير حالة الوكيل.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q41|Q|الدخول والخروج من الطابور.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q42|Q|إدارة أعضاء الطابور حسب الصلاحيات.|MFA enrollment and scoped API operations. Native journey pending|Exercise full Q path above|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|IMPLEMENTED NOT VERIFIED|
|R1|R|تسجيل المكالمات الواردة.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R2|R|تسجيل المكالمات الصادرة.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R3|R|تسجيل المكالمات الداخلية.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R4|R|تسجيل مكالمات الطوابير.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R5|R|التسجيل حسب المؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R6|R|التسجيل حسب الامتداد.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R7|R|التسجيل حسب البوابة والمسار.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|R8|R|التسجيل التلقائي واليدوي وفق الصلاحيات.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R9|R|إيقاف التسجيل مؤقتًا واستئنافه.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|R10|R|دعم التسجيل ثنائي القناة عند توفره.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|R11|R|دعم WAV وصيغ مضغوطة مناسبة.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R12|R|ربط التسجيل بسجل المكالمة CDR وUUID.|Repeated synthetic tone CDR binds one playable file to the call UUID. Foreign lookup denied|Retain regression coverage for this clause|6597078 FreeSwitchCdrTest|VERIFIED|
|R13|R|التعامل الصحيح مع المكالمات المحولة والمتعددة الأطراف.|D - Lab coverage needed|Locate or complete implementation and run R check|Open|BLOCKED|
|R14|R|منع فقد الملف عند الانقطاع المفاجئ.|D - Lab coverage needed|Locate or complete implementation and run R check|Open|BLOCKED|
|R15|R|التحقق من سلامة الملفات واكتشاف التسجيلات الفارغة.|PCM and G.711 audio validated. Silent, corrupt and ambiguous WAVs denied|Retain regression coverage for this clause|6597078 WaveAudioTest, G711WaveTest, FreeSwitchCdrTest|VERIFIED|
|R16|R|فهرسة التسجيلات والبحث المتقدم.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R17|R|مشغل صوت احترافي داخل لوحة التحكم.|Play, pause, rate, bounded seeks, missing media and decoded bytes on AR mobile and EN desktop|Retain regression coverage for this clause|c78eec7 qa-recording-player.mjs, 6597078 FreeSwitchCdrTest|VERIFIED|
|R18|R|التحكم في سرعة التشغيل والتقديم والتأخير.|Play, pause, rate, bounded seeks, missing media and decoded bytes on AR mobile and EN desktop|Retain regression coverage for this clause|c78eec7 qa-recording-player.mjs, 6597078 FreeSwitchCdrTest|VERIFIED|
|R19|R|تنزيل التسجيلات المصرح بها.|Authorized attachment and ZIP content, per-record audit, staff and other-tenant denial|Retain regression across both PHP versions|[RecordingRetentionTest](../../tests/Feature/RecordingRetentionTest.php)|VERIFIED|
|R20|R|تصدير التسجيلات المحددة.|Authorized attachment and ZIP content, per-record audit, staff and other-tenant denial|Retain regression across both PHP versions|[RecordingRetentionTest](../../tests/Feature/RecordingRetentionTest.php)|VERIFIED|
|R21|R|سياسات الاحتفاظ التلقائي.|30 day cutoff, immediate denial and idempotent purge preserve recent and foreign recordings|Retain regression across both PHP versions|[RecordingRetentionTest](../../tests/Feature/RecordingRetentionTest.php)|VERIFIED|
|R22|R|حصص التخزين لكل مؤسسة.|Native tenant soft quota pauses new recordings on reconciliation|Bound concurrent writes and test managed storage|cc58920 RecordingQuotaTest|PARTIAL|
|R23|R|تنبيهات اقتراب امتلاء مساحة التخزين.|Native quota warnings at 90% and full. Below threshold, unavailable storage and foreign access tested|Retain regression coverage for this clause|cc58920 RecordingQuotaTest, c78eec7 qa-recording-player.mjs|VERIFIED|
|R24|R|تشفير التسجيلات أثناء النقل والتخزين.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|R25|R|دعم التخزين المحلي وS3 Compatible Storage.|D - Lab coverage needed|Locate or complete implementation and run R check|Open|BLOCKED|
|R26|R|سجل تدقيق لكل عملية استماع وتنزيل وحذف.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R27|R|منع الوصول المباشر إلى روابط التسجيلات.|A - Scoped media route hides paths and rejects foreign IDs. Verify server direct URL denial|Locate or complete implementation and run R check|[RecordingRetentionTest](../../tests/Feature/RecordingRetentionTest.php)|PARTIAL|
|R28|R|دعم Legal Hold لمنع الحذف عند الحاجة.|Held media protected against manual deletion and scheduled retention in both PostgreSQL lock orders|Retain regression coverage for this clause|ConcurrentRecordingHoldTest, RecordingRetentionTest|VERIFIED|
|R29|R|دعم سياسات الإشعار والموافقة على التسجيل وفق المتطلبات القانونية.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|R30|R|حماية البيانات الحساسة أثناء المكالمات.|B - Implementation gap to investigate|Locate or complete implementation and run R check|Open|BLOCKED|
|R31|R|عرض التسجيلات المصرح بها.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R32|R|البحث والتصفية.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R33|R|تشغيل التسجيل.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R34|R|التنزيل وفق الصلاحيات.|B - Implementation gap to investigate|Locate or complete implementation and run R check|Open|BLOCKED|
|R35|R|عرض بيانات المكالمة المرتبطة بالتسجيل.|A - Existing path, proof outstanding|Locate or complete implementation and run R check|Open|BLOCKED|
|R36|R|التحكم بالتسجيل أثناء المكالمة عند السماح بذلك.|C - Integration incomplete|Locate or complete implementation and run R check|Open|BLOCKED|
|V1|V|إنشاء صندوق بريد صوتي لكل امتداد.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V2|V|صناديق بريد صوتي مشتركة.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V3|V|تخصيص كلمة مرور أو PIN آمن.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V4|V|رسائل الترحيب الشخصية.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V5|V|تسجيل الترحيب من الهاتف.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V6|V|رفع ملفات الترحيب من لوحة التحكم.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V7|V|رسائل مختلفة حسب أوقات العمل.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V8|V|التحويل عند الانشغال.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|V9|V|التحويل عند عدم الرد.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|V10|V|التحويل عند عدم التسجيل.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|V11|V|تحديد مدة الرنين قبل التحويل.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|V12|V|تحديد الحد الأقصى لطول الرسالة.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V13|V|تحديد الحد الأقصى لحجم الصندوق.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V14|V|مؤشر الرسائل الجديدة MWI.|Native SIP deposit, authenticated web and mobile API playback, decoded tone, foreign denial, one matching email and read/unread/delete MWI events|Retain regression coverage for this clause|dc19b52 scripts/voicemail-lab, 5ef876e VoicemailMailboxTest|VERIFIED|
|V15|V|الاستماع من هاتف SIP.|Endpoint evidence missing|Run V device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|V16|V|الاستماع من لوحة التحكم.|Native SIP deposit, authenticated web and mobile API playback, decoded tone, foreign denial, one matching email and read/unread/delete MWI events|Retain regression coverage for this clause|dc19b52 scripts/voicemail-lab, 5ef876e VoicemailMailboxTest|VERIFIED|
|V17|V|إرسال البريد الصوتي إلى البريد الإلكتروني.|Verified recipient, opt-in and opt-out, loopback SMTP MIME attachment hash|Retain regression across both PHP versions|[VoicemailEmailTest](../../tests/Feature/VoicemailEmailTest.php)|VERIFIED|
|V18|V|دعم إرفاق الملف الصوتي.|Verified recipient, opt-in and opt-out, loopback SMTP MIME attachment hash|Retain regression across both PHP versions|[VoicemailEmailTest](../../tests/Feature/VoicemailEmailTest.php)|VERIFIED|
|V19|V|إعادة توجيه الرسائل لمستخدم آخر وفق الصلاحيات.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V20|V|حفظ الرسائل وأرشفتها وحذفها واستعادتها.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V21|V|تصنيف الرسائل إلى جديدة ومقروءة ومحفوظة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V22|V|سياسات الاحتفاظ والتنظيف التلقائي.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V23|V|إشعارات الرسائل الجديدة.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|V24|V|دعم اللغة العربية والإنجليزية للقوائم الصوتية.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V25|V|الحماية من محاولات تخمين PIN.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V26|V|حماية الملفات وعزل المؤسسات.|Native SIP deposit, authenticated web and mobile API playback, decoded tone, foreign denial, one matching email and read/unread/delete MWI events|Retain regression coverage for this clause|dc19b52 scripts/voicemail-lab, 5ef876e VoicemailMailboxTest|VERIFIED|
|V27|V|صندوق الوارد.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V28|V|عدد الرسائل غير المقروءة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V29|V|اسم المتصل ورقمه.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V30|V|تاريخ الرسالة ومدتها.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V31|V|تشغيل الرسالة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V32|V|إعادة الاتصال بالمتصل.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V33|V|الحفظ والحذف.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V34|V|تسجيل وتعديل رسالة الترحيب.|B - Implementation gap to investigate|Locate or complete implementation and run V check|Open|BLOCKED|
|V35|V|الإشعارات الفورية.|C - Integration incomplete|Locate or complete implementation and run V check|Open|BLOCKED|
|F1|F|إنشاء صناديق فاكس متعددة.|A - Per-tenant inbox model and mobile list. Full admin creation path pending|Locate or complete implementation and run F check|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|PARTIAL|
|F2|F|تخصيص رقم فاكس لكل مؤسسة أو قسم.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F3|F|استقبال الفاكس عبر SIP.|Endpoint evidence missing|Run F device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|F4|F|إرسال الفاكس عبر SIP.|Endpoint evidence missing|Run F device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|F5|F|دعم T.38 متى دعمه مزود الخدمة.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F6|F|دعم G.711 Fax Pass-through عند ملاءمته.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F7|F|التكامل مع mod_spandsp عند توفره.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F8|F|دعم PDF وTIFF.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F9|F|تحويل المستندات إلى الصيغ المطلوبة بصورة آمنة.|A - Existing path, proof outstanding|Locate or complete implementation and run F check|Open|BLOCKED|
|F10|F|إرسال مستندات متعددة الصفحات.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F11|F|إنشاء صفحة غلاف احترافية.|B - Implementation gap to investigate|Locate or complete implementation and run F check|Open|BLOCKED|
|F12|F|دفتر عناوين الفاكس.|B - Implementation gap to investigate|Locate or complete implementation and run F check|Open|BLOCKED|
|F13|F|جدولة إرسال الفاكس.|Early dispatch denied, exactly one dispatch at deadline, invalid schedules refused|Retain regression coverage for this clause|a8c249d FaxOutboxTest|VERIFIED|
|F14|F|إعادة المحاولة تلقائيًا وفق سياسة محددة.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F15|F|منع إرسال المستند نفسه مرتين دون قصد.|New uploads deduplicate on source even after TIFF timestamps change. Ambiguous delivery blocks retry. Legacy TIFF-only history cannot recover source hashes|Retain regression coverage for this clause|a8c249d FaxOutboxTest|VERIFIED|
|F16|F|عرض حالة الإرسال لحظيًا.|Android pending refresh, preview and retry guards tested in JVM|Trace UI actions through switch delivery on Android|ee95c76 FaxDeliveryTest|PARTIAL|
|F17|F|عرض عدد الصفحات المرسلة والمستلمة.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F18|F|عرض أسباب الفشل الفعلية.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F19|F|تقارير تأكيد الإرسال.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F20|F|Fax-to-Email.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F21|F|Email-to-Fax مع التحقق من هوية المرسل وصلاحياته.|B - Implementation gap to investigate|Locate or complete implementation and run F check|Open|BLOCKED|
|F22|F|الأرشفة والبحث.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F23|F|تحديد حصص الاستخدام والتخزين.|B - Implementation gap to investigate|Locate or complete implementation and run F check|Open|BLOCKED|
|F24|F|حماية المستندات وتشفيرها.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F25|F|إدارة صلاحيات الأقسام والمستخدمين.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F26|F|الاحتفاظ بسجل تدقيق كامل.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F27|F|صندوق الوارد.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F28|F|الصادر.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F29|F|قيد الإرسال.|A - Paired tenant filters and one-minute boundary. Handset check open|Locate or complete implementation and run F check|[FaxOutboxTest](../../tests/Feature/FaxOutboxTest.php)|PARTIAL|
|F30|F|المجدول.|A - Paired tenant filters and one-minute boundary. Handset check open|Locate or complete implementation and run F check|[FaxOutboxTest](../../tests/Feature/FaxOutboxTest.php)|PARTIAL|
|F31|F|الفاشل.|A - Paired tenant filters and one-minute boundary. Handset check open|Locate or complete implementation and run F check|[FaxOutboxTest](../../tests/Feature/FaxOutboxTest.php)|PARTIAL|
|F32|F|الأرشيف.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|F33|F|قراءة مستندات PDF.|A - Existing path, proof outstanding|Locate or complete implementation and run F check|Open|BLOCKED|
|F34|F|تنزيل المستندات.|A - Existing path, proof outstanding|Locate or complete implementation and run F check|Open|BLOCKED|
|F35|F|إرسال فاكس من ملفات الهاتف.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F36|F|تصوير مستند بالكاميرا وتحويله إلى PDF.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F37|F|معاينة الصفحات قبل الإرسال.|Android pending refresh, preview and retry guards tested in JVM|Trace UI actions through switch delivery on Android|ee95c76 FaxDeliveryTest|PARTIAL|
|F38|F|إعادة المحاولة.|Android pending refresh, preview and retry guards tested in JVM|Trace UI actions through switch delivery on Android|ee95c76 FaxDeliveryTest|PARTIAL|
|F39|F|إشعارات الاستقبال ونتائج الإرسال.|C - Integration incomplete|Locate or complete implementation and run F check|Open|BLOCKED|
|B1|B|إنشاء خطط أسعار متعددة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B2|B|تعريف الأسعار حسب الدولة.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B3|B|تعريف الأسعار حسب مفتاح الدولة والبادئة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B4|B|دعم Longest Prefix Match.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B5|B|تعريف الأسعار حسب البوابة.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B6|B|تعريف الأسعار حسب المؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B7|B|تعريف الأسعار حسب الامتداد.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B8|B|أسعار المكالمات الدولية والمحلية.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B9|B|أسعار الخطوط الأرضية والمحمولة.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B10|B|رسوم فتح المكالمة.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B11|B|تكلفة الدقيقة والثانية.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B12|B|الحد الأدنى لمدة المحاسبة.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B13|B|فترات التقريب مثل 1/1 و30/6 و60/60.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B14|B|اختلاف الأسعار حسب الوقت والأيام.|Scheduled windows, ISO weekdays and minute bands in UTC. Boundaries and delayed CDR use call start. Reservation takes precedence|Retain regression coverage for this clause|dd4cc94 ScheduledRateTest|VERIFIED|
|B15|B|تاريخ بداية ونهاية صلاحية التعريفة.|Scheduled windows, ISO weekdays and minute bands in UTC. Boundaries and delayed CDR use call start. Reservation takes precedence|Retain regression coverage for this clause|dd4cc94 ScheduledRateTest|VERIFIED|
|B16|B|استيراد وتصدير جداول الأسعار CSV.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B17|B|الاحتفاظ بتاريخ تعديل الأسعار.|Scheduled versions preserved|Track all legacy edits and account reassignment|dd4cc94 ScheduledRateTest|PARTIAL|
|B18|B|معاينة أثر التعريفة قبل تفعيلها.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B19|B|Prepaid.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B20|B|Postpaid.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B21|B|رصيد مستقل لكل مؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B22|B|حدود استهلاك لكل امتداد.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B23|B|شحن الرصيد يدويًا بصلاحيات محددة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B24|B|الخصم والتسويات والاسترداد.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B25|B|حدود الائتمان.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B26|B|تنبيهات انخفاض الرصيد.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B27|B|إيقاف المكالمات المدفوعة عند نفاد الرصيد حسب السياسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B28|B|حساب الزمن المتبقي للمكالمة.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B29|B|حجز الرصيد للمكالمات المتزامنة.|Two blocked PostgreSQL sessions compete for 0.25 USD. One admitted, one denied, one hold|Retain regression across both PHP versions|[ConcurrentAdmissionTest](../../tests/Feature/ConcurrentAdmissionTest.php)|VERIFIED|
|B30|B|تحرير الرصيد المحجوز عند انتهاء المكالمة.|Scoped reserved sum shown by account budget and released at settlement. Replay and policy denial tested|Retain regression coverage for this clause|OutboundAdmissionTest, Accounts/Show.tsx|VERIFIED|
|B31|B|منع الخصم المكرر.|Failed settlement rolls back. Replay leaves one CDR and one debit, other tenant hold unchanged|Retain regression across both PHP versions|[OutboundAdmissionTest](../../tests/Feature/OutboundAdmissionTest.php)|VERIFIED|
|B32|B|منع تجاوز الرصيد بسبب المكالمات المتزامنة.|Two blocked PostgreSQL sessions compete for 0.25 USD. One admitted, one denied, one hold|Retain regression across both PHP versions|[ConcurrentAdmissionTest](../../tests/Feature/ConcurrentAdmissionTest.php)|VERIFIED|
|B33|B|دعم استثناءات أرقام الطوارئ وفق السياسات والقوانين المعمول بها.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B34|B|حساب التكلفة الفعلية من بيانات CDR الموثوقة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B35|B|الاعتماد على مدة الإجابة الفعلية للمكالمة وفق التعريفة.|Seven answered seconds in a 60 s call rate as 12 seconds, zero and unfinished records excluded|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B36|B|عدم احتساب المكالمات الفاشلة أو غير المجابة إلا عند وجود رسوم تعاقدية صريحة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B37|B|دعم المكالمات المحولة والمتعددة المسارات.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B38|B|التمييز بين Call Legs والمكالمة الأصلية.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B39|B|معالجة الأحداث المكررة أو المتأخرة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B40|B|منع تكرار المحاسبة باستخدام Idempotency.|Failed settlement rolls back. Replay leaves one CDR and one debit, other tenant hold unchanged|Retain regression across both PHP versions|[OutboundAdmissionTest](../../tests/Feature/OutboundAdmissionTest.php)|VERIFIED|
|B41|B|استخدام Decimal أو Fixed-Point بدل Floating Point.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B42|B|دعم العملات المختلفة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B43|B|تثبيت نسخة التعريفة المستخدمة لكل مكالمة.|Reserved tariff survives repricing. Unreserved calls need tariff history|Exercise full B path above|[OutboundAdmissionTest](../../tests/Feature/OutboundAdmissionTest.php)|IMPLEMENTED NOT VERIFIED|
|B44|B|سجل محاسبي غير قابل للتعديل المباشر.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B45|B|تنفيذ التصحيحات بقيود عكسية موثقة.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B46|B|مطابقة استهلاك النظام مع سجلات مزود الخدمة.|A - Local supplier statement matched by account, UTC date, UUID and seconds. Optional expected wholesale checked at aca5952. Duplicate, foreign, missing and mismatched statements rejected|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B47|B|فصل تكلفة الشراء عن سعر البيع.|A - Local supplier statement matched by account, UTC date, UUID and seconds. Optional expected wholesale checked at aca5952. Duplicate, foreign, missing and mismatched statements rejected|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B48|B|حساب الأرباح والهامش لكل بوابة وعميل.|C - Wholesale, gross and percentage by gateway and account. Multiple named gateways still need a combined fixture|Locate or complete implementation and run B check|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|PARTIAL|
|B49|B|إنشاء الفواتير الشهرية تلقائيًا.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B50|B|فواتير مفصلة ومختصرة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B51|B|ترقيم فريد للفواتير.|A - Existing path, proof outstanding|Locate or complete implementation and run B check|Open|BLOCKED|
|B52|B|دعم الضرائب القابلة للتهيئة.|Scoped rates, boundary rejection, aggregate rounding and fixed draft tax|Retain regression coverage for this clause|beeb9bc InvoiceTaxTest, CallRatingTest|VERIFIED|
|B53|B|الخصومات والرسوم الإضافية.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B54|B|الاشتراكات الشهرية.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B55|B|الحزم والدقائق المجانية.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B56|B|الفواتير المدفوعة وغير المدفوعة والمتأخرة.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B57|B|تسجيل المدفوعات والتسويات.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B58|B|إنشاء PDF احترافي بالعربية والإنجليزية.|AR and EN A4 print-to-PDF via browser. Checked rendered totals and absence of application controls|Retain regression coverage for this clause|c3ac2e5 qa-invoice-print.mjs, CallRatingTest|VERIFIED|
|B59|B|إرسال الفواتير بالبريد الإلكتروني.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B60|B|تصدير CSV.|Scoped invoice CSV reconciles line values and rejects foreign invoice|Retain regression coverage for this clause|CallRatingTest|VERIFIED|
|B61|B|كشف حساب كامل لكل مؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B62|B|عدم إجراء معاملات مالية حقيقية أو ربط بوابة دفع خارجية مدفوعة دون إذن.|A - Existing path, proof outstanding|Locate or complete implementation and run B check|Open|BLOCKED|
|B63|B|الرصيد الحالي.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B64|B|الرصيد المحجوز.|Scoped reserved sum shown by account budget and released at settlement. Replay and policy denial tested|Retain regression coverage for this clause|OutboundAdmissionTest, Accounts/Show.tsx|VERIFIED|
|B65|B|الاستهلاك اليومي والأسبوعي والشهري.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B66|B|إجمالي الدقائق.|A - Two posted calls aggregate to 0.400 min and GBP 0.004940 with gateway grouping, ACL and adjacent period checks|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B67|B|تكلفة المكالمات.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B68|B|أعلى الامتدادات استهلاكًا.|A - Group billed cost by extension. Rank by minutes separately|Locate or complete implementation and run B check|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|PARTIAL|
|B69|B|أعلى الدول والوجهات تكلفة.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B70|B|استهلاك كل بوابة.|A - Two posted calls aggregate to 0.400 min and GBP 0.004940 with gateway grouping, ACL and adjacent period checks|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B71|B|تكلفة شراء المكالمات.|C - CLI statement totals. Dashboard integration pending|Locate or complete implementation and run B check|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|PARTIAL|
|B72|B|الإيرادات والأرباح.|C - CLI statement totals. Dashboard integration pending|Locate or complete implementation and run B check|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|PARTIAL|
|B73|B|المقارنة بين الفترات.|A - Two posted calls aggregate to 0.400 min and GBP 0.004940 with gateway grouping, ACL and adjacent period checks|Retain regression across both PHP versions|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|VERIFIED|
|B74|B|توقع نفاد الرصيد.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B75|B|التنبيهات عند الارتفاع غير المعتاد في الاستهلاك.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B76|B|حدود الإنفاق اليومية والشهرية.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B77|B|تقارير المكالمات الداخلية والخارجية.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B78|B|عرض الرصيد.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B79|B|عرض الاستهلاك.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B80|B|عرض تكلفة كل مكالمة.|A - Android account shows recent charges. Full call coverage pending|Locate or complete implementation and run B check|[CallRatingTest](../../tests/Feature/CallRatingTest.php)|PARTIAL|
|B81|B|عرض الفواتير وتنزيلها.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|B82|B|عرض الحدود المتبقية.|A - Android daily remaining subtracts holds. Check other limits and device display|Locate or complete implementation and run B check|[BillingUsageTest](../../android/app/src/test/java/com/nexvary/cx/BillingUsageTest.kt)|PARTIAL|
|B83|B|إشعارات انخفاض الرصيد.|B - Implementation gap to investigate|Locate or complete implementation and run B check|Open|BLOCKED|
|B84|B|تقدير تكلفة الدقيقة قبل الاتصال الخارجي.|First-minute quote on confirmation with rate. Missing tariff cannot invent a quote|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|B85|B|عرض البوابة المستخدمة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B86|B|عرض تكلفة المكالمة بعد انتهائها.|C - Integration incomplete|Locate or complete implementation and run B check|Open|BLOCKED|
|X1|X|قبول الأرقام الدولية الصحيحة.|International input normalized and shown. Every single digit substitution rejected across 7–15 digits|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|X2|X|عدم تغيير الرقم المدخل دون علم المستخدم.|International input normalized and shown. Every single digit substitution rejected across 7–15 digits|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|X3|X|عدم الاحتفاظ برقم سابق عند فشل اللصق.|Only part of the journey has evidence|Complete remaining clauses and run X test above|See X index|PARTIAL|
|X4|X|مطابقة بوابة الاتصال الصحيحة.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X5|X|عرض اسم البوابة قبل الاتصال.|Gateway shown before dial. Changed route prevents dispatch|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|X6|X|عرض التكلفة التقديرية عند توفر التعريفة.|First-minute quote on confirmation with rate. Missing tariff cannot invent a quote|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|X7|X|عرض أسباب الفشل الحقيقية.|HTTP and SIP 404 separated in PhoneFailureTest at bd1f4d3. Historical cause unknown|Exercise full X path above|[ExtensionsScreenTest / 4e7bdb5](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426)|IMPLEMENTED NOT VERIFIED|
|X8|X|توفير Request ID للتشخيص.|Request ID available for protected failure diagnostics including early denials. Unsafe identifiers rejected|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest, 181da3d|VERIFIED|
|X9|X|نجاح إعادة التحقق قبل بدء الاتصال.|Repeat preview required. Changed price, route or identity rejected. Matching review dispatches once to simulated engine|Retain regression coverage for this clause|[Android 15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426), PhonePreviewContractTest, PreviewDialTest|VERIFIED|
|X10|X|إرسال SIP INVITE للوجهة المعتمدة.|Synthetic engine received approved digits. Real INVITE unobserved|Run X device or switch journey above|[ExtensionsScreenTest / 4e7bdb5](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426)|FIELD TEST REQUIRED|
|X11|X|الصوت في الاتجاهين.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X12|X|إنهاء المكالمة بصورة سليمة.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X13|X|عدم تداخل زر الإغلاق مع شريط تنقل Android.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X14|X|الحفاظ على تسجيل الامتداد واستعادة الاتصال بعد تغير الشبكة.|Directory 404 retained the selected line and simulated registration. Network change on hardware pending|Run X device or switch journey above|[ExtensionsScreenTest / 4e7bdb5](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426)|FIELD TEST REQUIRED|
|X15|X|استمرار دعم طلب إخفاء الرقم وفق صلاحيات المؤسسة ودعم المزود.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|G1|G|تصميم موحد مع هوية NEXVARY.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G2|G|دعم العربية والإنجليزية.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G3|G|RTL وLTR.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G4|G|الوضع الليلي والنهاري.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G5|G|الشاشات المتجاوبة.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G6|G|البحث والتصفية والترتيب.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G7|G|Pagination للبيانات الكبيرة.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G8|G|حالات التحميل والنجاح والفشل.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G9|G|رسائل خطأ مفهومة.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G10|G|منع تداخل العناصر.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G11|G|تأكيد العمليات الحساسة.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G12|G|دعم إمكانية الوصول.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G13|G|تحديث البيانات اللحظية عند الحاجة.|C - Integration incomplete|Locate or complete implementation and run G check|Open|BLOCKED|
|G14|G|Multi-Tenant Isolation.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G15|G|RBAC.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G16|G|Least Privilege.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G17|G|حماية API.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G18|G|Rate Limiting.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G19|G|Audit Logs.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G20|G|حماية الملفات الصوتية والمستندات.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G21|G|منع الوصول إلى بيانات مؤسسة أخرى.|A - Tenant guards and recovery tests cover mobile pairing. Full platform matrix pending|Locate or complete implementation and run G check|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|PARTIAL|
|G22|G|التحقق من الملفات المرفوعة.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G23|G|حماية الأرصدة والسجلات المالية.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G24|G|عدم تسجيل كلمات المرور أو الرموز أو أسرار SIP.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G25|G|عدم تضمين أسرار داخل GitHub.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G26|G|عدم استخدام بيانات عملاء حقيقية داخل الاختبارات.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G27|G|عدم إضعاف المصادقة الحالية.|A - Tenant guards and recovery tests cover mobile pairing. Full platform matrix pending|Locate or complete implementation and run G check|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|PARTIAL|
|G28|G|مراجعة التبعيات والثغرات الأمنية.|A - Existing path, proof outstanding|Locate or complete implementation and run G check|Open|BLOCKED|
|G29|G|الحفاظ على التوافق مع سياسة المصادقة والرموز الاحتياطية الموجودة.|A - Tenant guards and recovery tests cover mobile pairing. Full platform matrix pending|Locate or complete implementation and run G check|[MobileExtensionPairingTest](../../tests/Feature/MobileExtensionPairingTest.php)|PARTIAL|
|G30|G|Unit Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G31|G|Integration Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G32|G|End-to-End Tests.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G33|G|Regression Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G34|G|FreeSWITCH SIP/RTP Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G35|G|API Contract Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G36|G|Database Migration Tests.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G37|G|Multi-Tenant Isolation Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G38|G|Android Unit and UI Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G39|G|Browser Tests بالعربية والإنجليزية.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G40|G|Billing Accuracy and Reconciliation Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G41|G|Backup and Restore Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G42|G|Upgrade and Rollback Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G43|G|10 مكالمات متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G44|G|25 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G45|G|50 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G46|G|100 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G47|G|250 مكالمة متزامنة عند توافر الموارد.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G48|G|CPU.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G49|G|RAM.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G50|G|Call Setup Time.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G51|G|Call Success Rate.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G52|G|Queue Wait Time.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G53|G|RTP Packet Loss.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G54|G|Jitter.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G55|G|Recording Integrity.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G56|G|Billing Accuracy.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G57|G|Database Latency.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G58|G|المؤسسات الحالية.|D - 11 to 12 with collision rollback and exact row digest after activation|Repeat 11 to 12 in Debian VM|[retention](../../scripts/panel/retention.php)|VERIFIED|
|G59|G|الامتدادات.|D - 11 to 12 with collision rollback and exact row digest after activation|Repeat 11 to 12 in Debian VM|[retention](../../scripts/panel/retention.php)|VERIFIED|
|G60|G|البوابات.|D - 11 to 12 with collision rollback and exact row digest after activation|Repeat 11 to 12 in Debian VM|[retention](../../scripts/panel/retention.php)|VERIFIED|
|G61|G|المسارات.|D - 11 to 12 with collision rollback and exact row digest after activation|Repeat 11 to 12 in Debian VM|[retention](../../scripts/panel/retention.php)|VERIFIED|
|G62|G|تسجيلات المكالمات.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G63|G|الرسائل الصوتية.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G64|G|بيانات الفاكس.|D - Fax inbox, owner authentication and security settings preserved. Full inventory pending|Locate or complete implementation and run G check|[retention](../../scripts/panel/retention.php)|PARTIAL|
|G65|G|سجلات CDR.|D - 11 to 12 with collision rollback and exact row digest after activation|Repeat 11 to 12 in Debian VM|[retention](../../scripts/panel/retention.php)|VERIFIED|
|G66|G|الأرصدة والتعريفات.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G67|G|حسابات المستخدمين.|D - Fax inbox, owner authentication and security settings preserved. Full inventory pending|Locate or complete implementation and run G check|[retention](../../scripts/panel/retention.php)|PARTIAL|
|G68|G|الأجهزة المقترنة.|D - Lab coverage needed|Locate or complete implementation and run G check|Open|BLOCKED|
|G69|G|إعدادات الأمان.|D - Fax inbox, owner authentication and security settings preserved. Full inventory pending|Locate or complete implementation and run G check|[retention](../../scripts/panel/retention.php)|PARTIAL|
|G70|G|مفاتيح التوقيع الحالية.|E - Original signing environment and installed device|Locate or complete implementation and run G check|Open|BLOCKED|

## Earlier open V1 requirements

Source [V1 release scope](../V1_RELEASE_SCOPE.md). Prior 53 verified, 22 partial, 151 outside the original V1 gate. Preserve those 151 in the source without treating them as current owner deferrals. Prior release gates still apply. The historical backlog and current acceptance differ on G0.0. Use the later scoped incident decision only for the known demo.

|ID|Requirement|Remaining acceptance step|Historical evidence|Status|
|---|---|---|---|---|
|CX01-003|Safe upgrades|Use the approved first-release policy and a migration-bearing reference archive. Complete the native upgrade, injected failure and rollback sequence on the pinned candidate.|[L70](../FEATURE-PARITY.md#l70) two real installed native revisions preserved login, configuration and media, [L90](../FEATURE-PARITY.md#l90) no prior published release or tag|PARTIAL|
|CX01-004|HTTPS domain access|Verify public DNS, publicly trusted renewal and external reachability.|[L68](../FEATURE-PARITY.md#l68) native trusted HTTPS and redirect, [L91](../FEATURE-PARITY.md#l91) isolated ACME HTTP-01 issuance and renewal|PARTIAL|
|CX07-009|Service health|Standalone monitoring covers eligible SIP gateways and authenticated CDR outcomes, with outage deduplication and recovery history. Idle or unavailable observations remain unknown. Qualify native and managed PBX alert delivery.|[L76](../FEATURE-PARITY.md#l76) standalone service interruption, [L83](../FEATURE-PARITY.md#l83) native read-only lab with continued RTP and backend recovery · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths)|PARTIAL|
|CX07-014|Updates|Verify approved publisher signature on a supported release.|[L67](../FEATURE-PARITY.md#l67) verified pinned CI archive, [L70](../FEATURE-PARITY.md#l70) applied update and rollback on native Debian 12|PARTIAL|
|CX07-003|Granular RBAC / ACLs|Web call reports, CSV exports and SMS resolve an active organization before reading or writing. All declared Web PBX handlers and explicit Android management guards were checked. Live tenant/operator qualification follows the release gates.|[A9](../FEATURE-PARITY.md#a9) role, token ability and tenant tests · [Operator and audit follow-up](engineering/CURRENT-ACCEPTANCE.md#cx07-003-operator-role-ownership-and-token-scope) · [Route inventory and explicit Android grants](engineering/V1-ACL-ROUTES.md) · [Call control](engineering/V1-OPERATOR-AUTHORIZATION.md) · [Provisioning actions](engineering/V1-PROVISIONING-ACTIONS.md) · [Recording actions](engineering/V1-RECORDING-ACTIONS.md) · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths) · [Final five implementation evidence](engineering/V1-INDEPENDENT-REVIEW.md#final-five-implementation)|PARTIAL|
|CX07-011|Audit|Repeat export, retention and checkpoint verification on the pinned host. Prove independent custody of the original checkpoint.|[Scoped attribution and export](engineering/CURRENT-ACCEPTANCE.md#m19-organization-audit-attribution-and-export), [detail retention and hold](engineering/CURRENT-ACCEPTANCE.md#m19-audit-detail-retention-and-hold)|PARTIAL|
|CX07-016|Fraud controls / destination restrictions|Exercise native freeze controls and qualify managed policy recovery after a CDR outage. Destination restrictions, concurrent-call limits and reservations have isolated SIP evidence.|[A9](../FEATURE-PARITY.md#a9) freeze authorization · [Selective live gateway freeze](engineering/CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift)|PARTIAL|
|CX13-003|Encrypted credentials|Prove key rotation and recovery on native and managed installs.|[A9](../FEATURE-PARITY.md#a9) encryption and serialization tests, [D9](../FEATURE-PARITY.md#d9) credential continuity|PARTIAL|
|CX13-008|Fraud Protection Center|Operator delivery has a durable mail outbox and bounded retry. Complete the managed CDR interruption and approved external alert transport qualification.|[A9](../FEATURE-PARITY.md#a9) freeze policy tests · [Live freeze and recovery](engineering/CURRENT-ACCEPTANCE.md#selective-gateway-freeze-and-authorized-lift)|PARTIAL|
|CX02-001|Extensions|Complete sustained concurrent load and legacy migration acceptance.|[D7](../FEATURE-PARITY.md#d7) Sofia and worker reconciliation, [L84](../FEATURE-PARITY.md#l84) actual native extension lifecycle|PARTIAL|
|CX02-004|Gateways / trunks|Verify additional transport and authorized external carrier cases.|[L84](../FEATURE-PARITY.md#l84) native registration, failure recovery, credential retention and explicit UDP/TCP signaling|PARTIAL|
|CX02-007|Inbound / outbound routing|Verify routing and fallback with an authorized carrier.|[L85](../FEATURE-PARITY.md#l85) native inbound, [L88](../FEATURE-PARITY.md#l88) native outbound with tenant CDR, and [L93](../FEATURE-PARITY.md#l93) prioritized native fallback and busy response · [Connected two-tenant journey](engineering/V1-ACCEPTANCE-CLOSURE.md#hosted-connected-journey)|PARTIAL|
|CX02-008|Caller ID / privacy|Check caller ID and privacy with an authorized provider.|[A9](../FEATURE-PARITY.md#a9) PHPUnit|PARTIAL|
|CX13-005|Gateway Center (health, reconnect, stats)|Gateway detail shows Sofia counters, bounded live outbound counts, the last successful connection observed by the monitor, technical failures, costs and available caller-leg RTP/MOS. Repeat observation and reconnect checks in native and approved carrier or managed profiles.|[D9](../FEATURE-PARITY.md#d9) real Sofia status and reconnect via lifecycle controls; [Gateway detail and scoped statistics](engineering/V1-ACCEPTANCE-CLOSURE.md#review-of-the-24-baseline-partial-requirements). · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths)|PARTIAL|
|CX04-006|Operator panel / live calls|Verify full operator controls and scalability with sustained concurrent calls.|[L12](../FEATURE-PARITY.md#l12) live call listing scoped to tenant; [L3](../FEATURE-PARITY.md#l3) managed count · [60-second hosted operator profile](engineering/V1-ACCEPTANCE-CLOSURE.md#hosted-connected-journey)|PARTIAL|
|CX12-005|Responsive desktop / mobile|V1 Web lists and forms support narrow and desktop views. The populated Chromium sweep exercised both text directions at 320 and 1440 CSS px. The Android gateway lifecycle passed at 280 dp with RTL layout and larger text.|[Q8](../FEATURE-PARITY.md#q8) four setup/dashboard cases and [Q5](../FEATURE-PARITY.md#q5) catalog at 390/1440 px · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths) · [Final five implementation evidence](engineering/V1-INDEPENDENT-REVIEW.md#final-five-implementation)|PARTIAL|
|CX12-006|Bilingual Arabic / English RTL / LTR|Web operational forms, call records, pairing and recovery use English and Arabic locale text. Android exposes both app languages and the gateway layout handles RTL. Physical device locale checks remain in qualification.|[L21](../FEATURE-PARITY.md#l21) locale persisted by account, bilingual views and no loss of the guide search while switching language · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths) · [Final five implementation evidence](engineering/V1-INDEPENDENT-REVIEW.md#final-five-implementation)|PARTIAL|
|CX12-014|Empty / loading / error states|Call record filters and paging, SMS threads, password reset and pairing show operation state. Native management surfaces announce loading or errors. Gateway confirmation preserves retry context on a recoverable failure and clears stale access on denial.|[Q8](../FEATURE-PARITY.md#q8) wizard failure and empty states; [D9](../FEATURE-PARITY.md#d9) native state transitions · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths) · [Final five implementation evidence](engineering/V1-INDEPENDENT-REVIEW.md#final-five-implementation)|PARTIAL|
|CX12-015|Navigation order, roles, breadcrumbs and search|The web shell exposes role-filtered search, active links, breadcrumbs and a skip link. Android management routes are subject to server-reported capabilities. Complete the remaining web and mobile acceptance checks.|[Q8](../FEATURE-PARITY.md#q8) administration/navigation visibly exercised|PARTIAL|
|CX12-016|Keyboard navigation, focus and non-color cues|Semantic labels, headings, keyboard focus, live status, readable text and themed contrast cover V1 Web and Android management paths. Repeat the physical-device assistive technology journey during qualification.|[Q8](../FEATURE-PARITY.md#q8) browser coverage for common forms · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths) · [Final five implementation evidence](engineering/V1-INDEPENDENT-REVIEW.md#final-five-implementation)|PARTIAL|
|CX12-017|Confirmation and destructive action states|Web delete, archive, extension disable, device revoke, suspension and audit-retention actions use accessible confirmations or explicit typed prerequisites. Exercise the remaining native flows on the device qualification profile.|[D9](../FEATURE-PARITY.md#d9) scoped native gateway confirmations · [Web provisioning dialogs](engineering/V1-PROVISIONING-ACTIONS.md) · [Recording dialog](engineering/V1-RECORDING-ACTIONS.md) · [Independent review](engineering/V1-INDEPENDENT-REVIEW.md#changed-paths)|PARTIAL|
|CX12-018|Independent branding and third-party acknowledgements|Web exposes the source notices and Android displays its bundled Linphone SDK and GPL texts. Complete distribution and artifact-level license review.|Static inventory [T](../FEATURE-PARITY.md#t), product and compatibility labels|PARTIAL|
