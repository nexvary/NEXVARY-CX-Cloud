# Update 12 RC1 decision

NO-GO FOR PRODUCTION. Draft PR #11 only. No release or live deployment. The evidence register is incomplete and field tests are outstanding.

- Update 10 must first take signed Update 11 (b6f95da). For 11 to 12 use an isolated clone with synchronized database, configuration and media backups. Check tenant, extension, gateway and hold identifiers before and after. Stop deletion jobs before recovery into older code. Test injected failure and restore all three snapshots together.
- The panel candidate workflow builds an unsigned archive and uses disposable VM trust only for rehearsal. Its result cannot authorize publication. Verify the official publisher signature, sequence, source and archive hash before delivery.
- The internal Android Release assembled under com.nexvary.cx.internal, version 1.0.12, code 12. Local unsigned SHA-256 4afad6c020ec447593d6d2c2018680472057747740f66ea317c1b37a57897b36. The previous internal 1.0.12 also has code 12. Test same-version replacement and upgrade from 11 with the original signing identity. Confirm Keystore data, pairing, line selection and settings. No replacement key or signed APK is included.
- Carrier privacy, live outbound audio and real delivery remain outside the isolated evidence. No paid traffic, external fax or payment authorization is implied.

## RC1 engineering status

Internal package com.nexvary.cx.internal uses 1.0.12 RC1 and code 13. Archived signed APKs for 1.0.11 and 1.0.12 had codes 11 and 12 and the same certificate SHA-256 151e03ebaad859097e0eb275f0a6956bb03fd2972a23f2edd0cfde7291e8c5dd. No connected handset was visible to ADB. Installed version, in-place update and pairing continuity need confirmation. Official signing remains open. Use only the original key. The Debian rehearsal uses isolated test trust and cannot authorize distribution. Preserve 10 → 11 → 12.
