# NEXVARY CX Cloud — تدقيق ما قبل التثبيت

**القرار الحالي NO-GO للتثبيت الميداني والإصدار التجاري.** هذا سجل اختبارات هندسية. يتغير القرار عند وجود أدلة مستقلة على البوابات المتبقية. لم يُستخدم خادم الشركة في هذا التدقيق.

## بيئة القياس

- Chromium وPlaywright على مشروع يعمل مع PostgreSQL 16 وRedis وFreeSWITCH معزولة. الحسابات التجريبية تضم مالكًا ومسؤولي مؤسستين ومشغّلًا وموظفًا.
- تضمّن السجل 455 رصدًا لمسار وحساب، و69 مكوّن واجهة مميزًا رُصد عند العرض. حالات الرصد هي 403=182, 503 (lab dependency)=6, HTTP 200=11, download started=12, rendered=244.
- تعني «rendered» أن Chromium حمّل مكوّن Inertia وفحص ظهور المحتوى ضمن العرض واللغة المستخدمة. تعني 403 أن الخادم منع الوصول في سياق الاختبار. تفاعلات الحفظ والحذف واختبارات البيانات التفصيلية لها بوابات مستقلة.
- رُصدت 98 وجهة داخلية من روابط DOM. تعتمد نتيجة المسارات الديناميكية على السجلات المتاحة في حسابات المختبر.
- استُبدل 16 عنوانًا خارجيًا للمزوّدين بعناوين عامة أعادت HTTP 200 من المختبر. أُخفي رابط Localphone بعد تعذر التحقق من موقعه. لم يُطلب عنوان موقع الشركة ضمن تجربة الروابط العامة. الاستجابة العامة لا تثبت عمل الخدمة التجارية.

أثبت الرصد النهائي صفر حالات 404 أو 500 وصفر عبور أفقي أو صفحة بيضاء في الحالات المرصودة. أبلغت ستة طلبات تشخيصية عن 503 عند غياب تهيئة WebRTC أو سياق عدّاد المكالمات على مستوى المنصة. فصل التقرير صلاحية الوصول عن نجاح العرض.
اجتاز Backend على PostgreSQL عدد 582 اختبارًا و7,963 تأكيدًا. حفظ Chromium إعداد إخفاء رقم المتصل بالعربية والإنجليزية ثم فتح النموذج مجددًا وأثبت بقاء الخيار. أثبت اختبار FreeSWITCH أن التجميع يصدر رقم anonymous واسم Anonymous وترويسة Privacy. أعادت تجربة الحزمة في GitHub فحص البصمات والمراجعة المثبتة، ونجح اختبار معالج التثبيت المرئي واختبار FreeSWITCH المستضاف. [التحقق من الأرشيف](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47908786517) [اختبار المعالج وSIP](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47908786523) تحققت رحلة متصفح مستقلة من MFA وحسابات وجلسات Redis لثلاثة مسؤولين، ثم علّقت حسابًا من واجهة المالك وأثبتت إبطال جلسته وبقاء الجلستين الأخريين وسجل التدقيق بعد إعادة التحميل.

## الإصلاحات وإعادة الاختبار

| الملاحظة | التغيير | دليل إعادة الاختبار |
|---|---|---|
| طلب `/pbx/flow-data` يعيد 403 عند فتح صفحة التدفقات دون مؤسسة للعمل | تطبيق سياق المؤسسة نفسه على مسار الصفحة، وإخفاء الرابط حتى يتوافر السياق | نتائج GET المرصودة في صف Call Flow |
| أزرار تنقل توصل المالك إلى مسارات مؤسسة دون عضوية | مطابقة القائمة ولوحة القيادة لقدرات الحساب وتوجيه أدوات المالك إلى دليل الإدارة | نتائج Chromium للمسارات المرصودة لكل دور |
| رابط WebRTC يظهر مع عدم تجهيز HTTPS أو مفتاح التسجيل | ربط إظهار الرابط بشروط جاهزية التسجيل نفسها | قد يعيد المسار التشخيصي المباشر 503 في المختبر عند عدم التهيئة |
| فشل ترحيل حسابات المنصة بسبب اختلاف UUID وحقل RBAC النصي | مطابقة نوع المعرّف في استعلام PostgreSQL وفصل علامة المالك عن الدور | ترحيل قاعدة فارغة واختبار `PlatformAdministratorsTest` |
| غياب إدارة مستقلة لحسابات مسؤولي المنصة | صفحة جديدة فوق RBAC الحالي مع MFA وتعيين كلمة المرور عبر وسيط Laravel وإبطال الجلسة والجهاز | اختبار ثلاث دعوات مستقلة، ومنع تعديل المالك والتصعيد، وتعليق حساب مع إبطال جلساته وتوكنه |
| مزوّدون يعيدون 404 أو 503 | تحديث روابط الدعم العامة في كتالوج مزوّدي SIP | فحص HTTP للعناوين البديلة |

## دليل خصوصية رقم المتصل على السلك

وُلّدت القاعدة بواسطة دالة التجميع الفعلية في التطبيق. بعد تحميل القاعدة في FreeSWITCH 1.10.11، أُنشئت مكالمة محلية إلى طرف UDP اصطناعي داخل مساحة الشبكة نفسها. التقط الطرف طلب Sofia الصادر. ظهرت القيم الآتية بعد تجريد وسم الجلسة العشوائي.

```text
INVITE sip:7777@127.0.0.1:5070 SIP/2.0
From: "Anonymous" <sip:anonymous@127.0.0.1>
Privacy: id
```

غاب الرقم الأصلي الاصطناعي عن ترويسة From. يثبت ذلك ربط قاعدة التطبيق بمحرك SIP المحلي. يبقى اختبار عبور الناقل ونقل الوسائط ضمن تأهيل المسار الميداني.

## بوابات القبول

| البوابة | الحالة |
|---|---|
| الحزمة المثبتة عبر توزيعة Debian كاملة بإقلاع systemd وتسجيل الدخول والاستعادة | مفتوحة. انتهت محاولة تشغيل systemd في حاوية Debian برمز 255 قبل التثبيت. أُجريت اختبارات سلامة الأرشيف والمراجعة المثبتة والتخطيط في حاوية أخرى |
| Android مرتبط بخدمات الحزمة المختارة مع تنفيذ اتصال فعلي | اجتازت ضوابط PBX والمؤسسات اختبار المحاكي. تغطي اختبارات API ربط وإبطال الأجهزة وعزل المؤسسات. يبقى ربط العميل بالخادم المثبت من الحزمة وإجراء اتصال ضمن مسار القبول. [اختبارات المحاكي](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/47908131786) |
| إخفاء رقم المتصل عبر SIP | اجتاز اختبار طلب SIP المحلي بالقيم المبينة أعلاه. يبقى تأهيل الناقل الخارجي مفتوحًا |
| كل نموذج وحالة بيانات وتصفية وإعادة تحميل لكل دور | مفتوحة. رصد العرض في جدول الصفحات أدناه مستقل عن اختبار العمليات |
| توصيل رسائل الدعوة عبر مزوّد البريد المعتمد | مفتوحة للتأهيل الميداني. اختبر Backend رمز التعيين وتحريره للاستخدام مرة واحدة ببديل إشعارات محلي |
| اعتماد خطة الإزالة والبدء بقاعدة جديدة أو ترحيل البيانات | مطلوب بعد إثبات ملكية النشر والتحقق من الاستعادة |
| التوقيع والتأهيل الميداني والقدرة الإنتاجية | [سجل التأهيل](../V1_CANDIDATE_QUALIFICATION.md) و[تسليم Work](WORK-DEPLOYMENT-HANDOVER.md) |

## سجل الصفحات والمسارات

تظل المسارات المشروطة غير مختبرة عندما لم تُنشأ بياناتها التجريبية، حتى لو ظهر تنفيذها في حصر Laravel.

| الصفحة | URL | الصلاحيات | خدمة أو واجهة | نتيجة التجربة | الخلل والإصلاح ودليل الإعادة |
|---|---|---|---|---|---|
| Dashboard/Index | `/` | Signed-in, verified session | `Inertia link` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Admin/Guide | `/admin` | Signed-in, verified session | `GuideController@index` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Admin/CallFreeze | `/admin/call-freeze` | Signed-in, verified session | `CallFreezeController@index, POST /admin/call-freeze` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| admin.diagnostics.export | `/admin/maintenance/export` | Signed-in, verified session | `GuideController@exportDiagnostics` | 403 3, download started 2 | رصد المسار ضمن الحسابات المبينة. |
| admin.audit.export | `/admin/security/export` | Signed-in, verified session | `GuideController@exportAudit, PATCH /admin/security` | 403 3, download started 2 | رصد المسار ضمن الحسابات المبينة. |
| Admin/Guide | `/admin/{module}` | Signed-in, verified session | `GuideController@show` | rendered 34, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Billing/Accounts/Index | `/billing/accounts` | Signed-in, verified session, tenant policy | `BillingAccountController@index, DELETE/PATCH/POST/PUT /billing/accounts` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Billing/Accounts/Form | `/billing/accounts/create` | Signed-in, verified session, tenant policy | `BillingAccountController@create, DELETE/PATCH/POST/PUT /billing/accounts` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| billing.accounts.show | `/billing/accounts/{account}` | Signed-in, verified session, tenant policy | `BillingAccountController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| billing.accounts.edit | `/billing/accounts/{account}/edit` | Signed-in, verified session, tenant policy | `BillingAccountController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Billing/Invoices | `/billing/invoices` | Signed-in, verified session, tenant policy | `InvoiceController@index, POST /billing/invoices` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| billing.invoices.show | `/billing/invoices/{invoice}` | Signed-in, verified session, tenant policy | `InvoiceController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Billing/Rates/Index | `/billing/rates` | Signed-in, verified session | `RateTableController@index, DELETE/POST/PUT /billing/rates` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Billing/Rates/Form | `/billing/rates/create` | Signed-in, verified session | `RateTableController@create, DELETE/POST/PUT /billing/rates` | rendered 1, 403 4 · owner/en | رصد المسار ضمن الحسابات المبينة. |
| billing.rates.show | `/billing/rates/{rate}` | Signed-in, verified session | `RateTableController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| billing.rates.edit | `/billing/rates/{rate}/edit` | Signed-in, verified session | `RateTableController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Billing/Reports | `/billing/reports` | Signed-in, verified session | `UsageReportController` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| CallCenter/Live | `/call-center/live` | Signed-in, verified session, local PBX, tenant policy | `CallRecordController@live, DELETE/POST /call-center/live` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| call_center.consultation.status | `/call-center/live/consultations/{consultation}` | Signed-in, verified session, local PBX, tenant policy | `ConsultationController@status` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| call_center.live.snapshot | `/call-center/live/snapshot` | Signed-in, verified session, local PBX, tenant policy | `CallRecordController@liveSnapshot, DELETE/POST /call-center/live` | 503 (lab dependency) 1, HTTP 200 4 | رصد المسار ضمن الحسابات المبينة. |
| CallCenter/Recordings | `/call-center/recordings` | Signed-in, verified session, tenant policy | `CallRecordController@recordings, DELETE/PATCH/POST /call-center/recordings` | rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| call_center.recordings.media | `/call-center/recordings/{record}/media` | Signed-in, verified session, tenant policy | `CallRecordController@recordingMedia` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| CallCenter/Records | `/call-center/records` | Signed-in, verified session, tenant policy | `CallRecordController@index` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| call_center.records.export | `/call-center/records/export` | Signed-in, verified session, tenant policy | `CallRecordController@export` | 403 1, download started 4 | رصد المسار ضمن الحسابات المبينة. |
| CRM/Contacts/Index | `/crm/contacts` | Signed-in, verified session, tenant policy | `ContactController@index, DELETE/POST/PUT /crm/contacts` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| CRM/Contacts/Form | `/crm/contacts/create` | Signed-in, verified session, tenant policy | `ContactController@create, DELETE/POST/PUT /crm/contacts` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| crm.contacts.export | `/crm/contacts/export` | Signed-in, verified session, tenant policy | `ContactController@export, DELETE/POST/PUT /crm/contacts` | 403 1, download started 4 | رصد المسار ضمن الحسابات المبينة. |
| crm.contacts.show | `/crm/contacts/{contact}` | Signed-in, verified session, tenant policy | `ContactController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| crm.contacts.edit | `/crm/contacts/{contact}/edit` | Signed-in, verified session, tenant policy | `ContactController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| CRM/Tickets/Index | `/crm/tickets` | Signed-in, verified session, tenant policy | `TicketController@index, DELETE/PATCH/POST/PUT /crm/tickets` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| CRM/Tickets/Form | `/crm/tickets/create` | Signed-in, verified session, tenant policy | `TicketController@create, DELETE/PATCH/POST/PUT /crm/tickets` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| crm.tickets.show | `/crm/tickets/{ticket}` | Signed-in, verified session, tenant policy | `TicketController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| crm.tickets.edit | `/crm/tickets/{ticket}/edit` | Signed-in, verified session, tenant policy | `TicketController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Dashboard/Index | `/dashboard` | Signed-in, verified session | `DashboardController@index` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| dashboard.metrics | `/dashboard/metrics` | Signed-in, verified session | `DashboardController@metrics` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Settings/Email | `/email` | Signed-in, verified session | `ServerController@email` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| password.request | `/forgot-password` | Installed, public auth | `PasswordResetController@showForgotForm` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Info/About | `/info/about` | Signed-in, verified session | `Closure` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Info/ContactDeveloper | `/info/contact-developer` | Signed-in, verified session | `Closure` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Info/Developer | `/info/developer` | Signed-in, verified session | `Closure` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Info/Help | `/info/help` | Signed-in, verified session | `Closure` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| login | `/login` | Installed, public auth | `LoginController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| mfa | `/mfa` | Authenticated MFA flow | `MfaController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Agents/Index | `/pbx/agents` | Signed-in, verified session, local PBX, tenant policy | `CallAgentController@index, DELETE/POST/PUT /pbx/agents` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Agents/Form | `/pbx/agents/create` | Signed-in, verified session, local PBX, tenant policy | `CallAgentController@create, DELETE/POST/PUT /pbx/agents` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.agents.show | `/pbx/agents/{agent}` | Signed-in, verified session, local PBX, tenant policy | `CallAgentController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.agents.edit | `/pbx/agents/{agent}/edit` | Signed-in, verified session, local PBX, tenant policy | `CallAgentController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Announcements/Index | `/pbx/announcements` | Signed-in, verified session, local PBX, tenant policy | `AnnouncementController@index, POST /pbx/announcements` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.announcements.audio | `/pbx/announcements/{announcement}/audio` | Signed-in, verified session, local PBX, tenant policy | `AnnouncementController@audio` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Blacklist/Index | `/pbx/blacklist` | Signed-in, verified session, local PBX, tenant policy | `BlacklistController@index, DELETE/POST/PUT /pbx/blacklist` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Blacklist/Form | `/pbx/blacklist/create` | Signed-in, verified session, local PBX, tenant policy | `BlacklistController@create, DELETE/POST/PUT /pbx/blacklist` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.blacklist.show | `/pbx/blacklist/{entry}` | Signed-in, verified session, local PBX, tenant policy | `BlacklistController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.blacklist.edit | `/pbx/blacklist/{entry}/edit` | Signed-in, verified session, local PBX, tenant policy | `BlacklistController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/BusinessHours/Index | `/pbx/business-hours` | Signed-in, verified session, local PBX, tenant policy | `BusinessHoursController@index, DELETE/PATCH/POST/PUT /pbx/business-hours` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/BusinessHours/Form | `/pbx/business-hours/create` | Signed-in, verified session, local PBX, tenant policy | `BusinessHoursController@create, DELETE/PATCH/POST/PUT /pbx/business-hours` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.business-hours.edit | `/pbx/business-hours/{businessHour}/edit` | Signed-in, verified session, local PBX, tenant policy | `BusinessHoursController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Conference/Index | `/pbx/conference` | Signed-in, verified session, local PBX, tenant policy | `ConferenceController@index, PATCH /pbx/conference` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DeviceProvisions/Index | `/pbx/device-provisions` | Signed-in, verified session, local PBX, tenant policy | `DeviceProvisionController@index, DELETE/POST/PUT /pbx/device-provisions` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DeviceProvisions/Form | `/pbx/device-provisions/create` | Signed-in, verified session, local PBX, tenant policy | `DeviceProvisionController@create, DELETE/POST/PUT /pbx/device-provisions` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.device-provisions.show | `/pbx/device-provisions/{deviceProvision}` | Signed-in, verified session, local PBX, tenant policy | `DeviceProvisionController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.device-provisions.edit | `/pbx/device-provisions/{deviceProvision}/edit` | Signed-in, verified session, local PBX, tenant policy | `DeviceProvisionController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/DialplanRules/Index | `/pbx/dialplan-rules` | Signed-in, verified session, local PBX, tenant policy | `DialplanRuleController@index, DELETE/POST/PUT /pbx/dialplan-rules` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DialplanRules/Form | `/pbx/dialplan-rules/create` | Signed-in, verified session, local PBX, tenant policy | `DialplanRuleController@create, DELETE/POST/PUT /pbx/dialplan-rules` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.dialplan-rules.show | `/pbx/dialplan-rules/{dialplanRule}` | Signed-in, verified session, local PBX, tenant policy | `DialplanRuleController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.dialplan-rules.edit | `/pbx/dialplan-rules/{dialplanRule}/edit` | Signed-in, verified session, local PBX, tenant policy | `DialplanRuleController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/DIDs/Index | `/pbx/dids` | Signed-in, verified session, local PBX, tenant policy | `DidController@index, DELETE/POST/PUT /pbx/dids` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DIDs/Form | `/pbx/dids/create` | Signed-in, verified session, local PBX, tenant policy | `DidController@create, DELETE/POST/PUT /pbx/dids` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DIDs/Form | `/pbx/dids/{did}` | Signed-in, verified session, local PBX, tenant policy | `DidController@show` | rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/DIDs/Form | `/pbx/dids/{did}/edit` | Signed-in, verified session, local PBX, tenant policy | `DidController@edit` | rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Extensions/Index | `/pbx/extensions` | Signed-in, verified session, local PBX, tenant policy | `ExtensionController@index, DELETE/POST/PUT /pbx/extensions` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Extensions/Form | `/pbx/extensions/create` | Signed-in, verified session, local PBX, tenant policy | `ExtensionController@create, DELETE/POST/PUT /pbx/extensions` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.extensions.show | `/pbx/extensions/{extension}` | Signed-in, verified session, local PBX, tenant policy | `ExtensionController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Extensions/Form | `/pbx/extensions/{extension}/edit` | Signed-in, verified session, local PBX, tenant policy | `ExtensionController@edit` | rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.extensions.status | `/pbx/extensions/{extension}/status` | Signed-in, verified session, local PBX, tenant policy | `ExtensionController@status` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Fax/Index | `/pbx/fax` | Signed-in, verified session, local PBX, tenant policy | `FaxController@index, PATCH/POST /pbx/fax` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Fax/Outbox | `/pbx/fax/outbox` | Signed-in, verified session, local PBX, tenant policy | `FaxOutboxController@index, PATCH/POST /pbx/fax` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.fax.show | `/pbx/fax/{inbox}` | Signed-in, verified session, local PBX, tenant policy | `FaxController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.fax.download | `/pbx/fax/{inbox}/{receipt}/download` | Signed-in, verified session, local PBX, tenant policy | `FaxController@download` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.fax.pdf | `/pbx/fax/{inbox}/{receipt}/pdf` | Signed-in, verified session, local PBX, tenant policy | `FaxController@downloadPdf` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/FeatureCodes/Index | `/pbx/feature-codes` | Signed-in, verified session, local PBX, tenant policy | `FeatureCodeController@index` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.flow-data.index | `/pbx/flow-data` | Signed-in, verified session, local PBX, tenant policy | `FlowController@index, PATCH/POST /pbx/flow-data` | 403 3, HTTP 200 2 | رصد المسار ضمن الحسابات المبينة. |
| pbx.flow-data.resources | `/pbx/flow-data/resources` | Signed-in, verified session, local PBX, tenant policy | `FlowController@resources, PATCH/POST /pbx/flow-data` | 403 3, HTTP 200 2 | رصد المسار ضمن الحسابات المبينة. |
| pbx.flow-data.show | `/pbx/flow-data/{flow}` | Signed-in, verified session, local PBX, tenant policy | `FlowController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.flow-data.revisions | `/pbx/flow-data/{flow}/revisions` | Signed-in, verified session, local PBX, tenant policy | `FlowController@revisions` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.flow-data.revision | `/pbx/flow-data/{flow}/revisions/{version}` | Signed-in, verified session, local PBX, tenant policy | `FlowController@revision` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Flows/Index | `/pbx/flows` | Signed-in, verified session, local PBX, tenant policy | /pbx/flow-data, draft and publication APIs, PostgreSQL/ESL | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | أُصلح اتساق قرار صفحة التدفقات مع API المؤسسة. |
| PBX/Routes/Index | `/pbx/inbound-routes` | Signed-in, verified session, local PBX, tenant policy | `RouteController@index, DELETE/PATCH/POST /pbx/inbound-routes` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Routes/Form | `/pbx/inbound-routes/create` | Signed-in, verified session, local PBX, tenant policy | `RouteController@create, DELETE/PATCH/POST /pbx/inbound-routes` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.inbound_routes.show | `/pbx/inbound-routes/{id}` | Signed-in, verified session, local PBX, tenant policy | `RouteController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Routes/Form | `/pbx/inbound-routes/{id}/edit` | Signed-in, verified session, local PBX, tenant policy | `RouteController@edit` | rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/IVR/Index | `/pbx/ivr` | Signed-in, verified session, local PBX, tenant policy | `IvrController@index, DELETE/POST/PUT /pbx/ivr` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/IVR/Form | `/pbx/ivr/create` | Signed-in, verified session, local PBX, tenant policy | `IvrController@create, DELETE/POST/PUT /pbx/ivr` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.ivr.show | `/pbx/ivr/{ivr}` | Signed-in, verified session, local PBX, tenant policy | `IvrController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.ivr.edit | `/pbx/ivr/{ivr}/edit` | Signed-in, verified session, local PBX, tenant policy | `IvrController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/MoH/Index | `/pbx/moh` | Signed-in, verified session, local PBX, tenant policy | `MohController@index, DELETE/PATCH/POST /pbx/moh` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/NumberTranslations/Index | `/pbx/number-translations` | Signed-in, verified session, local PBX, tenant policy | `NumberTranslationController@index, DELETE/POST/PUT /pbx/number-translations` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | حفظ الخصوصية وإعادة التحميل وتجميع XML تُقاس بمعايير مستقلة. |
| PBX/NumberTranslations/Form | `/pbx/number-translations/create` | Signed-in, verified session, local PBX, tenant policy | `NumberTranslationController@create, DELETE/POST/PUT /pbx/number-translations` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | حفظ الخصوصية وإعادة التحميل وتجميع XML تُقاس بمعايير مستقلة. |
| pbx.number-translations.show | `/pbx/number-translations/{numberTranslation}` | Signed-in, verified session, local PBX, tenant policy | `NumberTranslationController@show` | غير منفذ في هذا الرصد | حفظ الخصوصية وإعادة التحميل وتجميع XML تُقاس بمعايير مستقلة. |
| pbx.number-translations.edit | `/pbx/number-translations/{numberTranslation}/edit` | Signed-in, verified session, local PBX, tenant policy | `NumberTranslationController@edit` | غير منفذ في هذا الرصد | حفظ الخصوصية وإعادة التحميل وتجميع XML تُقاس بمعايير مستقلة. |
| PBX/Routes/Index | `/pbx/outbound-routes` | Signed-in, verified session, local PBX, tenant policy | `RouteController@index, DELETE/PATCH/POST /pbx/outbound-routes` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Routes/Form | `/pbx/outbound-routes/create` | Signed-in, verified session, local PBX, tenant policy | `RouteController@create, DELETE/PATCH/POST /pbx/outbound-routes` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.outbound_routes.show | `/pbx/outbound-routes/{id}` | Signed-in, verified session, local PBX, tenant policy | `RouteController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.outbound_routes.edit | `/pbx/outbound-routes/{id}/edit` | Signed-in, verified session, local PBX, tenant policy | `RouteController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Queues/Index | `/pbx/queues` | Signed-in, verified session, local PBX, tenant policy | `CallQueueController@index, DELETE/PATCH/POST/PUT /pbx/queues` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Queues/Form | `/pbx/queues/create` | Signed-in, verified session, local PBX, tenant policy | `CallQueueController@create, DELETE/PATCH/POST/PUT /pbx/queues` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.queues.show | `/pbx/queues/{queue}` | Signed-in, verified session, local PBX, tenant policy | `CallQueueController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.queues.edit | `/pbx/queues/{queue}/edit` | Signed-in, verified session, local PBX, tenant policy | `CallQueueController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/RingGroups/Index | `/pbx/ring-groups` | Signed-in, verified session, local PBX, tenant policy | `RingGroupController@index, DELETE/POST/PUT /pbx/ring-groups` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/RingGroups/Form | `/pbx/ring-groups/create` | Signed-in, verified session, local PBX, tenant policy | `RingGroupController@create, DELETE/POST/PUT /pbx/ring-groups` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.ring-groups.show | `/pbx/ring-groups/{ringGroup}` | Signed-in, verified session, local PBX, tenant policy | `RingGroupController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.ring-groups.edit | `/pbx/ring-groups/{ringGroup}/edit` | Signed-in, verified session, local PBX, tenant policy | `RingGroupController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/SipProfiles/Index | `/pbx/sip-profiles` | Signed-in, verified session, local PBX, tenant policy | `SipProfileController@index, DELETE/POST/PUT /pbx/sip-profiles` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/SipProfiles/Form | `/pbx/sip-profiles/create` | Signed-in, verified session, local PBX, tenant policy | `SipProfileController@create, DELETE/POST/PUT /pbx/sip-profiles` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.sip-profiles.show | `/pbx/sip-profiles/{sipProfile}` | Signed-in, verified session, local PBX, tenant policy | `SipProfileController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.sip-profiles.edit | `/pbx/sip-profiles/{sipProfile}/edit` | Signed-in, verified session, local PBX, tenant policy | `SipProfileController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.sip_profiles.status | `/pbx/sip-profiles/{sipProfile}/status` | Signed-in, verified session, local PBX, tenant policy | `SipProfileController@status` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Trunks/Index | `/pbx/trunks` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@index, DELETE/POST/PUT /pbx/trunks` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Trunks/Form | `/pbx/trunks/create` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@create, DELETE/POST/PUT /pbx/trunks` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.trunks.presets | `/pbx/trunks/presets/all` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@presets, DELETE/POST/PUT /pbx/trunks` | HTTP 200 3, 403 2 | رصد المسار ضمن الحسابات المبينة. |
| pbx.trunks.show | `/pbx/trunks/{trunk}` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.trunks.edit | `/pbx/trunks/{trunk}/edit` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@edit` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| pbx.trunks.health | `/pbx/trunks/{trunk}/health` | Signed-in, verified session, local PBX, tenant policy | `TrunkController@health` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| PBX/Voicemail/Index | `/pbx/voicemail` | Signed-in, verified session, local PBX, tenant policy | `VoicemailController@index, DELETE/PATCH /pbx/voicemail` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| PBX/Voicemail/Messages | `/pbx/voicemail/{box}` | Signed-in, verified session, local PBX, tenant policy | `VoicemailController@show` | rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| pbx.voicemail.audio | `/pbx/voicemail/{box}/{msg}/audio` | Signed-in, verified session, local PBX, tenant policy | `VoicemailController@audio` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| CallCenter/Records | `/reports` | Signed-in, verified session | `RedirectController` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| password.reset | `/reset-password/{token}` | Installed, public auth | `PasswordResetController@showResetForm` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| rtc.browser | `/rtc/browser` | Signed-in, verified session, local PBX | `BrowserRegistrationController@show` | 503 (lab dependency) 5 | إعداد HTTPS ومفتاح التسجيل مطلوبان للاختبار المؤهل. |
| Settings/Backup | `/settings/backup` | Signed-in, verified session | `Closure` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| settings.devices.inventory | `/settings/devices/inventory` | Signed-in, verified session | `MobileController@listDevices, DELETE/POST /settings/devices` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| Settings/MobilePairing | `/settings/devices/pair` | Signed-in, verified session | `MobileController@renderPairingPage, DELETE/POST /settings/devices` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/Integrations | `/settings/integrations` | Signed-in, verified session | `ServerController@integrations` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/MfaSetup | `/settings/mfa/enroll` | Authenticated MFA flow | `MfaSetupController@showEnroll, POST /settings/mfa` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/MfaRecoveryCodes | `/settings/mfa/recovery` | Authenticated MFA flow | `MfaSetupController@showRecoveryCodes, POST /settings/mfa` | rendered 5 · agent/ar, operator/en, owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/Organization | `/settings/organization` | Signed-in, verified session | `OrganizationController@index, PATCH/POST /settings/organization` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Admin/Guide | `/settings/security` | Signed-in, verified session | `GuideController@show` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/Server | `/settings/server` | Signed-in, verified session | `ServerController@index, POST /settings/server` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| Settings/SuperAdministrators | `/settings/super-administrators` | Owner or delegated Super Admin, MFA | PlatformAdministratorController, PostgreSQL/Redis, password broker and mail | rendered 1, 403 4 · owner/en | صفحة جديدة مرتبطة باختبار PlatformAdministratorsTest. |
| Settings/Users | `/settings/users` | Signed-in, verified session | `UserController@index, DELETE/PATCH/POST /settings/users` | rendered 3, 403 2 · owner/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| install.index | `/setup` | Setup guard, before install | `WizardController@index` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| SMS/Index | `/sms` | Signed-in, verified session, tenant policy | `SmsController@index` | 403 1, rendered 4 · agent/ar, operator/en, tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
| sms.show | `/sms/{conversation}` | Signed-in, verified session, tenant policy | `SmsController@show` | غير منفذ في هذا الرصد | يلزم تشغيله في الحالة أو بمعرّف سجل مطابق. |
| VoiceAi/Index | `/voice-ai` | Signed-in, verified session, tenant policy | `VoiceAiController@index` | 403 3, rendered 2 · tenant-admin/ar, tenant-admin/en | رصد المسار ضمن الحسابات المبينة. |
