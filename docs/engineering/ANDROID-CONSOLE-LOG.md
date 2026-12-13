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

## 2026-12-13

The Android server screen now offers a native owner dialog with the installed
revision, channel, maintenance indicator, management expiry and the next
browser trust expiry. The quick check collects three local measurements
and records the run in the audit log. No managed runner, arbitrary command,
update or rollback is available through this API.

A newly issued owner console grant is required. Re-pair after upgrading both
components. Ordinary phone pairing and optional browser trust remain at
30 days. Management still expires after one hour. Forgetting browser trust
targets the owner's account only. Sessions relying on remembered trust
must verify again on their next protected request. Paired phones stay
connected. Confirmation is bound to that phone and the displayed set.
Changed sets require a fresh overview.

Local PostgreSQL suite passed 676 tests with 9,172 assertions and three
field skips. TypeScript, ESLint and the web build passed. The Android
instrumentation test exercises the quick check, cancellation and explicit
confirmation with a synthetic service. Track emulator CI separately from
real-phone acceptance. Hold any deployment for the consolidated update.

Follow-up after db89bec. Exercised QR exchange and owner feature discovery
for owner, native tenant and managed tenant profiles, then verified a browser
session against a separate revoking phone. The full PostgreSQL run passed
677 tests with 9,216 assertions and three field skips. Added an Android
HTTPS contract test for overview, fixed checks, confirmation and redirect
refusal. The file permission count covers only the three sampled files.

## 2026-12-13 · Web sessions and service history

Based on 0778b9b. A fresh combined owner pairing permits listing the 20 most
recent active browser sessions and ending a selected one. The phone shows a
browser family, platform and last activity in local time. The label is a hint
derived from the browser and does not authenticate a device. A phone-bound
reference travels only in JSON. The owner confirms before revocation. The
server rechecks access, session generation and inactivity and records the
same audit event as the web profile. The browser must sign in on its next
protected request. Saved trust and phone pairing are independent.

The Android platform diagnostics view displays up to 50 events from the
existing monitor, with a filter for missing recoveries. Old samples retain
a warning. Absence of a recovery does not establish a current outage.

The isolated PostgreSQL suite passed 680 tests and 9,288 assertions.
Three managed PBX fixture cases were skipped. Android CI covers a synthetic
HTTPS service, cancel and confirm paths, and filtering with a stale sample.
Production deployment and physical phone checks remain separate.

## 2026-12-13 · Private client preview

Based on b8f3c55. The private dialer uses the Nexvary HTTPS origin and SIP
TLS port 5061. It requires a native installation, a migrated database, GD,
a persistent private cache, HTTPS, and an explicit NEXVARY_PHONE_TENANT_ID
matching the intended active organization UUID. Unset keeps phone API off.
The app obtains the internal SIP realm after extension authentication. Use
a synthetic lab tenant and test SRTP, video codecs and NAT before field use.
The previous QR grant is separate and never accepted as a phone session.

Only explicitly signed-in lines are selectable. Directory results reflect
registration snapshots, not guaranteed reachability. The external preview
is advisory. The switch makes the actual routing and admission decision.
The private login replaces manual SIP setup in this build. Keep existing
clients until the matching server has passed staged acceptance.

One-to-one chat polls while open. Text and normalized JPEGs are encrypted
at rest with the application key. This is not end-to-end encryption.
Treat a line as a shared inbox. Do not recycle it across people without
a reviewed retention and deletion policy. The fax tab uses authenticated
web inbox and outbox pages, not direct native fax grants. No TURN deployment,
group calling, background push, carrier qualification or production changes.

The isolated PHP/PostgreSQL run passed 684 tests and 9354 assertions with
three existing field skips. Android build and emulator results must be
tracked on the exact pushed commit. Do not distribute a production APK.

### Mobile fax capture and extension console follow-up

The fax outbox converts camera or gallery JPEG/PNG pages to an A4 PDF on
the device. Users can remove pages before submission. Existing server
validation, authorization and the outbox confirmation remain in control.
A synthetic PDF with the middle image removed passed local page checks.
The Chromium navigation suite includes a scan and PDF boundary check.

Added a synthetic Android screen test for the two-field login, Arabic
digits, named extension directory, international dialing, fax, settings and
logout. It uses a fake phone API and idle SIP engine. Navigation artwork
uses the repository's Fluent assets with the MIT notice packaged in Android.
Speaker routing selects an audio device. The notification hangup action
now targets the injected call engine. Keep the current call in a dialog
over the selected screen. Hardware routing, interruptions, camera and
real fax delivery require field testing. No deployment was performed.

### Private client access and video configuration

The private app gets its port at login from FREESWITCH_TLS_PORT (default
5061). The HTTPS and SIP host stays fixed. Use a trusted certificate for
the fixed hostname and configure the actual listener port before login.
Restored lines must pass the directory check before SIP registration.
Reauthenticate after a port change. VP8 and H264 can now be selected on
internal profiles alongside voice codecs. Existing defaults are unchanged.
Validate both endpoints and the media path before enabling video in the field.

The second chat migration binds both participant identities. Messages
without that binding stay inaccessible. Assigned accounts retain history
after SIP password rotation. Unassigned shared lines use their SIP secret
as part of the binding, so changing it starts a new history. Never reuse
old credentials when recycling a line. Neither participants' permissions
nor secrets are returned in the recent-conversation list. A session also
expires on organization access-generation changes. The previous Android
build e5cd66a passed 22 Android 15 emulator cases. The follow-up web scan
test passed Chromium at 2cec758. No live calls, updates or faxes were made.

### Mobile fax conversion regression

A synthetic A4 scan with black strips at both page edges lost the upper
strip during fixed Letter rendering. The outbox now fits the complete
input page to the fax raster. Passing a scan through the actual PHP
converter and Ghostscript produced a 1728 by 2156 Group 3 TIFF with
both edge marks present. A two-page PDF also produced two TIFF pages.
The mobile form offers separate camera and gallery controls. If an
extra page fails, the sender can keep the displayed pages explicitly.

Local PostgreSQL passed 688 cases and 9,422 assertions with three
managed FusionPBX tests skipped. Both phone migrations were applied and
reversed inside an isolated database transaction. TypeScript, ESLint
and Vite passed. These are synthetic tests. No carrier traffic was sent.
