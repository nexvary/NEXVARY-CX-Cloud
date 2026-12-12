# Dashboard and Android management development log

## 2026-12-12

Based on 5fc382b. The visible digital clock and a locally served Kufi card
adapt to desktop and mobile widths. Developer contact defaults to cx@nexvary.com.

Browser trust remains opt-in for 30 days. New standard mobile enrollments
last 30 days. One-time codes expire after ten minutes for standard access
and five minutes for management. Combined management lasts one hour.
The server rechecks the issuing identity, organization and role. SMS sending
requires a separate grant. A paired Android client can display health data
and launch allowed administration pages using independent browser authentication.
A separate Android build is required.

Local checks passed for TypeScript, lint, web build, bilingual Chromium
navigation, synthetic audio and PostgreSQL (670 tests, 9,118 assertions).
Three managed field cases were skipped. Track Android CI and real-device
acceptance separately. Hold deployment for a consolidated update rehearsal.
