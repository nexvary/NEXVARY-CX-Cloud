package com.nexvary.cx.sip

data class ReviewedLine(val extension: String, val realm: String, val previewId: String?, val privateRoute: String? = null, val selection: String? = null) {
    fun matches(username: String?, domain: String?) =
        extension.isNotBlank() && extension == username && realm.isNotBlank() && realm.equals(domain, ignoreCase = true)

    fun failure(protocolCode: Int, error: Boolean): SetupFailure? = when {
        protocolCode == 487 -> null // Locally cancelled INVITE
        protocolCode in 400..699 -> SetupFailure(protocolCode, previewId, privateRoute != null)
        error -> SetupFailure(0, previewId)
        else -> null
    }
}

data class SetupFailure(val code: Int, val previewId: String?, val privateCall: Boolean = false)
