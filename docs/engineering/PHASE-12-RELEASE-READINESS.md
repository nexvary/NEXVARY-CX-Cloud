# Update 12 RC1 decision

NO-GO FOR PRODUCTION. Draft PR #11 only. No release or live deployment. The evidence register is incomplete and field tests are outstanding.

- Update 10 must first take signed Update 11 (b6f95da). For 11 to 12 use an isolated clone with synchronized database, configuration and media backups. Check tenant, extension, gateway and hold identifiers before and after. Stop deletion jobs before recovery into older code. Test injected failure and restore all three snapshots together.
- The panel candidate workflow builds an unsigned archive and uses disposable VM trust only for rehearsal. Its result cannot authorize publication. Verify the official publisher signature, sequence, source and archive hash before delivery.
- The internal Android Release assembled under com.nexvary.cx.internal, version 1.0.12, code 12. Local unsigned SHA-256 4afad6c020ec447593d6d2c2018680472057747740f66ea317c1b37a57897b36. The previous internal 1.0.12 also has code 12. Test same-version replacement and upgrade from 11 with the original signing identity. Confirm Keystore data, pairing, line selection and settings. No replacement key or signed APK is included.
- Carrier privacy, live outbound audio and real delivery remain outside the isolated evidence. No paid traffic, external fax or payment authorization is implied.
