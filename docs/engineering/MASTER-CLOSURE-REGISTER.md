# Phase 12 closure register

Baseline 2a35da0. The [original clauses](PHASE-12-ACCEPTANCE.md) control, including all sublists. Counts below are conservative evidence floors, not a code coverage measurement. BLOCKED means evidence or implementation mapping is missing. It does not establish absence of code. No historical V1 counts enter the 323. No field or release acceptance is inferred from component tests.

|Gate|All 323|Active 318|
|---|---:|---:|
|Implementation|41/323 (12.69%)|41/318 (12.89%)|
|Integration|5/323 (1.55%)|5/318 (1.57%)|
|Verification|6/323 (1.86%)|6/318 (1.89%)|
|Field|0/323 (0.00%)|0/318 (0.00%)|
|Production|0/323 (0.00%)|0/318 (0.00%)|

|Module|Count|Implemented|Integrated|Verified|Field|Release|
|---|---:|---:|---:|---:|---:|---:|
|Q|42|10|0|0|0|0|
|R|36|5|0|0|0|0|
|V|35|4|0|0|0|0|
|F|39|2|0|0|0|0|
|B|86|11|5|6|0|0|
|X|15|9|0|0|0|0|
|G|70|0|0|0|0|0|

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
|Q1|Q|إنشاء وتعديل وحذف وتعطيل الطوابير.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|Q2|Q|تخصيص رقم داخلي لكل طابور.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|Q3|Q|إضافة الموظفين والوكلاء وإزالتهم.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|Q4|Q|دعم الوكلاء الثابتين والديناميكيين.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q5|Q|تسجيل دخول وخروج الوكلاء.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q6|Q|حالات الوكيل:|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q7|Q|دعم استراتيجيات توزيع المكالمات:|Endpoint evidence missing|Run Q device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|Q8|Q|تحديد أولوية الوكلاء ومستوياتهم.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|Q9|Q|تحديد الحد الأقصى للمتصلين المنتظرين.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q10|Q|تحديد الحد الأقصى لمدة الانتظار.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q11|Q|الموسيقى أثناء الانتظار.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q12|Q|رسائل الترحيب والتنبيهات الدورية.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q13|Q|إعلان ترتيب المتصل في الطابور.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q14|Q|تقدير مدة الانتظار.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q15|Q|إعادة الاتصال بالعميل Queue Callback.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q16|Q|التحويل التلقائي عند عدم الرد.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q17|Q|التحويل عند امتلاء الطابور.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q18|Q|التحويل عند عدم وجود وكلاء.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q19|Q|التحويل إلى البريد الصوتي أو طابور آخر أو IVR.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q20|Q|جداول ساعات العمل والعطلات.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q21|Q|تحديد وقت الراحة بين المكالمات.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q22|Q|التعامل مع انقطاع اتصال الوكيل.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q23|Q|منع فقد المكالمات أو توزيع المكالمة نفسها مرتين.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q24|Q|دعم تسجيل مكالمات الطابور وفق السياسات.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q25|Q|عدد المكالمات المنتظرة.|Code located, acceptance trace incomplete|Exercise full Q path above|QueueSnapshot / 2b521e0|IMPLEMENTED NOT VERIFIED|
|Q26|Q|عدد المكالمات النشطة.|Code located, acceptance trace incomplete|Exercise full Q path above|QueueSnapshot / 2b521e0|IMPLEMENTED NOT VERIFIED|
|Q27|Q|الوكلاء المتاحون والمشغولون.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q28|Q|أطول مدة انتظار.|Code located, acceptance trace incomplete|Exercise full Q path above|QueueSnapshot / 2b521e0|IMPLEMENTED NOT VERIFIED|
|Q29|Q|متوسط زمن الرد.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q30|Q|متوسط مدة المكالمة.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q31|Q|المكالمات المتروكة.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q32|Q|المكالمات المجابة.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q33|Q|Service Level.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q34|Q|SLA.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q35|Q|أداء كل وكيل.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q36|Q|الرسوم البيانية والتقارير اليومية والشهرية.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q37|Q|تصدير CSV وPDF.|No complete criterion-specific trace mapped|Locate or complete implementation and run Q check|Open|BLOCKED|
|Q38|Q|عرض الطوابير.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|Q39|Q|عرض الإحصائيات اللحظية.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q40|Q|تغيير حالة الوكيل.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q41|Q|الدخول والخروج من الطابور.|Only part of the journey has evidence|Complete remaining clauses and run Q test above|See Q index|PARTIAL|
|Q42|Q|إدارة أعضاء الطابور حسب الصلاحيات.|Code located, acceptance trace incomplete|Exercise full Q path above|See Q index|IMPLEMENTED NOT VERIFIED|
|R1|R|تسجيل المكالمات الواردة.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R2|R|تسجيل المكالمات الصادرة.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R3|R|تسجيل المكالمات الداخلية.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R4|R|تسجيل مكالمات الطوابير.|Endpoint evidence missing|Run R device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|R5|R|التسجيل حسب المؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R6|R|التسجيل حسب الامتداد.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R7|R|التسجيل حسب البوابة والمسار.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R8|R|التسجيل التلقائي واليدوي وفق الصلاحيات.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R9|R|إيقاف التسجيل مؤقتًا واستئنافه.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R10|R|دعم التسجيل ثنائي القناة عند توفره.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R11|R|دعم WAV وصيغ مضغوطة مناسبة.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R12|R|ربط التسجيل بسجل المكالمة CDR وUUID.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R13|R|التعامل الصحيح مع المكالمات المحولة والمتعددة الأطراف.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R14|R|منع فقد الملف عند الانقطاع المفاجئ.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R15|R|التحقق من سلامة الملفات واكتشاف التسجيلات الفارغة.|Code located, acceptance trace incomplete|Exercise full R path above|WaveAudioTest / 0fbb0e6|IMPLEMENTED NOT VERIFIED|
|R16|R|فهرسة التسجيلات والبحث المتقدم.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R17|R|مشغل صوت احترافي داخل لوحة التحكم.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R18|R|التحكم في سرعة التشغيل والتقديم والتأخير.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R19|R|تنزيل التسجيلات المصرح بها.|Code located, acceptance trace incomplete|Exercise full R path above|See R index|IMPLEMENTED NOT VERIFIED|
|R20|R|تصدير التسجيلات المحددة.|Code located, acceptance trace incomplete|Exercise full R path above|See R index|IMPLEMENTED NOT VERIFIED|
|R21|R|سياسات الاحتفاظ التلقائي.|Code located, acceptance trace incomplete|Exercise full R path above|See R index|IMPLEMENTED NOT VERIFIED|
|R22|R|حصص التخزين لكل مؤسسة.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R23|R|تنبيهات اقتراب امتلاء مساحة التخزين.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R24|R|تشفير التسجيلات أثناء النقل والتخزين.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R25|R|دعم التخزين المحلي وS3 Compatible Storage.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R26|R|سجل تدقيق لكل عملية استماع وتنزيل وحذف.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R27|R|منع الوصول المباشر إلى روابط التسجيلات.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R28|R|دعم Legal Hold لمنع الحذف عند الحاجة.|Code located, acceptance trace incomplete|Exercise full R path above|See R index|IMPLEMENTED NOT VERIFIED|
|R29|R|دعم سياسات الإشعار والموافقة على التسجيل وفق المتطلبات القانونية.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R30|R|حماية البيانات الحساسة أثناء المكالمات.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R31|R|عرض التسجيلات المصرح بها.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R32|R|البحث والتصفية.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R33|R|تشغيل التسجيل.|Only part of the journey has evidence|Complete remaining clauses and run R test above|See R index|PARTIAL|
|R34|R|التنزيل وفق الصلاحيات.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R35|R|عرض بيانات المكالمة المرتبطة بالتسجيل.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|R36|R|التحكم بالتسجيل أثناء المكالمة عند السماح بذلك.|No complete criterion-specific trace mapped|Locate or complete implementation and run R check|Open|BLOCKED|
|V1|V|إنشاء صندوق بريد صوتي لكل امتداد.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V2|V|صناديق بريد صوتي مشتركة.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V3|V|تخصيص كلمة مرور أو PIN آمن.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V4|V|رسائل الترحيب الشخصية.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V5|V|تسجيل الترحيب من الهاتف.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V6|V|رفع ملفات الترحيب من لوحة التحكم.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V7|V|رسائل مختلفة حسب أوقات العمل.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V8|V|التحويل عند الانشغال.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V9|V|التحويل عند عدم الرد.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V10|V|التحويل عند عدم التسجيل.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V11|V|تحديد مدة الرنين قبل التحويل.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V12|V|تحديد الحد الأقصى لطول الرسالة.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V13|V|تحديد الحد الأقصى لحجم الصندوق.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V14|V|مؤشر الرسائل الجديدة MWI.|Endpoint evidence missing|Run V device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|V15|V|الاستماع من هاتف SIP.|Endpoint evidence missing|Run V device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|V16|V|الاستماع من لوحة التحكم.|Code located, acceptance trace incomplete|Exercise full V path above|See V index|IMPLEMENTED NOT VERIFIED|
|V17|V|إرسال البريد الصوتي إلى البريد الإلكتروني.|Code located, acceptance trace incomplete|Exercise full V path above|See V index|IMPLEMENTED NOT VERIFIED|
|V18|V|دعم إرفاق الملف الصوتي.|Code located, acceptance trace incomplete|Exercise full V path above|See V index|IMPLEMENTED NOT VERIFIED|
|V19|V|إعادة توجيه الرسائل لمستخدم آخر وفق الصلاحيات.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V20|V|حفظ الرسائل وأرشفتها وحذفها واستعادتها.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V21|V|تصنيف الرسائل إلى جديدة ومقروءة ومحفوظة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V22|V|سياسات الاحتفاظ والتنظيف التلقائي.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V23|V|إشعارات الرسائل الجديدة.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V24|V|دعم اللغة العربية والإنجليزية للقوائم الصوتية.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V25|V|الحماية من محاولات تخمين PIN.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V26|V|حماية الملفات وعزل المؤسسات.|Code located, acceptance trace incomplete|Exercise full V path above|See V index|IMPLEMENTED NOT VERIFIED|
|V27|V|صندوق الوارد.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V28|V|عدد الرسائل غير المقروءة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V29|V|اسم المتصل ورقمه.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V30|V|تاريخ الرسالة ومدتها.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V31|V|تشغيل الرسالة.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V32|V|إعادة الاتصال بالمتصل.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V33|V|الحفظ والحذف.|Only part of the journey has evidence|Complete remaining clauses and run V test above|See V index|PARTIAL|
|V34|V|تسجيل وتعديل رسالة الترحيب.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|V35|V|الإشعارات الفورية.|No complete criterion-specific trace mapped|Locate or complete implementation and run V check|Open|BLOCKED|
|F1|F|إنشاء صناديق فاكس متعددة.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F2|F|تخصيص رقم فاكس لكل مؤسسة أو قسم.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F3|F|استقبال الفاكس عبر SIP.|Endpoint evidence missing|Run F device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|F4|F|إرسال الفاكس عبر SIP.|Endpoint evidence missing|Run F device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|F5|F|دعم T.38 متى دعمه مزود الخدمة.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F6|F|دعم G.711 Fax Pass-through عند ملاءمته.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F7|F|التكامل مع mod_spandsp عند توفره.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F8|F|دعم PDF وTIFF.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F9|F|تحويل المستندات إلى الصيغ المطلوبة بصورة آمنة.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F10|F|إرسال مستندات متعددة الصفحات.|Endpoint evidence missing|Run F device or switch journey above|[SpanDSP only](PHASE-12-TEST-RESULTS.md#fax)|FIELD TEST REQUIRED|
|F11|F|إنشاء صفحة غلاف احترافية.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F12|F|دفتر عناوين الفاكس.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F13|F|جدولة إرسال الفاكس.|Code located, acceptance trace incomplete|Exercise full F path above|See F index|IMPLEMENTED NOT VERIFIED|
|F14|F|إعادة المحاولة تلقائيًا وفق سياسة محددة.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F15|F|منع إرسال المستند نفسه مرتين دون قصد.|Code located, acceptance trace incomplete|Exercise full F path above|FaxOutboxTest / 02121ed|IMPLEMENTED NOT VERIFIED|
|F16|F|عرض حالة الإرسال لحظيًا.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F17|F|عرض عدد الصفحات المرسلة والمستلمة.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F18|F|عرض أسباب الفشل الفعلية.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F19|F|تقارير تأكيد الإرسال.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F20|F|Fax-to-Email.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F21|F|Email-to-Fax مع التحقق من هوية المرسل وصلاحياته.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F22|F|الأرشفة والبحث.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F23|F|تحديد حصص الاستخدام والتخزين.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F24|F|حماية المستندات وتشفيرها.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F25|F|إدارة صلاحيات الأقسام والمستخدمين.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F26|F|الاحتفاظ بسجل تدقيق كامل.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F27|F|صندوق الوارد.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F28|F|الصادر.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F29|F|قيد الإرسال.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F30|F|المجدول.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F31|F|الفاشل.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F32|F|الأرشيف.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F33|F|قراءة مستندات PDF.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F34|F|تنزيل المستندات.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|F35|F|إرسال فاكس من ملفات الهاتف.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F36|F|تصوير مستند بالكاميرا وتحويله إلى PDF.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F37|F|معاينة الصفحات قبل الإرسال.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F38|F|إعادة المحاولة.|Only part of the journey has evidence|Complete remaining clauses and run F test above|See F index|PARTIAL|
|F39|F|إشعارات الاستقبال ونتائج الإرسال.|No complete criterion-specific trace mapped|Locate or complete implementation and run F check|Open|BLOCKED|
|B1|B|إنشاء خطط أسعار متعددة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B2|B|تعريف الأسعار حسب الدولة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B3|B|تعريف الأسعار حسب مفتاح الدولة والبادئة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B4|B|دعم Longest Prefix Match.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B5|B|تعريف الأسعار حسب البوابة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B6|B|تعريف الأسعار حسب المؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B7|B|تعريف الأسعار حسب الامتداد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B8|B|أسعار المكالمات الدولية والمحلية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B9|B|أسعار الخطوط الأرضية والمحمولة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B10|B|رسوم فتح المكالمة.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B11|B|تكلفة الدقيقة والثانية.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B12|B|الحد الأدنى لمدة المحاسبة.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B13|B|فترات التقريب مثل 1/1 و30/6 و60/60.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B14|B|اختلاف الأسعار حسب الوقت والأيام.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B15|B|تاريخ بداية ونهاية صلاحية التعريفة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B16|B|استيراد وتصدير جداول الأسعار CSV.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B17|B|الاحتفاظ بتاريخ تعديل الأسعار.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B18|B|معاينة أثر التعريفة قبل تفعيلها.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B19|B|Prepaid.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B20|B|Postpaid.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B21|B|رصيد مستقل لكل مؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B22|B|حدود استهلاك لكل امتداد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B23|B|شحن الرصيد يدويًا بصلاحيات محددة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B24|B|الخصم والتسويات والاسترداد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B25|B|حدود الائتمان.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B26|B|تنبيهات انخفاض الرصيد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B27|B|إيقاف المكالمات المدفوعة عند نفاد الرصيد حسب السياسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B28|B|حساب الزمن المتبقي للمكالمة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B29|B|حجز الرصيد للمكالمات المتزامنة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B30|B|تحرير الرصيد المحجوز عند انتهاء المكالمة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B31|B|منع الخصم المكرر.|Code located, acceptance trace incomplete|Exercise full B path above|See B index|IMPLEMENTED NOT VERIFIED|
|B32|B|منع تجاوز الرصيد بسبب المكالمات المتزامنة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B33|B|دعم استثناءات أرقام الطوارئ وفق السياسات والقوانين المعمول بها.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B34|B|حساب التكلفة الفعلية من بيانات CDR الموثوقة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B35|B|الاعتماد على مدة الإجابة الفعلية للمكالمة وفق التعريفة.|Code located, acceptance trace incomplete|Exercise full B path above|See B index|IMPLEMENTED NOT VERIFIED|
|B36|B|عدم احتساب المكالمات الفاشلة أو غير المجابة إلا عند وجود رسوم تعاقدية صريحة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B37|B|دعم المكالمات المحولة والمتعددة المسارات.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B38|B|التمييز بين Call Legs والمكالمة الأصلية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B39|B|معالجة الأحداث المكررة أو المتأخرة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B40|B|منع تكرار المحاسبة باستخدام Idempotency.|Code located, acceptance trace incomplete|Exercise full B path above|See B index|IMPLEMENTED NOT VERIFIED|
|B41|B|استخدام Decimal أو Fixed-Point بدل Floating Point.|Scoped rating logic exercised|Retain exact amount and prefix regressions|[PASS 63818ce](PHASE-12-TEST-RESULTS.md#rating)|VERIFIED|
|B42|B|دعم العملات المختلفة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B43|B|تثبيت نسخة التعريفة المستخدمة لكل مكالمة.|Code located, acceptance trace incomplete|Exercise full B path above|See B index|IMPLEMENTED NOT VERIFIED|
|B44|B|سجل محاسبي غير قابل للتعديل المباشر.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B45|B|تنفيذ التصحيحات بقيود عكسية موثقة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B46|B|مطابقة استهلاك النظام مع سجلات مزود الخدمة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B47|B|فصل تكلفة الشراء عن سعر البيع.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B48|B|حساب الأرباح والهامش لكل بوابة وعميل.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B49|B|إنشاء الفواتير الشهرية تلقائيًا.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B50|B|فواتير مفصلة ومختصرة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B51|B|ترقيم فريد للفواتير.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B52|B|دعم الضرائب القابلة للتهيئة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B53|B|الخصومات والرسوم الإضافية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B54|B|الاشتراكات الشهرية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B55|B|الحزم والدقائق المجانية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B56|B|الفواتير المدفوعة وغير المدفوعة والمتأخرة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B57|B|تسجيل المدفوعات والتسويات.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B58|B|إنشاء PDF احترافي بالعربية والإنجليزية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B59|B|إرسال الفواتير بالبريد الإلكتروني.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B60|B|تصدير CSV.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B61|B|كشف حساب كامل لكل مؤسسة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B62|B|عدم إجراء معاملات مالية حقيقية أو ربط بوابة دفع خارجية مدفوعة دون إذن.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B63|B|الرصيد الحالي.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B64|B|الرصيد المحجوز.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B65|B|الاستهلاك اليومي والأسبوعي والشهري.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B66|B|إجمالي الدقائق.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B67|B|تكلفة المكالمات.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B68|B|أعلى الامتدادات استهلاكًا.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B69|B|أعلى الدول والوجهات تكلفة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B70|B|استهلاك كل بوابة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B71|B|تكلفة شراء المكالمات.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B72|B|الإيرادات والأرباح.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B73|B|المقارنة بين الفترات.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B74|B|توقع نفاد الرصيد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B75|B|التنبيهات عند الارتفاع غير المعتاد في الاستهلاك.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B76|B|حدود الإنفاق اليومية والشهرية.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B77|B|تقارير المكالمات الداخلية والخارجية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B78|B|عرض الرصيد.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B79|B|عرض الاستهلاك.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B80|B|عرض تكلفة كل مكالمة.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B81|B|عرض الفواتير وتنزيلها.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B82|B|عرض الحدود المتبقية.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B83|B|إشعارات انخفاض الرصيد.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|B84|B|تقدير تكلفة الدقيقة قبل الاتصال الخارجي.|Code located, acceptance trace incomplete|Exercise full B path above|See B index|IMPLEMENTED NOT VERIFIED|
|B85|B|عرض البوابة المستخدمة.|Only part of the journey has evidence|Complete remaining clauses and run B test above|See B index|PARTIAL|
|B86|B|عرض تكلفة المكالمة بعد انتهائها.|No complete criterion-specific trace mapped|Locate or complete implementation and run B check|Open|BLOCKED|
|X1|X|قبول الأرقام الدولية الصحيحة.|Code located, acceptance trace incomplete|Exercise full X path above|PreviewDialTest / 38850cf|IMPLEMENTED NOT VERIFIED|
|X2|X|عدم تغيير الرقم المدخل دون علم المستخدم.|Code located, acceptance trace incomplete|Exercise full X path above|PreviewDialTest / 38850cf|IMPLEMENTED NOT VERIFIED|
|X3|X|عدم الاحتفاظ برقم سابق عند فشل اللصق.|Only part of the journey has evidence|Complete remaining clauses and run X test above|See X index|PARTIAL|
|X4|X|مطابقة بوابة الاتصال الصحيحة.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X5|X|عرض اسم البوابة قبل الاتصال.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X6|X|عرض التكلفة التقديرية عند توفر التعريفة.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X7|X|عرض أسباب الفشل الحقيقية.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X8|X|توفير Request ID للتشخيص.|Code located, acceptance trace incomplete|Exercise full X path above|See X index|IMPLEMENTED NOT VERIFIED|
|X9|X|نجاح إعادة التحقق قبل بدء الاتصال.|Code located, acceptance trace incomplete|Exercise full X path above|PreviewDialTest / 38850cf|IMPLEMENTED NOT VERIFIED|
|X10|X|إرسال SIP INVITE للوجهة المعتمدة.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X11|X|الصوت في الاتجاهين.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X12|X|إنهاء المكالمة بصورة سليمة.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X13|X|عدم تداخل زر الإغلاق مع شريط تنقل Android.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X14|X|الحفاظ على تسجيل الامتداد واستعادة الاتصال بعد تغير الشبكة.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|X15|X|استمرار دعم طلب إخفاء الرقم وفق صلاحيات المؤسسة ودعم المزود.|Endpoint evidence missing|Run X device or switch journey above|Lab only or pending|FIELD TEST REQUIRED|
|G1|G|تصميم موحد مع هوية NEXVARY.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G2|G|دعم العربية والإنجليزية.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G3|G|RTL وLTR.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G4|G|الوضع الليلي والنهاري.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G5|G|الشاشات المتجاوبة.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G6|G|البحث والتصفية والترتيب.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G7|G|Pagination للبيانات الكبيرة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G8|G|حالات التحميل والنجاح والفشل.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G9|G|رسائل خطأ مفهومة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G10|G|منع تداخل العناصر.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G11|G|تأكيد العمليات الحساسة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G12|G|دعم إمكانية الوصول.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G13|G|تحديث البيانات اللحظية عند الحاجة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G14|G|Multi-Tenant Isolation.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G15|G|RBAC.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G16|G|Least Privilege.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G17|G|حماية API.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G18|G|Rate Limiting.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G19|G|Audit Logs.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G20|G|حماية الملفات الصوتية والمستندات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G21|G|منع الوصول إلى بيانات مؤسسة أخرى.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G22|G|التحقق من الملفات المرفوعة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G23|G|حماية الأرصدة والسجلات المالية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G24|G|عدم تسجيل كلمات المرور أو الرموز أو أسرار SIP.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G25|G|عدم تضمين أسرار داخل GitHub.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G26|G|عدم استخدام بيانات عملاء حقيقية داخل الاختبارات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G27|G|عدم إضعاف المصادقة الحالية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G28|G|مراجعة التبعيات والثغرات الأمنية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G29|G|الحفاظ على التوافق مع سياسة المصادقة والرموز الاحتياطية الموجودة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G30|G|Unit Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G31|G|Integration Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G32|G|End-to-End Tests.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G33|G|Regression Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G34|G|FreeSWITCH SIP/RTP Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G35|G|API Contract Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G36|G|Database Migration Tests.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G37|G|Multi-Tenant Isolation Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G38|G|Android Unit and UI Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G39|G|Browser Tests بالعربية والإنجليزية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G40|G|Billing Accuracy and Reconciliation Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G41|G|Backup and Restore Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G42|G|Upgrade and Rollback Tests.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G43|G|10 مكالمات متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G44|G|25 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G45|G|50 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G46|G|100 مكالمة متزامنة.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G47|G|250 مكالمة متزامنة عند توافر الموارد.|Capacity work frozen|Preserve prior attempts. No rerun|[Freeze](PHASE-12-PERFORMANCE.md)|DEFERRED BY OWNER|
|G48|G|CPU.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G49|G|RAM.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G50|G|Call Setup Time.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G51|G|Call Success Rate.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G52|G|Queue Wait Time.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G53|G|RTP Packet Loss.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G54|G|Jitter.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G55|G|Recording Integrity.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G56|G|Billing Accuracy.|Only part of the journey has evidence|Complete remaining clauses and run G test above|See G index|PARTIAL|
|G57|G|Database Latency.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G58|G|المؤسسات الحالية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G59|G|الامتدادات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G60|G|البوابات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G61|G|المسارات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G62|G|تسجيلات المكالمات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G63|G|الرسائل الصوتية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G64|G|بيانات الفاكس.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G65|G|سجلات CDR.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G66|G|الأرصدة والتعريفات.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G67|G|حسابات المستخدمين.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G68|G|الأجهزة المقترنة.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G69|G|إعدادات الأمان.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|
|G70|G|مفاتيح التوقيع الحالية.|No complete criterion-specific trace mapped|Locate or complete implementation and run G check|Open|BLOCKED|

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
