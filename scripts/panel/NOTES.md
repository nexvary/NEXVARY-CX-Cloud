# Native · Development · 7

ترقية تراكمية من الإصدار المثبت `3a35fd1dc80617bbd4554d87368409a813a7347d` فقط. لا حاجة إلى تثبيت المسودات الوسيطة أو إعادة تهيئة مشغّل التحديث.

تشمل الساعة الرقمية وبطاقة الآية وإدارة الأجهزة والجلسات، وسياسات الرسائل، والتحقق بالبريد، وخدمات تطبيق أندرويد الخاص للمحادثات والصور ودليل الامتدادات والفاكس. التطبيق يُحدّث بشكل منفصل. لن يُفعّل التحديث هواتف المؤسسة أو الفاكس الخارجي تلقائيًا.

قبل التطبيق تحقّق من نسخة احتياطية قابلة للاستعادة واختر وقتًا هادئًا. تتوقف اللوحة مؤقتًا. لا يتضمن التحديث إعادة تشغيل ملفات SIP.

## Operator notes

Use only the signed Native application on the Development channel. Exclude the legacy first-run bootstrap, Managed package and test signatures. Sequence 7 replaces the three unpublished intermediate steps for this source. Require no pending operation, a tested backup, and the existing trusted runner. A failed switch can leave additive database changes. Retry only the identical verified package after resolving the fault.

Private Android requires a separate APK, the correct active organization UUID in NEXVARY_PHONE_TENANT_ID, HTTPS, GD, persistent private cache, SIP TLS and SRTP. Verify the configured FREESWITCH_TLS_PORT and video codecs before switching clients. Retain existing SIP clients until field validation. No implicit SMS, email verification, media or external fax provisioning. See docs/engineering/ANDROID-CONSOLE-LOG.md.
