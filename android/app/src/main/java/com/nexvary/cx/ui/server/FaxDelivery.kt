package com.nexvary.cx.ui.server

internal fun faxMayRetry(state: String, retryable: Boolean, destination: String?): Boolean =
    retryable && state == "failed" && destination == null

internal fun faxInProgress(state: String): Boolean =
    state == "queued" || state == "dispatching" || state == "submitted"

internal fun faxReviewed(pages: Int, viewed: Set<Int>): Boolean =
    pages > 0 && viewed.size == pages && (0 until pages).all { it in viewed }
