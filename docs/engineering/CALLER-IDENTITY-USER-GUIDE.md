# Caller identity operator guide

Use an isolated lab and owned or expressly authorized numbers. An authenticated account with the existing PBX administrator role is required for configuration. A paired extension has no administrator rights.

## Configure

1. Select the correct organization. In SIP Center verify outbound admission, CDR delivery, a healthy native gateway, its approved caller number, route and allowed extensions. Keep normal billing and rate limits. Do not repurpose a live gateway for testing.
2. Open Caller Identity Center from SIP Center or /pbx/v1/identities. Check the organization and revision. In Caller ID pool choose the number in international format, label, type, expiry, gateways, routes and permitted lines. Use groups only when all members should be eligible. For an inventory import the platform owner supplies the exact Telnyx record ID.
3. Confirm with current password and a fresh six-digit code. Manual requests start pending. A separate platform owner checks authorization evidence against every gateway. A separate administrator can review an owner import. In Verification record the evidence reference and expiry. Activate only after review.
4. Under Rules give a smaller numeric priority to the preferred rule. Test with an authorized line, target and matching route using simulation. Resolve ties before calling. A simulation does not dial or reserve money.
5. In Privacy select disabled, optional or required. Optional permits per-call requests and stricter configured lines. The gateway policy and approved Egyptian mobile range still apply. Verify a working dynamic choice before requiring selection. Existing gateway defaults follow their own grants.

## Make and investigate calls

Choose a number, company, extension, default or route rule in the existing dialer. Select privacy if authorized. Review destination, line, caller, gateway and estimated charge. Cancel if any value is wrong. Refresh the review after an expiry or policy change. Never retry a rejected private request with privacy removed.

In Diagnostics compare the requested choice and approved grant, gateway, UUID and correlation with the CDR. Missing provider response or recipient evidence means unknown. A caller may be identified to the carrier even when presentation is blocked.

For revocation use Suspend in the web center or authorized Android gateway management. Recheck any independent gateway default. Suspension requires new verification before reactivation. Use Audit to identify a rule revision and restore rules if needed. Recheck simulation, as old grants do not return. For a stale revision refresh before confirming a new operation.

## دليل مختصر

من مركز SIP راجع قبول المكالمات والبوابة والمسار والامتدادات والفوترة. افتح مركز إدارة هوية المتصل واختر المؤسسة، ثم أضف رقمًا مفوضًا وحدد انتهاء التفويض ونطاقه. يحتاج الرقم إلى مراجعة مستقلة قبل التفعيل. استخدم كلمة المرور ورمز تحقق جديدًا لكل تغيير.

اختبر القاعدة بالمحاكاة أولًا. قبل الاتصال راجع الهوية والوجهة والبوابة والتكلفة. إذا رُفض طلب الإخفاء فتوقف وراجع سياسة البوابة وصلاحية الامتداد والوجهة. لا تعاود الاتصال برقم ظاهر تلقائيًا. راجع معرّف المكالمة في التشخيص وقارنه بسجلها. لا تؤكد الإخفاء إلا بدليل من جهة الاستقبال.


## CX13-CID-B qualification follow-up

Choose Suspend for pool-only withdrawal. Revoke permanently blocks the number throughout protected tenant admission and can block unattested legacy routes. In Rules use a two-letter region or GCC or EEA, or an available server-side agent or queue membership. In SIP Inspector filter by date, UUID, line, gateway, identity, privacy, provider, outcome or response. See [interpretation](CALLER-PRIVACY-QUALIFICATION.md).
