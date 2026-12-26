<div align="center">
  <img src="docs/showcase/seal.webp" width="132" alt="NEXVARY Inc.">

  <h1>NEXVARY CX Cloud</h1>
  <p><strong>اتصالات الأعمال. إدارة العملاء. بنية تحتية تحت سيطرتك.</strong></p>
  <p>منصة اتصالات موحدة ذاتية الاستضافة تجمع الهاتف المؤسسي ومراكز الاتصال والرسائل والفاكس والبريد وإدارة العملاء في تجربة عمل واحدة عبر الويب وأندرويد.</p>
  <p>
    <a href="https://nexvary.com/">موقع الشركة</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary/NEXVARY-CX-Cloud/releases">الإصدارات</a> &nbsp;·&nbsp;
    <a href="README.md">English</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary/NEXVARY-CX-Cloud/issues">الملاحظات</a>
  </p>
  <p>
    <img alt="Self-hosted" src="https://img.shields.io/badge/Deployment-Self--hosted-0B7180?style=flat-square">
    <img alt="Web and Android" src="https://img.shields.io/badge/Platforms-Web%20%7C%20Android-123247?style=flat-square">
    <img alt="Engineering preview" src="https://img.shields.io/badge/Status-Engineering%20preview-B18B42?style=flat-square">
  </p>
  <a href="docs/showcase/dashboard-en-night.jpg"><img src="docs/showcase/dashboard-en-night.jpg" width="92%" alt="لوحة التحكم باللغة الإنجليزية في الوضع الداكن"></a>
  <p><sub>لقطة فعلية من واجهة الويب في مختبر Update 13 باستخدام بيانات اصطناعية.</sub></p>
</div>

---

## منصة اتصالات موحدة للشركات

صُممت **NEXVARY CX Cloud** للشركات ومراكز الاتصال ومديري الأنظمة وفرق خدمة العملاء، بحيث تجمع عمليات الهاتف والاتصالات وخدمة العملاء داخل لوحة تحكم موحدة، مع تطبيق أندرويد أصلي وبنية تحتية ذاتية الاستضافة يديرها المشغّل.

> **حالة المشروع:** نسخة هندسية قيد التطوير والتأهيل. اجتازت وظائف محددة اختبارات معملية موثقة، لكن الاعتماد الإنتاجي الكامل لا يزال مفتوحًا. الفرع الافتراضي يحتفظ بأساس المشروع الأقدم، وتُقيّم أعمال التطوير الأحدث بصورة منفصلة.

## صور لوحة التحكم

<div align="center">
  <a href="docs/showcase/dashboard-en-day.jpg"><img src="docs/showcase/dashboard-en-day.jpg" width="48%" alt="لوحة التحكم بالإنجليزية والوضع الفاتح"></a>
  <a href="docs/showcase/dashboard-ar-night.jpg"><img src="docs/showcase/dashboard-ar-night.jpg" width="48%" alt="لوحة التحكم العربية والوضع الداكن"></a>
  <p><sub>الوضع النهاري والليلي · العربية والإنجليزية</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/sip-center.jpg"><img src="docs/showcase/sip-center.jpg" width="48%" alt="مركز SIP"></a>
  <a href="docs/showcase/ivr-editor.png"><img src="docs/showcase/ivr-editor.png" width="48%" alt="محرر الرد الصوتي التفاعلي"></a>
  <p><sub>إدارة SIP والتحويلات والمسارات · الرد الصوتي التفاعلي IVR</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/queue.jpeg"><img src="docs/showcase/queue.jpeg" width="48%" alt="إدارة طوابير الاتصال"></a>
  <a href="docs/showcase/recordings.jpeg"><img src="docs/showcase/recordings.jpeg" width="48%" alt="سياسة تسجيل المكالمات"></a>
  <p><sub>مركز الاتصال · التسجيلات وسياسة الموافقة</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/fax.jpeg"><img src="docs/showcase/fax.jpeg" width="48%" alt="صندوق الفاكس الصادر"></a>
  <a href="docs/showcase/voicemail.jpeg"><img src="docs/showcase/voicemail.jpeg" width="48%" alt="البريد الصوتي"></a>
  <p><sub>مركز الفاكس · البريد الصوتي</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/billing.png"><img src="docs/showcase/billing.png" width="75%" alt="تقرير الاستخدام والفوترة"></a>
  <p><sub>تقرير الاستخدام على مكالمات اختبار اصطناعية</sub></p>
</div>

الصور لواجهات فعلية تعمل في المختبر ببيانات اصطناعية. بعض اللقطات التاريخية أُخذت مع عدم اتصال FreeSWITCH، ولا تثبت الصور نجاح كل العمليات. [مصادر اللقطات وحدودها](docs/showcase/README.md).

## المميزات بالتفصيل

| القسم | الوظائف والنطاق | حالة التحقق |
| :--- | :--- | :--- |
| **إدارة السنترال PBX وSIP Center** | التحويلات وحسابات SIP والتسجيل والبوابات ومزودو الاتصال وأرقام DID والمسارات الواردة والصادرة وترجمة الأرقام وملفات SIP والترميزات وتهيئة الأجهزة المصرح بها. | تحققت حالات محددة للتسجيل والمكالمات الداخلية والبوابات الاصطناعية وRTP؛ تبقى اختبارات المزودين والشبكات والتشفير الأوسع مفتوحة. |
| **المكالمات والتحكم بها** | مراجعة المكالمة واختيار المسار وسجل المكالمات والتعليق والاستئناف والتحويل وعدم الإزعاج وساعات العمل وسياسات هوية المتصل وطلب الخصوصية. | اختبارات محددة موثقة؛ عرض الهوية لدى المستلم يعتمد على مسار الاتصال والمزود ولا يمكن ضمانه. |
| **مركز الاتصال** | IVR ومجموعات الرنين والطوابير والوكلاء وجدولة إعادة الاتصال والمكالمات النشطة ومؤشرات الأداء. | اختُبرت حالات محددة للطوابير وIVR؛ الاعتماد الكامل للوكلاء والفشل والمسارات لا يزال جاريًا. |
| **تسجيل المكالمات والبريد الصوتي** | التسجيل بموافقة الأطراف والصلاحيات، والاستماع والتنزيل، وحدود التخزين والاحتفاظ وصناديق البريد الصوتي والتحيات. | توجد أدلة معملية على وظائف مختارة؛ التحقق الميداني والشامل غير مكتمل. |
| **الرسائل** | محادثات SMS وإدارة المرسلين وحالات التسليم وأحداث المزود الموقعة، وقوالب وجدولة وأتمتة ضمن خريطة التطوير. | وظائف خادم وصندوق وارد محددة موجودة؛ الإرسال والتسليم والأتمتة تتطلب صلاحيات ومزودًا واعتمادًا مناسبًا. |
| **مركز الفاكس** | إرسال واستقبال PDF وصناديق الوارد والصادر والمسودات والحالة والمحاولات وT.38/G.711. تصوير مستندات متعددة الصفحات من أندرويد ضمن الخطة. | اختبارات نقل معملية محددة؛ التشغيل مع المزودين والكاميرا الفعلية غير مكتمل. |
| **مركز البريد الإلكتروني** | تكامل SMTP وIMAP وإدارة البريد وربطه بمسارات الاتصالات. | توجد مراحل تكامل موثقة؛ ينبغي التحقق من الحساب والنقل والتسليم بشكل مستقل. |
| **إدارة علاقات العملاء CRM** | جهات الاتصال والتذاكر والملاحظات والمتابعة وسياق الاتصالات وسجل العميل الموحد. | تختلف درجة تنفيذ الوظائف؛ التاريخ متعدد القنوات والأتمتة الشاملة ضمن التطوير. |
| **الفوترة والتقارير** | جداول الأسعار وتسعير المكالمات والاستخدام والأرصدة وتقدير التكلفة والميزانيات وسجلات الفواتير والتقارير. | تحققت سيناريوهات محددة للتسعير والحسابات؛ التسوية مع المورد ودورة الفوترة الكاملة ما زالت مفتوحة. |
| **مركز الأمان والإدارة** | المؤسسات والمستخدمون والصلاحيات وMFA والاستعادة وسجلات التدقيق وضوابط الاحتيال وقيود الوجهات وإيقاف الاتصال الطارئ. | توجد اختبارات لصلاحيات وحالات إساءة مختارة؛ متطلبات الأمن والتشغيل المتبقية مفتوحة. |
| **إدارة الخوادم ومركز التحديثات** | صحة الخدمات والتشخيص وإدارة العمليات المصرح بها والتحديثات الموقعة والنسخ الاحتياطي والاستعادة والرجوع. | توجد اختبارات Debian معملية وحزم هندسية منشورة؛ النشر والترقية الإنتاجيان يتطلبان اعتمادًا مستقلًا. |
| **تطبيق أندرويد الأصلي** | الربط بخادم مصرح به وإدارة وظائف هاتفية محددة ولوحة الاتصال والسجل واختيار هوية مسموحة وبعض وظائف الإدارة. | اختبارات محاكي وأدلة معملية مختارة؛ التكافؤ الكامل مع الويب والأجهزة الفعلية والمزودون غير مكتملة. |
| **WebRTC والاجتماعات** | اتصالات المتصفح والإشارات وغرف اجتماعات الصوت والفيديو. | نماذج أولية وفحوص مختارة؛ الاعتماد الكامل للاتصال والاجتماعات ما زال مفتوحًا. |
| **الذكاء الاصطناعي الصوتي الاختياري** | تفريغ المكالمات والترجمة والتلخيص والمساعدة الصوتية بعد الموافقة، ضمن الخطة. | تكامل اختياري مخطط له وليس خدمة معتمدة بالكامل؛ السنترال الأساسي مستقل عنه. |
| **العمليات المتقدمة** | محاكاة المسارات ومصمم سير العمل المرئي وتشخيص الجودة وتعدد الخوادم واستمرارية الخدمة وأتمتة المزودين. | تختلف مراحل التنفيذ والأدلة؛ لا يزال نطاق الأتمتة والتعدد الشامل قيد التطوير. |

[مصفوفة المميزات](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/FEATURE-PARITY.md) · [نطاق الإصدار V1](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_RELEASE_SCOPE.md) · [خريطة تطوير المنتج](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/PRODUCT-ROADMAP.md)

## تطبيق NEXVARY CX للأندرويد

يتيح التطبيق الأصلي الوصول إلى وظائف الاتصالات المصرح بها عبر خادم CX، مع واجهة ثنائية اللغة، ولوحة الاتصال، ومراجعة المكالمة، وسجل المكالمات، وتفاصيل الحالات وصلاحيات الهوية.

<div align="center">
  <a href="docs/showcase/android-keypad.png"><img src="docs/showcase/android-keypad.png" width="29%" alt="لوحة الاتصال في تطبيق أندرويد"></a>
  <a href="docs/showcase/android-history-en.png"><img src="docs/showcase/android-history-en.png" width="29%" alt="سجل المكالمات بالإنجليزية"></a>
  <a href="docs/showcase/android-privacy.png"><img src="docs/showcase/android-privacy.png" width="29%" alt="طلب خصوصية هوية المتصل"></a>
  <p><sub>لوحة الاتصال · سجل المكالمات · طلب الخصوصية</sub></p>
</div>
<div align="center">
  <a href="docs/showcase/android-history-ar.png"><img src="docs/showcase/android-history-ar.png" width="29%" alt="السجل العربي بالوضع الداكن"></a>
  <a href="docs/showcase/android-detail-ar.png"><img src="docs/showcase/android-detail-ar.png" width="29%" alt="تفاصيل المكالمة باللغة العربية"></a>
  <p><sub>العربية من اليمين إلى اليسار · الوضع الليلي · تفاصيل المكالمة</sub></p>
</div>
الصور لنسخة Debug أصلية من التطبيق على محاكي Android API 35 بخدمات هاتفية محاكاة وبيانات اصطناعية، وليست لواجهة ويب على الهاتف. لا تثبت اعتماد هاتف فعلي أو ظهور هوية المتصل لدى المستلم.

[الإصدارات والحزم الهندسية المنشورة](https://github.com/nexvary/NEXVARY-CX-Cloud/releases) · [تفاصيل تكافؤ وظائف أندرويد](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/engineering/ANDROID-FEATURE-PARITY.md)

## البنية التقنية

| الطبقة | التقنية |
| :--- | :--- |
| واجهة التحكم | Laravel 12، PHP 8.3، React، TypeScript، Inertia.js |
| محرك الهاتف | FreeSWITCH وتهيئة PBX باستخدام XML |
| قاعدة البيانات | PostgreSQL |
| التخزين المؤقت والمهام | Redis |
| إشارات المتصفح | Node.js وWebSocket |
| تطبيق الهاتف | Kotlin وJetpack Compose وواجهة API بإصدارات محددة |

## التثبيت والتأهيل

راجع [دليل المشغّل](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/V1_OPERATOR_GUIDE.md) و[حالة الاعتماد الهندسي](https://github.com/nexvary/NEXVARY-CX-Cloud/blob/fb3d3f8a5fc38534b624f48ac56bcae9adb9a920/docs/engineering/CURRENT-ACCEPTANCE.md) و[الإصدارات](https://github.com/nexvary/NEXVARY-CX-Cloud/releases) قبل اختيار أي حزمة. تحقّق من البصمة والتوقيع والمصدر، واختبر أولًا على خادم Linux معزول. الحزم الهندسية ليست إصدارات إنتاجية مستقرة بالضرورة.

لا تُعرّض منفذ ESL الداخلي أو خدمات البيانات للإنترنت، واستخدم HTTPS والمصادقة متعددة العوامل والصلاحيات المحدودة واحمِ المفاتيح والنسخ الاحتياطية. لا تزال بعض فحوص الأمن والاعتماد الإنتاجي مفتوحة. [سجل الحوادث الأمنية](docs/SECURITY-INCIDENTS.md).

المنتج **مملوك لشركة NEXVARY Inc.** وإتاحة المستودع للعرض العام لا تمنح ترخيصًا مفتوح المصدر. تحتفظ المكونات الخارجية بتراخيصها الخاصة. [إشعارات المكونات](docs/OPEN_SOURCE_COMPONENTS.md).

---

<div align="center">
  <img src="docs/showcase/seal.webp" width="76" alt="NEXVARY Inc.">
  <h3>تواصل مع NEXVARY Inc.</h3>
  <p>وايومنغ، الولايات المتحدة الأمريكية</p>
  <p>
    <a href="https://nexvary.com/"><strong>nexvary.com</strong></a> &nbsp;·&nbsp;
    <a href="https://nexvary.net/">nexvary.net</a> &nbsp;·&nbsp;
    <a href="mailto:info@nexvary.com">Email</a>
  </p>
  <p>
    <a href="https://www.youtube.com/@NexvaryInc">YouTube</a> &nbsp;·&nbsp;
    <a href="https://www.facebook.com/share/14p9krEn5ij/">Facebook</a> &nbsp;·&nbsp;
    <a href="https://x.com/Nexvary">X</a> &nbsp;·&nbsp;
    <a href="https://github.com/nexvary">GitHub</a>
  </p>
  <p><sub>© NEXVARY Inc. · All rights reserved.</sub></p>
</div>
