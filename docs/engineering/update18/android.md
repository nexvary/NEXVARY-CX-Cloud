# Update 18 Android laboratory record

Source `fc486fafe81530ed436dcd8e2703a4c7d9bea5fe`. Local debug builds only.
No production access, real telephone traffic, release signing or balance changes.

| Artifact | SHA-256 |
| --- | --- |
| app-debug.apk | c8ba1a3416c3aed5c4b599d5e2e4ef125aa2f10e08b60341c245b1ad6f9304fc |
| app-debug-androidTest.apk | 8614420691fbf97dc6b61294c56648498a610059d417bdf1dd8d30015636ea75 |

From android run `bash gradlew :app:testDebugUnitTest :app:assembleDebug :app:assembleDebugAndroidTest`.
104 JVM tests passed, zero skipped. The isolated PostgreSQL suites PhoneClient, CrmBilling, InvoiceTax,
AccountStatement and BillingReconciliation passed 60 tests with 1,342 assertions.
The Update 17 acceptance and cycles unittest run passed four tests.

| Item | Implementation and limits |
| --- | --- |
| B78–79 | Recreate billing state on grant changes. Reload after resume or network recovery. Display server windows, timezone and prepaid net. Cross-tenant device sessions and parity across timezones still need qualification. |
| B80, B85–86 | Show the recorded outbound trunk label only for the authenticated origin. The server fixture uses a different final trunk. Return from external keypad calls to history. Replace pending rows by CDR ID. Retry the first page after 3.5 and 8 additional seconds, then after 15 and 30 more seconds if pending. Later records need refresh or reconnect. No attribution by phone number. Actual failover and invoice parity remain open. |
| B81 | Show subtotal, tax and due date when provided. Revalidate grant and snapshot after rendering before writing. A document provider may create an empty destination during selection. |
| B82 | Subtract reservations for both limits and omit unavailable values on older servers. Verify concurrent holds on paired devices before closure. |
| B83 | Opt-in for one account per installation. Android schedules a network-dependent 15-minute periodic job and can defer it. Two reads plus a final local eligibility check reduce stale delivery. Server revocation after the final read can still race delivery. Clear on credential changes. |
| B84 | Retain existing verified estimate status. |

SIP retries transient errors at 3, 6, 12, 24 and 48 seconds. A network change refreshes registration without redial.
Notification hangup is scoped to the current call token. Ringing requires a running SIP stack and notification permission.
Physical Wi-Fi/cellular handover, background restrictions, two-way audio, Bluetooth, real termination and far-end privacy remain unverified.

## Secondary JVM Android harness

A scratch copy of the same main sources used Robolectric 4.14.1, API 30, an empty Application,
native graphics for Compose and the PDF test, and local Android resources. The billing screen (2),
call frame and dial pad (6), local notification (1) and history (1) checks passed. The history run
used 480 by 960 dp and omitted screenshot capture after a PixelCopy timeout. It asserted the
posted cost and recorded gateway in the details dialog. The notification test invokes the delivery
helper directly and does not prove background scheduling or carrier delivery.

One test failed. Robolectric reported "document is closed!" on the first Android PdfDocument.startPage
before the simulated grant check. Pure export authorization tests passed independently. The Android
PDF and provider workflow require device verification. No acceptance upgrades from this harness.

## AOSP emulator

Android 11 x86_64 ran under software emulation without KVM. ADB connected and boot completed once.
Android watchdog repeatedly restarted system_server with blocked main and UI handlers.
Installation retries encountered unavailable input, package, settings and storage services before
the app could start. No instrumentation passes are claimed. On a stable isolated API 30 image,
install both debug APKs and run only the synthetic suites below.

```sh
adb shell am instrument -w -r -e class com.nexvary.cx.NotificationDeviceTest,com.nexvary.cx.InvoiceDeviceTest,com.nexvary.cx.BillingScreenTest,com.nexvary.cx.PhoneHistoryScreenTest,com.nexvary.cx.CallFrameTest com.nexvary.cx.test/androidx.test.runner.AndroidJUnitRunner
```
