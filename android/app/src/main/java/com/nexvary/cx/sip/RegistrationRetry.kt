package com.nexvary.cx.sip

/** Only transient transport and server failures. Linphone owns the authentication exchange. */
internal fun registrationDelay(code: Int, attempt: Int): Long? {
    if (code !in listOf(0, 408, 500, 502, 503, 504) || attempt !in 0..4) return null
    return 3000L shl attempt
}
