package com.nexvary.cx.phone

internal fun String?.safeTrace() = this?.takeIf { it.matches(Regex("[a-f0-9]{32}")) }

internal fun previewFailure(status: Int, reason: String?, requestId: String?, arabic: Boolean): String {
    fun text(ar: String, en: String) = if (arabic) ar else en
    val message = when (status) {
        401 -> text("انتهت جلسة الخط. سجّل دخول الخط مجددًا.", "Line session expired. Sign in again.")
        403 -> when (reason) {
            "spending_unavailable" -> text("الرصيد أو حد الإنفاق لا يكفي للحجز. راجع مسؤول الفوترة.", "Balance or spending limit cannot cover the hold. Contact billing.")
            "tariff_unavailable" -> text("لا توجد تعريفة صالحة لحجز الرصيد. راجع مسؤول الفوترة.", "No valid tariff for the required hold. Contact billing.")
            "privacy_unsupported" -> text("إخفاء الرقم غير متاح لهذه البوابة أو الوجهة.", "Privacy unsupported for this gateway or destination.")
            "privacy_denied", "line_denied" -> text("لا يملك الخط صلاحية الطلب على هذا المسار.", "Line not authorized for this route.")
            "identity_conflict" -> text("تعارض في هوية البوابة. راجع المسؤول.", "Gateway identity conflict. Contact the administrator.")
            else -> text("رفض الخادم الاتصال. راجع صلاحيات الخط وقيود الوجهة والبوابة.", "Call denied. Check line, destination and gateway restrictions.")
        }
        404 -> when (reason) {
            "destination_unmatched" -> text("الرقم لا يطابق أي مسار صادر مفعّل. تحقق من كل الخانات ومفتاح الدولة.", "No enabled outbound route matches this number. Check every digit and the country code.")
            "no_active_route" -> text("لا يوجد مسار صادر مفعّل.", "No outbound route is enabled.")
            "gateway_unavailable" -> text("البوابة المرتبطة بالمسار غير متاحة.", "The matching route’s gateway is unavailable.")
            "extension_unavailable" -> text("الامتداد غير متاح.", "Extension unavailable.")
            "preview_unavailable" -> text("خدمة مراجعة الاتصال غير متاحة. راجع إعدادات الخدمة مع المسؤول.", "Call review is unavailable. Ask the administrator to check the service configuration.")
            else -> text("لم يصل تشخيص من خدمة مراجعة الاتصال. تحقّق من مسار الخدمة وإصدار الخادم.", "No call review diagnosis was returned. Check the service path and server version.")
        }
        409 -> text("الوجهة تتعارض مع خط داخلي أو تحويل.", "Destination conflicts with an internal line or forwarding.")
        419 -> text("انتهت صلاحية الطلب. حدّث الجلسة وراجع الاتصال مجددًا.", "Request expired. Refresh the session and review again.")
        502 -> text("تعذّر على الوسيط الوصول إلى خدمة مراجعة الاتصال. أعد المراجعة لاحقًا.", "Bad gateway to call review. Review again later.")
        503 -> text("خدمة المراجعة غير متاحة مؤقتًا. أعد المراجعة لاحقًا.", "Call review temporarily unavailable. Review again later.")
        422 -> text("تحقّق من صيغة الرقم.", "Check the number format.")
        429 -> text("محاولات كثيرة. انتظر قليلًا.", "Too many attempts. Try again shortly.")
        else -> text("تعذّر على الخادم مراجعة الاتصال.", "Server could not review the call.")
    }
    val id = requestId.safeTrace()
    val trace = if (id == null) "" else "\n" + text("معرّف الطلب ", "Request ID ") + "\u2066$id\u2069"
    return "$message (HTTP $status)$trace"
}

internal fun sipFailure(code: Int, previewId: String?, arabic: Boolean, privateCall: Boolean = false): String {
    fun text(ar: String, en: String) = if (arabic) ar else en
    val message = if (privateCall && code in listOf(403, 433, 603))
        text("رُفض الاتصال مع طلب الإخفاء. لم تُعد المحاولة برقم ظاهر.", "Call with privacy rejected. No public retry.")
    else when (code) {
        400 -> text("طلب الاتصال غير صالح.", "Invalid SIP call request.")
        401, 407 -> text("تعذرت مصادقة الاتصال. راجع تسجيل الخط.", "Call authentication failed. Check line registration.")
        404 -> text("تعذّر العثور على الوجهة أثناء إنشاء مكالمة SIP. راجع مسار الاتصال.", "SIP destination not found during call setup. Check the call route.")
        403 -> text("رُفض إنشاء مكالمة SIP.", "SIP call setup was refused.")
        408 -> text("انتهت مهلة إعداد المكالمة. تحقّق من الشبكة قبل المحاولة مجددًا.", "Call setup timed out. Check connectivity before retrying.")
        480 -> text("الوجهة غير متاحة حاليًا.", "The destination is currently unavailable.")
        410 -> text("لم تعد الوجهة متاحة.", "Destination no longer available.")
        415 -> text("نوع الوسائط غير مدعوم.", "Unsupported media type.")
        483 -> text("تجاوز الاتصال حد التحويلات.", "Call routing hop limit reached.")
        484 -> text("رقم الوجهة غير مكتمل.", "The destination address is incomplete.")
        488, 606 -> text("لم يقبل الطرف الآخر إعدادات الوسائط.", "The peer rejected the media offer.")
        487 -> text("أُنهي طلب الاتصال قبل اكتماله.", "Call request terminated before setup completed.")
        500 -> text("حدث خطأ داخلي في خادم SIP.", "Internal SIP server error.")
        603 -> text("رفض الطرف الآخر المكالمة.", "The remote party declined the call.")
        502 -> text("تلقّت بوابة SIP استجابة غير صالحة.", "The SIP gateway received an invalid response.")
        503 -> text("خدمة SIP غير متاحة مؤقتًا.", "SIP service is temporarily unavailable.")
        504 -> text("انتهت مهلة انتظار الخادم التالي.", "The downstream server timed out.")
        486, 600 -> text("الوجهة مشغولة.", "The destination is busy.")
        else -> text("تعذّر إنشاء مكالمة SIP.", "SIP call setup failed.")
    }
    val status = if (code in 400..699) " (SIP $code)" else ""
    val trace = previewId.safeTrace()?.let { "\n" + text("معرّف المراجعة ", "Preview ID ") + "\u2066$it\u2069" }.orEmpty()
    return message + status + trace
}

// A missing directory endpoint is not evidence that the saved line was revoked.
internal fun revokeAfterDirectoryFailure(status: Int) = status == 401 || status == 403

internal fun localizedHangupCause(cause: String, arabic: Boolean): String {
    val labels = mapOf(
        "NORMAL_CLEARING" to ("انتهت المكالمة بصورة طبيعية." to "Call ended normally."),
        "NO_ANSWER" to ("لم يتم الرد على المكالمة." to "The call was not answered."),
        "USER_BUSY" to ("الوجهة مشغولة." to "The destination is busy."),
        "CALL_REJECTED" to ("رُفضت المكالمة." to "The call was rejected."),
        "ORIGINATOR_CANCEL" to ("ألغى المتصل طلب المكالمة." to "The caller cancelled the call."),
        "NO_USER_RESPONSE" to ("لم تستجب الوجهة." to "The destination did not respond."),
        "SUBSCRIBER_ABSENT" to ("المشترك غير متاح." to "The subscriber is unavailable."),
        "USER_NOT_REGISTERED" to ("الامتداد غير مسجل." to "The extension is not registered."),
        "NORMAL_TEMPORARY_FAILURE" to ("تعذر الاتصال مؤقتًا." to "The call failed temporarily."),
        "UNALLOCATED_NUMBER" to ("الرقم غير مخصص." to "The number is not allocated."),
        "INVALID_NUMBER_FORMAT" to ("صيغة الرقم غير صالحة." to "The number format is invalid."),
        "INCOMPATIBLE_DESTINATION" to ("الوجهة غير متوافقة مع إعدادات الاتصال." to "The destination is incompatible with the call."),
        "DESTINATION_OUT_OF_ORDER" to ("الوجهة خارج الخدمة." to "The destination is out of service."),
        "NO_ROUTE_DESTINATION" to ("لا يوجد مسار إلى الوجهة." to "No route is available to the destination."),
        "NORMAL_CIRCUIT_CONGESTION" to ("شبكة الاتصال مزدحمة." to "The telephone network is congested."),
        "SWITCH_CONGESTION" to ("شبكة الاتصال مزدحمة." to "The telephone network is congested."),
        "FACILITY_REJECTED" to ("رفضت الشبكة خدمة الاتصال المطلوبة." to "The network rejected the requested call service."),
        "RECOVERY_ON_TIMER_EXPIRE" to ("انتهت مهلة الاتصال." to "The call timed out."),
        "ALLOTTED_TIMEOUT" to ("انتهت مهلة الاتصال." to "The call timed out."),
        "NETWORK_OUT_OF_ORDER" to ("تعذر الوصول إلى بوابة الاتصال." to "The calling gateway is unavailable."),
        "GATEWAY_DOWN" to ("تعذر الوصول إلى بوابة الاتصال." to "The calling gateway is unavailable."),
        "INVALID_GATEWAY" to ("تعذر الوصول إلى بوابة الاتصال." to "The calling gateway is unavailable.")
    )
    val known = labels[cause]
    return if (known == null) {
        if (arabic) "تعذر إكمال المكالمة." else "The call could not be completed."
    } else if (arabic) known.first else known.second
}
