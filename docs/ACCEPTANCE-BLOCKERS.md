# Outstanding acceptance dependencies

See the [CX requirement register](FEATURE-PARITY.md) for all requirements and the [development log](DEVELOPMENT-LOG.md) for evidence. Each row records the artifact or access needed to run the next acceptance test.

| Requirement | Dependency | Work already exercised | Evidence needed for acceptance | Owner action and next step |
| --- | --- | --- | --- | --- |
| CX03-004, CX03-005, CX04-003 | Isolated FreeSWITCH image with valet and FIFO loaded | Prior application ownership regression and upstream module inventory | Live parking, pickup, bidirectional RTP, timeout, slot reuse and queue routing | Engineering builds and tests in CI. Existing lab volumes require the configured loader entries. |
| CX02-004, CX13-025 | Authorized carrier sandbox account and test numbers | Real Sofia and isolated Digest registrar, lifecycle and secret rotation | Carrier registration and call interoperability with the approved transports, destinations and caller IDs | Owner supplies scoped sandbox access and test destinations. Engineering records redacted SIP and RTP outcomes. |
| CX01-003, CX01-009, CX01-010, CX01-011 | Disposable native Debian/Ubuntu machines and sanitized upgrade data | Installer stage tests, private snapshot and archive failure fixtures | Clean installs, rollback, data restoration, and service health after reboot | Owner provisions disposable hosts and approves a sanitized fixture. Engineering runs the native drill. |
| CX10 release gate | Owner-controlled signing and physical devices | Debug APK, hosted emulator and TLS-backed extension and gateway scenarios | Signed APK install and lifecycle checks on the supported device matrix | Owner grants signing workflow access and provides the device matrix. Engineering records device outcomes and publishes the approved artifacts. |
| CX07-009 | Independent managed PBX pilot | Isolated read-only ESL probe and authorization regression | Active calls and health under the external PBX, with management denied and calls continuing through app downtime | Owner supplies isolated, read-only pilot access. Engineering records call continuity and denial evidence. |
