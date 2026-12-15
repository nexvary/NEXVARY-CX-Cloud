# Update 12 and Android 1.0.12 · Internal engineering build

Install the signed sequence 11 before testing sequence 12. Sequence 10 needs 11 first. Use an isolated clone. Back up the database, media and settings together. The temporary rehearsal signature has no deployment authority.

- Local managed queues now offer eight choices including priority tiers. Waiting, active and longest wait come from FreeSWITCH. A failed read is shown as unavailable. Existing FIFO assignments stay in place.
- Recording holds prevent removal. Playback speed, access events and WAV validation apply to the corresponding media paths. Holds do not extend listening rights. Filter by number, call UUID or date. Admin ZIP downloads support 10 files and 25 MiB with PHP ZIP. Voicemail audio by email requires separate consent from the verified mailbox owner. Only future messages qualify, with a 4 MiB attachment cap. Android searches the loaded recording and voicemail lists.
- Fax scheduling supports 0–43,200 minutes. Check the outbox before resending. An uncertain result requires investigation. Android fax sending is internal only. Camera capture is one page. PDF input is limited to 4 MiB and 50 pages.
- On local PBX, confirm the password once in a verified session and scan the administration QR within five minutes. New console devices include permitted queues and fax. Choose the duration (default seven days). Renew a live console session from the web inventory with password and authenticator or unused recovery code. Existing grants keep their scope.
- Billing adds opt-in monthly drafts, invoice CSV, period comparisons, ranked usage and offline supplier matching. No payment is collected. Android shows recent charges, daily allowance before outstanding holds, invoice summaries and a first-minute estimate for a matching line. Confirm the selected route and price again before calling.

Previous versions do not enforce recording holds. Suspend deletion jobs before recovery and retain the hold and access records. Restore a consistent snapshot. Device upgrade, carrier interoperability and sustained PBX capacity remain unqualified.

## التحديث 12 وتطبيق 1.0.12 · نسخة اختبار داخلية

ثبّت الإصدار 11 الموقّع أولًا إذا كنت على الإصدار 10. اختبر الترقية إلى 12 في نسخة معزولة واحتفظ بنسخة متزامنة من قاعدة البيانات والوسائط والإعدادات. توقيع المختبر لا يصلح للنشر.

- تدعم الطوابير المُدارة محليًا ثمانية خيارات للتوزيع، منها مستويات الأولوية. تُقرأ أعداد المكالمات النشطة والمنتظرة وأطول انتظار من FreeSWITCH. يظهر تعذّر القراءة بوضوح. تبقى إعدادات FIFO السابقة.
- يمكنك منع حذف تسجيل وتغيير سرعة التشغيل ومراجعة أحداث الوصول. لا يمدد منع الحذف صلاحية الاستماع. ابحث بالرقم أو معرف المكالمة أو التاريخ. يدعم تصدير ZIP للمسؤول عشرة ملفات حتى 25 ميبيبايت عند توفر إضافة PHP ZIP. إرفاق الصوت بالبريد يتطلب موافقة مستقلة من صاحب الصندوق الموثّق ويقتصر على الرسائل اللاحقة حتى 4 ميبيبايت. يشمل فحص WAV التسجيلات والبريد الصوتي. يقتصر بحث Android على العناصر المحمّلة.
- يمكن تأخير الفاكس حتى 30 يومًا. راجع الصادر قبل تكرار الإرسال وتحقق من النتائج غير المؤكدة. يدعم التطبيق إرسالًا داخليًا وصورة لصفحة واحدة أو ملف PDF حتى 50 صفحة و4 ميبيبايت.
- في المقسم المحلي، أكّد كلمة المرور مرة واحدة من جلسة موثقة وامسح رمز الإدارة خلال خمس دقائق. تشمل الجلسة الجديدة الطوابير والفاكس حسب الصلاحيات. اختر مدة الوصول، والمدة الافتراضية سبعة أيام. جدّد الجلسة السارية من قائمة الأجهزة بكلمة المرور ورمز المصادقة أو رمز استرداد غير مستخدم. تحتفظ الأجهزة السابقة بصلاحياتها الأصلية.
- أضفنا مسودات شهرية اختيارية وتصدير CSV ومقارنة الفترات وترتيب الاستهلاك ومطابقة ملفات المزوّد محليًا. لا يجري تحصيل أموال. يعرض التطبيق أحدث الرسوم والمتبقي اليومي قبل الحجوزات وملخص الفاتورة وتقدير أول دقيقة عند توفر تعريفة. راجع البوابة والسعر قبل الاتصال.

أوقف مهام الحذف قبل الرجوع لأن الإصدارات السابقة لا تطبق حظر الحذف. احتفظ بسجلات الحماية والوصول واستعد نسخة متسقة. ما زال تأهيل تحديث الهاتف والربط بالمزوّد وتحمل المقسم لفترات طويلة مفتوحًا.
