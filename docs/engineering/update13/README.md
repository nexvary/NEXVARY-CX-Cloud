# Update 13 engineering evidence

## Scope

The signed Update 12 baseline is e9dc6c34a20df6ac1247d5a707e31ff0e6c10841. The Development channel is unchanged.

The previous Android client requested Linphone privacy. The preview lacked that intent and the native route copied the inbound caller number. Neither established an approved carrier identity for the outgoing leg. No production trace establishes which hop rejected a field call or substituted a number.

Enable admission before attesting gateway identity. Verify the owned number and provider overrides independently. Grant only approved lines and routes. CLIR is scoped to Egyptian mobile destinations on the native path. The SIPp fixture sends only to loopback. Validate carrier acceptance and handset display separately with authorized destinations. Record network, consent, time, review ID, safe response code and displayed privacy state. Keep credentials, full SIP traces and phone numbers out of evidence.

## Android

Source 98136ccb80ca537aa47b392e8199d653bb92eb58. Internal package com.nexvary.cx.internal, 1.0.13 (15). APK SHA-256 bb1e5ab9c54b060796fab5410822c7f828fccd54f36621614bf43a3be552b838. Verified v2 and v3 against the code 14 certificate SHA-256 151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd.

Android API 35 emulator accepted install -r over 1.0.12 (14). The application ID, UID 10148, first install timestamp and English welcome screen persisted. This fixture was unpaired.

## Interface

Run scripts/qa-update13.mjs against the production bundle with QA_CHROMIUM_PATH and QA_SCREENSHOTS set. All four language and theme combinations passed on Chrome. The images show synthetic lab data. Tests cover direct links, opening and moving panels, minimizing, restoring, tiling, keeping an unsaved field, mobile tabs and canceling a dirty close. Two in-frame WebRTC peers exchanged generated audio across an Inertia page transition. Provider calls and the browser SIP registration flow require separate verification.
