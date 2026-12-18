# Phase 12 acceptance | b6f95da

## Update 16 checkpoint

[Verified IDs and remaining clauses](CURRENT-ACCEPTANCE.md#update-16) supersede the historical Q/R/V/F status for the candidate. The engineering floors are Q 25/42, R 14/36, V 12/35 and F 10/39. Keep the original phase counts below for audit. [Debian, Android and release status](PUBLIC-QUALIFICATION-LEDGER.md#update-16).

## Update 14 follow-up for X1–15

See [Stage 1 qualification](CURRENT-ACCEPTANCE.md#stage-1--update-14). The corrective branch adds scoped date filtering, gateway review checks and fail-closed SIP behavior. The isolated normal, private and normal sequence and 403 rejection tests provide signaling evidence for X10 and X15. Physical handset and carrier qualification remain open. Historical counts below are unchanged.

For [14.1 at `64ac074c`](PUBLIC-QUALIFICATION-LEDGER.md#update-141-signing-checkpoint), X10 and X15 still require authorized carrier identity and privacy display, two-way audio and CDR evidence on the paired handset after upgrade. Workflow registration passed in [PR #13](https://github.com/nexvary/NEXVARY-CX-Cloud/pull/13). Signing and field gates remain open.

Each ID requires all clauses, including choices listed beneath it. Partial work earns no full credit. Common UX, safety, load, recovery and compatibility gates apply across modules. Count Android features in their parent module. Track outbound separately. Require code path and permissions for implementation, backend-to-client and switch traces for integration, isolated positive and negative tests for verification, authorized device/carrier evidence for field acceptance, and all gates before release.

|Module|Baseline code / tests|Reference capabilities and gaps|Evidence required|
|---|---|---|---|
|Q|CallQueueController, memberships, Form, ManagedQueueProvisioningService, CallQueueAssignmentTest|FusionPBX queues/agents, 3CX callback. Fixed longest idle, no dedicated mobile queue route found.|Tenant-scoped XML, actual distribution, failover and SLA via SIP plus device actions|
|R|RecordingService, recording_deletions, Recordings, mobile media, RecordingRetentionTest|FusionPBX recording and CDR. Header alone passes without audio. Hold unproven.|Authorized playback, consent, bytes, audit, hold and retention race|
|V|VoicemailMailbox, extension identity, mobile voicemail, VoicemailMailboxTest|3CX greeting and PIN. English prompts hardcoded. Empty audio accepted.|SIP deposit, MWI, web and phone state, cross-tenant denial|
|F|FaxOutbox, pbx_fax_jobs, Outbox, FaxOutboxTest|FusionPBX send, FreePBX Fax Pro web send, 3CX inbound PDF. Replay may enqueue twice. Native upload unverified.|Two endpoints, decoded pages, retries and duplicate suppression|
|B|RatingEngine, ledger, reservations, billing routes and BillingScreen, CallRatingTest|FreePBX allocation by trunk/user. Minute quote and provider reconciliation need evidence.|Exact charges against independent CDR, parallel holds, owner visibility and invoices|

Sources: [FusionPBX](https://docs.fusionpbx.com/en/latest/applications.html), [fax](https://docs.fusionpbx.com/en/latest/applications/fax_server.html), [FreePBX](https://www.freepbx.org/add-on/call-accounting/), [Fax Pro](https://www.freepbx.org/add-on/fax-pro/), [3CX queues](https://www.3cx.com/docs/manual/call-center-queues/), [fax](https://www.3cx.com/docs/manual/fax-server/), [user manual](https://www.3cx.com/user-manual/). Unconfirmed competitor capabilities remain unknown.

## الوحدة الأولى — Call Queues

طوّر نظامًا متكاملًا لإدارة طوابير المكالمات مرتبطًا فعليًا بمحرك FreeSWITCH.

المطلوب:

- Q1 إنشاء وتعديل وحذف وتعطيل الطوابير.
- Q2 تخصيص رقم داخلي لكل طابور.
- Q3 إضافة الموظفين والوكلاء وإزالتهم.
- Q4 دعم الوكلاء الثابتين والديناميكيين.
- Q5 تسجيل دخول وخروج الوكلاء.
- Q6 حالات الوكيل:

   Available
   Busy
   On Break
   Offline
   Wrap-up
   Paused

- Q7 دعم استراتيجيات توزيع المكالمات:

   - Ring All
   - Round Robin
   - Longest Idle
   - Least Talk Time
   - Fewest Calls
   - Sequential
   - Random
   - Priority Based

- Q8 تحديد أولوية الوكلاء ومستوياتهم.
- Q9 تحديد الحد الأقصى للمتصلين المنتظرين.
- Q10 تحديد الحد الأقصى لمدة الانتظار.
- Q11 الموسيقى أثناء الانتظار.
- Q12 رسائل الترحيب والتنبيهات الدورية.
- Q13 إعلان ترتيب المتصل في الطابور.
- Q14 تقدير مدة الانتظار.
- Q15 إعادة الاتصال بالعميل Queue Callback.
- Q16 التحويل التلقائي عند عدم الرد.
- Q17 التحويل عند امتلاء الطابور.
- Q18 التحويل عند عدم وجود وكلاء.
- Q19 التحويل إلى البريد الصوتي أو طابور آخر أو IVR.
- Q20 جداول ساعات العمل والعطلات.
- Q21 تحديد وقت الراحة بين المكالمات.
- Q22 التعامل مع انقطاع اتصال الوكيل.
- Q23 منع فقد المكالمات أو توزيع المكالمة نفسها مرتين.
- Q24 دعم تسجيل مكالمات الطابور وفق السياسات.

لوحة المشرف اللحظية:

- Q25 عدد المكالمات المنتظرة.
- Q26 عدد المكالمات النشطة.
- Q27 الوكلاء المتاحون والمشغولون.
- Q28 أطول مدة انتظار.
- Q29 متوسط زمن الرد.
- Q30 متوسط مدة المكالمة.
- Q31 المكالمات المتروكة.
- Q32 المكالمات المجابة.
- Q33 Service Level.
- Q34 SLA.
- Q35 أداء كل وكيل.
- Q36 الرسوم البيانية والتقارير اليومية والشهرية.
- Q37 تصدير CSV وPDF.

دعم الإدارة من Android:

- Q38 عرض الطوابير.
- Q39 عرض الإحصائيات اللحظية.
- Q40 تغيير حالة الوكيل.
- Q41 الدخول والخروج من الطابور.
- Q42 إدارة أعضاء الطابور حسب الصلاحيات.

استخدم إمكانيات FreeSWITCH الفعلية مثل mod_callcenter عند ملاءمتها، وتجنب إنشاء محرك توزيع مكرر دون ضرورة هندسية.

## الوحدة الثانية — Call Recording

استكمل نظام تسجيل المكالمات بصورة مناسبة للاستخدام المؤسسي.

المطلوب:

- R1 تسجيل المكالمات الواردة.
- R2 تسجيل المكالمات الصادرة.
- R3 تسجيل المكالمات الداخلية.
- R4 تسجيل مكالمات الطوابير.
- R5 التسجيل حسب المؤسسة.
- R6 التسجيل حسب الامتداد.
- R7 التسجيل حسب البوابة والمسار.
- R8 التسجيل التلقائي واليدوي وفق الصلاحيات.
- R9 إيقاف التسجيل مؤقتًا واستئنافه.
- R10 دعم التسجيل ثنائي القناة عند توفره.
- R11 دعم WAV وصيغ مضغوطة مناسبة.
- R12 ربط التسجيل بسجل المكالمة CDR وUUID.
- R13 التعامل الصحيح مع المكالمات المحولة والمتعددة الأطراف.
- R14 منع فقد الملف عند الانقطاع المفاجئ.
- R15 التحقق من سلامة الملفات واكتشاف التسجيلات الفارغة.
- R16 فهرسة التسجيلات والبحث المتقدم.
- R17 مشغل صوت احترافي داخل لوحة التحكم.
- R18 التحكم في سرعة التشغيل والتقديم والتأخير.
- R19 تنزيل التسجيلات المصرح بها.
- R20 تصدير التسجيلات المحددة.
- R21 سياسات الاحتفاظ التلقائي.
- R22 حصص التخزين لكل مؤسسة.
- R23 تنبيهات اقتراب امتلاء مساحة التخزين.
- R24 تشفير التسجيلات أثناء النقل والتخزين.
- R25 دعم التخزين المحلي وS3 Compatible Storage.
- R26 سجل تدقيق لكل عملية استماع وتنزيل وحذف.
- R27 منع الوصول المباشر إلى روابط التسجيلات.
- R28 دعم Legal Hold لمنع الحذف عند الحاجة.
- R29 دعم سياسات الإشعار والموافقة على التسجيل وفق المتطلبات القانونية.
- R30 حماية البيانات الحساسة أثناء المكالمات.

تطبيق Android:

- R31 عرض التسجيلات المصرح بها.
- R32 البحث والتصفية.
- R33 تشغيل التسجيل.
- R34 التنزيل وفق الصلاحيات.
- R35 عرض بيانات المكالمة المرتبطة بالتسجيل.
- R36 التحكم بالتسجيل أثناء المكالمة عند السماح بذلك.

لا تسمح بتسجيل خفي يتجاوز سياسات المؤسسة أو متطلبات الموافقة القانونية.

## الوحدة الثالثة — Voicemail

طوّر نظام بريد صوتي متكامل مرتبطًا بالامتدادات والطوابير.

المطلوب:

- V1 إنشاء صندوق بريد صوتي لكل امتداد.
- V2 صناديق بريد صوتي مشتركة.
- V3 تخصيص كلمة مرور أو PIN آمن.
- V4 رسائل الترحيب الشخصية.
- V5 تسجيل الترحيب من الهاتف.
- V6 رفع ملفات الترحيب من لوحة التحكم.
- V7 رسائل مختلفة حسب أوقات العمل.
- V8 التحويل عند الانشغال.
- V9 التحويل عند عدم الرد.
- V10 التحويل عند عدم التسجيل.
- V11 تحديد مدة الرنين قبل التحويل.
- V12 تحديد الحد الأقصى لطول الرسالة.
- V13 تحديد الحد الأقصى لحجم الصندوق.
- V14 مؤشر الرسائل الجديدة MWI.
- V15 الاستماع من هاتف SIP.
- V16 الاستماع من لوحة التحكم.
- V17 إرسال البريد الصوتي إلى البريد الإلكتروني.
- V18 دعم إرفاق الملف الصوتي.
- V19 إعادة توجيه الرسائل لمستخدم آخر وفق الصلاحيات.
- V20 حفظ الرسائل وأرشفتها وحذفها واستعادتها.
- V21 تصنيف الرسائل إلى جديدة ومقروءة ومحفوظة.
- V22 سياسات الاحتفاظ والتنظيف التلقائي.
- V23 إشعارات الرسائل الجديدة.
- V24 دعم اللغة العربية والإنجليزية للقوائم الصوتية.
- V25 الحماية من محاولات تخمين PIN.
- V26 حماية الملفات وعزل المؤسسات.

تطبيق Android:

أنشئ تجربة Visual Voicemail متكاملة تشمل:

- V27 صندوق الوارد.
- V28 عدد الرسائل غير المقروءة.
- V29 اسم المتصل ورقمه.
- V30 تاريخ الرسالة ومدتها.
- V31 تشغيل الرسالة.
- V32 إعادة الاتصال بالمتصل.
- V33 الحفظ والحذف.
- V34 تسجيل وتعديل رسالة الترحيب.
- V35 الإشعارات الفورية.

اربط الوظائف فعليًا بمحرك FreeSWITCH وتحقق من مزامنة حالة الرسائل بين الهاتف والخادم ولوحة التحكم.

## الوحدة الرابعة — Fax Server

استكمل خادم فاكس مؤسسي متكامل يدعم الإرسال والاستقبال الحقيقي.

المطلوب:

- F1 إنشاء صناديق فاكس متعددة.
- F2 تخصيص رقم فاكس لكل مؤسسة أو قسم.
- F3 استقبال الفاكس عبر SIP.
- F4 إرسال الفاكس عبر SIP.
- F5 دعم T.38 متى دعمه مزود الخدمة.
- F6 دعم G.711 Fax Pass-through عند ملاءمته.
- F7 التكامل مع mod_spandsp عند توفره.
- F8 دعم PDF وTIFF.
- F9 تحويل المستندات إلى الصيغ المطلوبة بصورة آمنة.
- F10 إرسال مستندات متعددة الصفحات.
- F11 إنشاء صفحة غلاف احترافية.
- F12 دفتر عناوين الفاكس.
- F13 جدولة إرسال الفاكس.
- F14 إعادة المحاولة تلقائيًا وفق سياسة محددة.
- F15 منع إرسال المستند نفسه مرتين دون قصد.
- F16 عرض حالة الإرسال لحظيًا.
- F17 عرض عدد الصفحات المرسلة والمستلمة.
- F18 عرض أسباب الفشل الفعلية.
- F19 تقارير تأكيد الإرسال.
- F20 Fax-to-Email.
- F21 Email-to-Fax مع التحقق من هوية المرسل وصلاحياته.
- F22 الأرشفة والبحث.
- F23 تحديد حصص الاستخدام والتخزين.
- F24 حماية المستندات وتشفيرها.
- F25 إدارة صلاحيات الأقسام والمستخدمين.
- F26 الاحتفاظ بسجل تدقيق كامل.

تطبيق Android:

استكمل تبويب الفاكس الموجود ليشمل:

- F27 صندوق الوارد.
- F28 الصادر.
- F29 قيد الإرسال.
- F30 المجدول.
- F31 الفاشل.
- F32 الأرشيف.
- F33 قراءة مستندات PDF.
- F34 تنزيل المستندات.
- F35 إرسال فاكس من ملفات الهاتف.
- F36 تصوير مستند بالكاميرا وتحويله إلى PDF.
- F37 معاينة الصفحات قبل الإرسال.
- F38 إعادة المحاولة.
- F39 إشعارات الاستقبال ونتائج الإرسال.

اختبر الإرسال والاستقبال باستخدام مختبر فاكس حقيقي أو طرفين معزولين يدعمان بروتوكولات الفاكس، ولا تعتبر إنشاء ملف PDF دليلًا على نجاح إرسال الفاكس.

## الوحدة الخامسة — Billing & Usage Management

هذه الوحدة ذات أولوية استراتيجية خاصة لتحويل NEXVARY CX Cloud إلى منصة اتصالات قابلة للتسويق التجاري وإدارة العملاء.

طوّر نظام فوترة مستقلًا داخل المنصة ومتكاملًا مع FreeSWITCH وCDR.

A. إدارة التعريفات والأسعار

- B1 إنشاء خطط أسعار متعددة.
- B2 تعريف الأسعار حسب الدولة.
- B3 تعريف الأسعار حسب مفتاح الدولة والبادئة.
- B4 دعم Longest Prefix Match.
- B5 تعريف الأسعار حسب البوابة.
- B6 تعريف الأسعار حسب المؤسسة.
- B7 تعريف الأسعار حسب الامتداد.
- B8 أسعار المكالمات الدولية والمحلية.
- B9 أسعار الخطوط الأرضية والمحمولة.
- B10 رسوم فتح المكالمة.
- B11 تكلفة الدقيقة والثانية.
- B12 الحد الأدنى لمدة المحاسبة.
- B13 فترات التقريب مثل 1/1 و30/6 و60/60.
- B14 اختلاف الأسعار حسب الوقت والأيام.
- B15 تاريخ بداية ونهاية صلاحية التعريفة.
- B16 استيراد وتصدير جداول الأسعار CSV.
- B17 الاحتفاظ بتاريخ تعديل الأسعار.
- B18 معاينة أثر التعريفة قبل تفعيلها.

B. إدارة الأرصدة

- B19 Prepaid.
- B20 Postpaid.
- B21 رصيد مستقل لكل مؤسسة.
- B22 حدود استهلاك لكل امتداد.
- B23 شحن الرصيد يدويًا بصلاحيات محددة.
- B24 الخصم والتسويات والاسترداد.
- B25 حدود الائتمان.
- B26 تنبيهات انخفاض الرصيد.
- B27 إيقاف المكالمات المدفوعة عند نفاد الرصيد حسب السياسة.
- B28 حساب الزمن المتبقي للمكالمة.
- B29 حجز الرصيد للمكالمات المتزامنة.
- B30 تحرير الرصيد المحجوز عند انتهاء المكالمة.
- B31 منع الخصم المكرر.
- B32 منع تجاوز الرصيد بسبب المكالمات المتزامنة.
- B33 دعم استثناءات أرقام الطوارئ وفق السياسات والقوانين المعمول بها.

C. محرك المحاسبة

- B34 حساب التكلفة الفعلية من بيانات CDR الموثوقة.
- B35 الاعتماد على مدة الإجابة الفعلية للمكالمة وفق التعريفة.
- B36 عدم احتساب المكالمات الفاشلة أو غير المجابة إلا عند وجود رسوم تعاقدية صريحة.
- B37 دعم المكالمات المحولة والمتعددة المسارات.
- B38 التمييز بين Call Legs والمكالمة الأصلية.
- B39 معالجة الأحداث المكررة أو المتأخرة.
- B40 منع تكرار المحاسبة باستخدام Idempotency.
- B41 استخدام Decimal أو Fixed-Point بدل Floating Point.
- B42 دعم العملات المختلفة.
- B43 تثبيت نسخة التعريفة المستخدمة لكل مكالمة.
- B44 سجل محاسبي غير قابل للتعديل المباشر.
- B45 تنفيذ التصحيحات بقيود عكسية موثقة.
- B46 مطابقة استهلاك النظام مع سجلات مزود الخدمة.
- B47 فصل تكلفة الشراء عن سعر البيع.
- B48 حساب الأرباح والهامش لكل بوابة وعميل.

D. الفواتير

- B49 إنشاء الفواتير الشهرية تلقائيًا.
- B50 فواتير مفصلة ومختصرة.
- B51 ترقيم فريد للفواتير.
- B52 دعم الضرائب القابلة للتهيئة.
- B53 الخصومات والرسوم الإضافية.
- B54 الاشتراكات الشهرية.
- B55 الحزم والدقائق المجانية.
- B56 الفواتير المدفوعة وغير المدفوعة والمتأخرة.
- B57 تسجيل المدفوعات والتسويات.
- B58 إنشاء PDF احترافي بالعربية والإنجليزية.
- B59 إرسال الفواتير بالبريد الإلكتروني.
- B60 تصدير CSV.
- B61 كشف حساب كامل لكل مؤسسة.
- B62 عدم إجراء معاملات مالية حقيقية أو ربط بوابة دفع خارجية مدفوعة دون إذن.

E. لوحة إدارة الاستهلاك

أنشئ Dashboard احترافية تعرض:

- B63 الرصيد الحالي.
- B64 الرصيد المحجوز.
- B65 الاستهلاك اليومي والأسبوعي والشهري.
- B66 إجمالي الدقائق.
- B67 تكلفة المكالمات.
- B68 أعلى الامتدادات استهلاكًا.
- B69 أعلى الدول والوجهات تكلفة.
- B70 استهلاك كل بوابة.
- B71 تكلفة شراء المكالمات.
- B72 الإيرادات والأرباح.
- B73 المقارنة بين الفترات.
- B74 توقع نفاد الرصيد.
- B75 التنبيهات عند الارتفاع غير المعتاد في الاستهلاك.
- B76 حدود الإنفاق اليومية والشهرية.
- B77 تقارير المكالمات الداخلية والخارجية.

F. Android Billing

أضف داخل التطبيق:

- B78 عرض الرصيد.
- B79 عرض الاستهلاك.
- B80 عرض تكلفة كل مكالمة.
- B81 عرض الفواتير وتنزيلها.
- B82 عرض الحدود المتبقية.
- B83 إشعارات انخفاض الرصيد.
- B84 تقدير تكلفة الدقيقة قبل الاتصال الخارجي.
- B85 عرض البوابة المستخدمة.
- B86 عرض تكلفة المكالمة بعد انتهائها.

تخضع جميع البيانات المالية لصلاحيات المستخدم والمؤسسة، ولا يحصل المستخدم العادي على تكاليف الشراء أو أرباح المالك.

## ثالثًا — استكمال الاتصال الخارجي في Android

حافظ على الإصلاحات السابقة للإصدار 11.

راجع التطبيق والخادم وتأكد من:

- X1 قبول الأرقام الدولية الصحيحة.
- X2 عدم تغيير الرقم المدخل دون علم المستخدم.
- X3 عدم الاحتفاظ برقم سابق عند فشل اللصق.
- X4 مطابقة بوابة الاتصال الصحيحة.
- X5 عرض اسم البوابة قبل الاتصال.
- X6 عرض التكلفة التقديرية عند توفر التعريفة.
- X7 عرض أسباب الفشل الحقيقية.
- X8 توفير Request ID للتشخيص.
- X9 نجاح إعادة التحقق قبل بدء الاتصال.
- X10 إرسال SIP INVITE للوجهة المعتمدة.
- X11 الصوت في الاتجاهين.
- X12 إنهاء المكالمة بصورة سليمة.
- X13 عدم تداخل زر الإغلاق مع شريط تنقل Android.
- X14 الحفاظ على تسجيل الامتداد واستعادة الاتصال بعد تغير الشبكة.
- X15 استمرار دعم طلب إخفاء الرقم وفق صلاحيات المؤسسة ودعم المزود.

لا تعدّل إعدادات Telnyx الحية ولا تتجاوز سياسات الاتصال أو الفوترة.

لا تعتبر الاتصال الخارجي من Android مقبولًا نهائيًا دون اختبار فعلي.

## رابعًا — متطلبات الواجهة وتجربة الاستخدام

طبّق على الوحدات الخمس:

- G1 تصميم موحد مع هوية NEXVARY.
- G2 دعم العربية والإنجليزية.
- G3 RTL وLTR.
- G4 الوضع الليلي والنهاري.
- G5 الشاشات المتجاوبة.
- G6 البحث والتصفية والترتيب.
- G7 Pagination للبيانات الكبيرة.
- G8 حالات التحميل والنجاح والفشل.
- G9 رسائل خطأ مفهومة.
- G10 منع تداخل العناصر.
- G11 تأكيد العمليات الحساسة.
- G12 دعم إمكانية الوصول.
- G13 تحديث البيانات اللحظية عند الحاجة.

حافظ على تصميم النظام الحالي، ولا تنفذ إعادة تصميم شاملة للمنصة.

لا تضع أزرارًا وهمية أو وظائف غير مرتبطة بالخادم.

خامسًا — الأمن والاستقرار

التزم بالمتطلبات التالية:

- G14 Multi-Tenant Isolation.
- G15 RBAC.
- G16 Least Privilege.
- G17 حماية API.
- G18 Rate Limiting.
- G19 Audit Logs.
- G20 حماية الملفات الصوتية والمستندات.
- G21 منع الوصول إلى بيانات مؤسسة أخرى.
- G22 التحقق من الملفات المرفوعة.
- G23 حماية الأرصدة والسجلات المالية.
- G24 عدم تسجيل كلمات المرور أو الرموز أو أسرار SIP.
- G25 عدم تضمين أسرار داخل GitHub.
- G26 عدم استخدام بيانات عملاء حقيقية داخل الاختبارات.
- G27 عدم إضعاف المصادقة الحالية.
- G28 مراجعة التبعيات والثغرات الأمنية.
- G29 الحفاظ على التوافق مع سياسة المصادقة والرموز الاحتياطية الموجودة.

سادسًا — اختبارات القبول

نفذ اختبارات حقيقية للوحدات الخمس تشمل:

- G30 Unit Tests.
- G31 Integration Tests.
- G32 End-to-End Tests.
- G33 Regression Tests.
- G34 FreeSWITCH SIP/RTP Tests.
- G35 API Contract Tests.
- G36 Database Migration Tests.
- G37 Multi-Tenant Isolation Tests.
- G38 Android Unit and UI Tests.
- G39 Browser Tests بالعربية والإنجليزية.
- G40 Billing Accuracy and Reconciliation Tests.
- G41 Backup and Restore Tests.
- G42 Upgrade and Rollback Tests.

اختبارات الضغط داخل مختبر معزول حسب الموارد المتاحة:

- G43 10 مكالمات متزامنة.
- G44 25 مكالمة متزامنة.
- G45 50 مكالمة متزامنة.
- G46 100 مكالمة متزامنة.
- G47 250 مكالمة متزامنة عند توافر الموارد.

سجل لكل مستوى:

- G48 CPU.
- G49 RAM.
- G50 Call Setup Time.
- G51 Call Success Rate.
- G52 Queue Wait Time.
- G53 RTP Packet Loss.
- G54 Jitter.
- G55 Recording Integrity.
- G56 Billing Accuracy.
- G57 Database Latency.

نفذ اختبار تحمل مستمر لمدة ساعة على الأقل ضمن قدرة المختبر الفعلية.

اختبر فقد الاتصال وإعادة التشغيل والأحداث المتكررة وانقطاع قاعدة البيانات وامتلاء التخزين في بيئة اختبار معزولة فقط.

يمنع إجراء اختبارات الضغط على الخادم الإنتاجي.

لا تجرِ مكالمات خارجية مدفوعة أو ترسل فاكسات حقيقية إلى أطراف خارجية دون إذني.

سابعًا — التوافق والترقية

حافظ على:

- G58 المؤسسات الحالية.
- G59 الامتدادات.
- G60 البوابات.
- G61 المسارات.
- G62 تسجيلات المكالمات.
- G63 الرسائل الصوتية.
- G64 بيانات الفاكس.
- G65 سجلات CDR.
- G66 الأرصدة والتعريفات.
- G67 حسابات المستخدمين.
- G68 الأجهزة المقترنة.
- G69 إعدادات الأمان.
- G70 مفاتيح التوقيع الحالية.

استخدم Database Migrations آمنة ومتوافقة مع البيانات القائمة.

اختبر الترقية من الإصدار 11 إلى الإصدار 12.

تحقق أيضًا من مسار الترقية المدعوم للمستخدمين الذين ما زالوا على الإصدار 10.

لا تفترض أن الخادم الحي تمت ترقيته إلى 11 دون التحقق.

نفذ اختبار استعادة نسخة احتياطية واختبار الرجوع عند فشل التحديث.

## Stabilization decision after 2a35da0

All clauses above remain binding. [Current evidence and per-ID decisions](MASTER-CLOSURE-REGISTER.md) supersede the opening snapshot as a progress report. G43 through G47 are deferred by owner. Any reactivation needs a separate decision. Historical success does not close them. [Tests](PHASE-12-TEST-RESULTS.md), [gaps](PHASE-12-GAP-ANALYSIS.md), [performance](PHASE-12-PERFORMANCE.md), [release gates](PHASE-12-RELEASE-READINESS.md).

## Recovery review against 99f4075

|Decision|At intake|Reviewed|
|---|---:|---:|
|Verified|6|26|
|Implemented not verified|33|27|
|Partial|96|112|
|Blocked|165|135|
|Field test required|18|18|
|Deferred by owner|5|5|

Verification is 26/323 (8.05%) and 26/318 (8.18%). The implementation floor counts distinct verified and implemented-only rows. The intake summary of 41 does not reconcile with 6 + 33, so use the individual IDs. No additional integration or field credit is inferred. The 20 newly verified IDs include existing paths with new or reviewed evidence.

The 22 legacy items remain separate. CX01-003/004 and CX07-009/014 overlap G41–42 and G58–70. CX07-003/011/016 and CX13-003/008 overlap G14–29 and B27–33. CX02-001/004/007/008, CX13-005 and CX04-006 overlap X1–15 and G34. CX12-005/006/014–018 overlap G1–13 and G38–39. Distribution notices still require artifact review.

## Continuous delivery from c45bd56 through f27e4ce

|Scope|Revision and local evidence|Still required|
|---|---|---|
|B46–47|aca5952 adds an optional fifth CSV column `expected_wholesale` to `nexvary:billing:reconcile`. Supply an independent cost in the account currency for each call. A difference of 0.000001 blocks margin output. Legacy four-column statements still work. CallRatingTest and RatingEngineTest passed 19 cases.|Validate the supplier tariff source and reconcile actual authorized statements. The command does not derive expected cost.|
|Q8|5051a9d preserves membership and availability on tier-only edits and rejects duplicate UUID spellings. CallQueueAssignmentTest passed seven cases.|Observe distribution across two agents and confirm failover.|
|X9, G14–15, fax|f27e4ce fixes PostgreSQL 42703 on restricted fax. The owner key is extensions.user_id. Phone preview, fax and managed outbound share the role check. PhoneClientTest, FaxOutboxTest and OutboundAdmissionTest passed 32 cases including role removal before confirmation.|Trace a registered handset, managed dispatcher, gateway, two-way audio, teardown and settlement. The database error does not explain the historical HTTP 404.|

The full local PHP 8.4.27 suite on isolated PostgreSQL 17 passed 736 tests with 10,652 assertions at f27e4ce. Four skipped cases need the CI concurrency fixture or managed FusionPBX gateway, inbound and outbound fixtures. Focused counts overlap the suite. No status promotion, production approval or capacity exercise. Design PR #33 remained at 0cc5f2b (1.0.0-rc.4). These server changes required no shared UI modification.

### R28 legal hold and retention

[ConcurrentRecordingHoldTest](../../tests/Feature/ConcurrentRecordingHoldTest.php) observes the worker blocked by the parent PostgreSQL session before commit. Hold first leaves one audit event and no deletion. Retention first refuses the later hold with HTTP 409 and leaves only the deletion request. Both orders passed three consecutive runs locally on PHP 8.4 and PostgreSQL 17. Together with RecordingRetentionTest, seven tests passed with 163 assertions. No live file was removed. Managed storage recovery remains open.

The race test truncates fixtures. It only runs on a disposable loopback PostgreSQL database named `nexvary_cx_test` in GitHub Actions or with explicit `CX_RECORDING_RACE_TEST=1`.

### G1–4 shared Design compatibility

Design `engineering/debian-installer` at `0cc5f2b665674cd1d7d92a9b48f250b927da72a9` is 1.0.0-rc.4. Use a trusted clean checkout there, run `npm ci` and `npm run build:packages`, then run `bash scripts/qa-design-compatibility.sh /path/to/NEXVARY-Design` from CX. Set `QA_CHROMIUM_PATH` if Chromium is outside /usr/bin/chromium. The script checks the revision and trusts the locally built outputs. It installs only in a temporary fixture.

|Lockfile|React|Inertia core|Vite|TypeScript|Recharts|
|---|---|---|---|---|---|
|CX|18.3.1|2.3.29|6.4.6|5.9.3|2.15.4|
|Design|19.2.8|3.11.0|8.3.5|5.9.3|3.11.3|

- **i18n and tokens** passed isolated strict TypeScript, Vite production build and Chromium checks on the CX stack. Arabic search normalized marks, kashida and two digit sets. English normalized case. Both directions and dark/light preference values reached the DOM. The test rejects a different Design revision. It does not apply global CSS or alter product dependencies.
- **admin, auth-ui, forms, icons, tables and ui** declare React 19 peers. Retain existing CX components and licensed artwork. Treat visual parity, fonts and redistribution notices separately.
- **charts** also depends on Recharts 3. **inertia** depends on core 3 and admin. Retain the current integrations until separate compatibility tests cover charts, navigation and forms. No peer override, second React renderer or SIP behavior change.

### Queue restart follow-up

[Docker run 49475184843](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49475184843) at f27e4ce failed awaiting the first recovered tenant A agent after switch restart. The queue tiers and caller entry checks had passed. The evidence does not identify the selected SIP contact. [Run 49475769208](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49475769208) later passed with the original fixture. Use the existing Sofia contact check for both recovered synthetic agents to rule out stale endpoint selection. Keep the original answer deadline, tenant, media and CDR assertions. A passing rerun alone cannot establish the earlier cause.

[Cloud CI at c6c5fe9](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49476115549) passed 739 tests with 10,670 assertions on each of PHP 8.3 and 8.5. Three managed fixtures skipped. The release decision stays unchanged.

## Android outbound diagnosis after c10b9c4

|Gate|Change and test|Boundary|
|---|---|---|
|X7–8|181da3d adds an ID to early preview refusals. PhoneClientTest reproduces setup 404, disabled gateway, unmatched digits, no route, blocked PBX and throttling. The current middleware records approved external formats as well. PHP 8.4 and PostgreSQL 17 passed 37 phone, PBX mode and admission cases with 730 assertions.|A missing historical request ID prevents attribution. Never infer a gateway failure from HTTP status alone.|
|X7–10|bd1f4d3 checks the Linphone account username and realm at INVITE. HTTP and SIP errors use separate messages. The SIP failure dialog uses the last preview ID, outside the quote comparison.|A preview ID identifies the HTTPS operation. It is not a SIP Call-ID. No carrier proof.|
|X9, X14|4e7bdb5 keeps registration and removes stale directory entries on directory 404. Authentication failures still remove the revoked session. PhoneFailureTest, PreviewDialTest and PhonePreviewContractTest passed 12 JVM cases on Kotlin 2.0.21. ExtensionsScreenTest covers changed routes and dispatch to a synthetic engine.|Require a handset trace across network change, audio, teardown and final billing.|

### Trace a reported 404

1. Record the phase shown on the device, time and random request ID in the restricted support system. Keep credentials, phone numbers, customer records and raw logs out of GitHub.
2. For HTTP 404, look up the exact ID under `phone.preview.failed`. The server distinguishes `https_required`, `organization_unconfigured` and `organization_unavailable` without disclosing setup details to the client. After authentication, check `no_active_route`, `destination_unmatched` or `gateway_unavailable`. An internal lookup can return `extension_unavailable`.
3. Without a recognized response header, check the installed version, proxy routing and HTTPS POST path `/api/mobile/v1/phone/preview` in authorized logs. A missing header does not prove where the response originated.
4. For SIP 404, check `phone.preview.approved` at info level for the confirmation ID. Only the ID, HTTP status and approved format are included. Correlate with authorized switch events independently. Confirm active identity, route, actual dial string and destination on a synthetic trace. Do not retry via a less restrictive gateway or change carrier settings.

### Managed web fixtures at bd1f4d3

All three unmodified tests passed separately against disposable PostgreSQL 17 databases, FusionPBX schema 53c822d, the native CX broker and isolated FreeSWITCH 1.10.11. ManagedFusionPbxGatewayLiveTest passed 432 assertions including Digest registration with a synthetic registrar. ManagedFusionPbxInboundLiveTest passed 31 assertions including tenant CDR isolation. ManagedFusionPbxOutboundLiveTest passed seven assertions including publishing two routes. A loopback XML adapter projected the gateway rows for Sofia and a socket acceptor replaced systemd activation. Native vendor XML generation, optional A-leg capture, external calls and production readiness remain open.

The [disposable managed web lab](../../scripts/managed-web-lab/README.md) repeated all 470 assertions against 4e7bdb5 and 7965299. The PHP 8.3 CI job on Phase 12 pushes invokes the isolated Debian PHP 8.4 lab separately. Ordinary Pest runs continue to skip the three privileged fixtures outside the lab. Check the dedicated step before reporting a pass.

### GitHub verification of the outbound and managed changes

|Scope|Revision|Result and limits|
|---|---|---|
|X1–2, X5–10, X14|[Android 4e7bdb5](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49485893426)|Unit tests and builds passed. The Android 15 emulator completed 28 tests. ExtensionsScreenTest retained registration on directory 404, displayed a preview 404 with a trace ID, blocked the changed route and handed approved digits to a synthetic SIP engine exactly once. No actual INVITE or audio claim.|
|Preview and billing regression|[CX 01fce15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49486230451)|PHP 8.3 and 8.5 each passed 741 tests with 10,761 assertions. The default suite skipped the three managed tests.|
|Managed web fixtures|[Dedicated step at 01fce15](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/49486230451)|All three passed inside the isolated Debian lab launched from the PHP 8.3 job. The lab itself runs PHP 8.4. Counts were 432 gateway, 31 inbound and 7 outbound assertions. Separate local reproduction at the same SHA also passed.|

## Current functional review since 04d54bb

The [register](MASTER-CLOSURE-REGISTER.md) supersedes historical counts above. Verification moved from 26/323 (8.05%) to 61/323 (18.89%). Implementation moved from 53/323 (16.41%) to 66/323 (20.43%). Newly verified IDs are Q1 Q2 Q3 Q5 Q7 Q8 Q21 Q25 Q26 Q28 R12 R15 R17 R18 R23 R28 V14 V16 V26 F13 F15 B14 B15 B30 B52 B58 B60 B64 B84 X1 X2 X5 X6 X8 X9.

Of 323 clauses, 61 are verified, 5 implemented awaiting verification, 109 partial, 127 blocked, 16 awaiting field tests and five deferred. The remaining blocked rows comprise 21 evidence gaps, 47 possible missing implementations, 37 incomplete integrations, 21 lab gaps and 1 device/signing dependency. These are investigation categories. Preserve all subclauses and G43–G47. No release or field credit.

### Review of the original 27

The register links the newly proven clauses to their tests. Five of the original 27 still require evidence. Q38 and Q42 need native UI list and permission-change journeys, B43 needs version history across unreserved legacy edits and account changes, X4 needs the actual gateway correlated with the approval, and X7 needs attributable failure evidence. The original 404 remains unresolved. The two additional integrated paths are V16 and V26 through the native switch, application, web response and mobile API. MWI events were observed at the switch. Handset indication is a separate field check.

The two-agent queue lab used 16 sequential calls and one winner per bridge. Repeat with `bash scripts/queue-lab/run.sh`. Use `bash scripts/voicemail-lab/run.sh` to check synthetic deposit, decoded playback, one matching SMTP attachment and MWI changes. See [Design usage](../design/FIELD-008-INTEGRATION.md) for the pinned production builds. No private packages are required for public CI.

### Authorized handset checklist for X4 and X7–15

1. On an approved Android device and test carrier, select one registered SIP identity. Use a synthetic authorized destination and note app revision, UTC time and network. Test gestures and three-button navigation.
2. Deny the route once. Record the sanitized request ID and whether the response is HTTP or SIP. Confirm registration survives a directory 404. A changed quote or route must result in zero INVITEs.
3. Restore the test route. Match digits, gateway, allowed caller privacy and first-minute quote across both previews. Confirm once. Match the single INVITE and selected gateway to admission by test UUID. Check privacy only with provider permission.
4. Send different test tones in both directions. Verify received audio, visible hang-up control, BYE and cleared channels. Match one CDR and debit, no remaining reservation and no duplicate debit after replay.
5. Change network, verify re-registration and repeat. Keep only sanitized evidence with no identifiers from customers, media, credentials or SIP dumps. Stop on any unexpected destination or charge.
