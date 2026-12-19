# Browser evidence

These captures came from the running Laravel application backed by isolated PostgreSQL and Redis. The sign-ins, extension and IVR used synthetic fixtures. The module capture host had FreeSWITCH offline and displays the resulting state. Both mobile and desktop captures use Chromium 156.0.8078.79 on the [application revision dfc137b](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/dfc137b).

The eight Dashboard captures were refreshed on [`ec83ef0`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/ec83ef072ab59538a522ff52795fd191e35dfca4) after validating the localized dashboard heading and cards immediately after sign-in. The earlier revision applies to the other screens.

| Screen | Language | Viewport | Theme | Capture |
| --- | --- | --- | --- | --- |
| About Developer | ar | 1440 × 900 | day | [PNG](about-developer-ar-desktop-day.png) |
| About Developer | ar | 1440 × 900 | night | [PNG](about-developer-ar-desktop-night.png) |
| About Developer | ar | 390 × 844 | day | [PNG](about-developer-ar-mobile-day.png) |
| About Developer | ar | 390 × 844 | night | [PNG](about-developer-ar-mobile-night.png) |
| About Developer | en | 1440 × 900 | day | [PNG](about-developer-en-desktop-day.png) |
| About Developer | en | 1440 × 900 | night | [PNG](about-developer-en-desktop-night.png) |
| About Developer | en | 390 × 844 | day | [PNG](about-developer-en-mobile-day.png) |
| About Developer | en | 390 × 844 | night | [PNG](about-developer-en-mobile-night.png) |
| About System | ar | 1440 × 900 | day | [PNG](about-system-ar-desktop-day.png) |
| About System | ar | 1440 × 900 | night | [PNG](about-system-ar-desktop-night.png) |
| About System | ar | 390 × 844 | day | [PNG](about-system-ar-mobile-day.png) |
| About System | ar | 390 × 844 | night | [PNG](about-system-ar-mobile-night.png) |
| About System | en | 1440 × 900 | day | [PNG](about-system-en-desktop-day.png) |
| About System | en | 1440 × 900 | night | [PNG](about-system-en-desktop-night.png) |
| About System | en | 390 × 844 | day | [PNG](about-system-en-mobile-day.png) |
| About System | en | 390 × 844 | night | [PNG](about-system-en-mobile-night.png) |
| Billing | en | 1440 × 900 | night | [PNG](billing-en-desktop-night.png) |
| Call Queues | en | 1440 × 900 | night | [PNG](call-queues-en-desktop-night.png) |
| Crm | en | 1440 × 900 | night | [PNG](crm-en-desktop-night.png) |
| Dashboard | ar | 1440 × 900 | day | [PNG](dashboard-ar-desktop-day.png) |
| Dashboard | ar | 1440 × 900 | night | [PNG](dashboard-ar-desktop-night.png) |
| Dashboard | ar | 390 × 844 | day | [PNG](dashboard-ar-mobile-day.png) |
| Dashboard | ar | 390 × 844 | night | [PNG](dashboard-ar-mobile-night.png) |
| Dashboard | en | 1440 × 900 | day | [PNG](dashboard-en-desktop-day.png) |
| Dashboard | en | 1440 × 900 | night | [PNG](dashboard-en-desktop-night.png) |
| Dashboard | en | 390 × 844 | day | [PNG](dashboard-en-mobile-day.png) |
| Dashboard | en | 390 × 844 | night | [PNG](dashboard-en-mobile-night.png) |
| Extensions | en | 1440 × 900 | night | [PNG](extensions-en-desktop-night.png) |
| Ivr Editor | en | 1440 × 900 | night | [PNG](ivr-editor-en-desktop-night.png) |
| Ivr | en | 1440 × 900 | night | [PNG](ivr-en-desktop-night.png) |
| Live Calls | en | 1440 × 900 | night | [PNG](live-calls-en-desktop-night.png) |
| Pbx Management | en | 1440 × 900 | night | [PNG](pbx-management-en-desktop-night.png) |
| Reports | en | 1440 × 900 | night | [PNG](reports-en-desktop-night.png) |
| Ring Groups | en | 1440 × 900 | night | [PNG](ring-groups-en-desktop-night.png) |
| Security | en | 1440 × 900 | night | [PNG](security-en-desktop-night.png) |
| Sip Trunks | en | 1440 × 900 | night | [PNG](sip-trunks-en-desktop-night.png) |

## Rated call usage

These four Chromium captures show the report from [`c1e64b7`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/c1e64b7f0bc53b141ba1d466b7f8ba09c9dca1e0) on isolated Laravel, PostgreSQL and Redis. The rating engine posted charges for synthetic calls. The browser checked two calls, 24 billable seconds and GBP 0.004940. Applying an earlier date range changed the report to the localized empty state. The historical Reports capture above remains available at its original revision.

| Language | Viewport | Theme | Capture |
| --- | --- | --- | --- |
| ar | 1440 × 900 | day | [PNG](usage-rates-ar-1440-day.png) |
| ar | 390 × 844 | night | [PNG](usage-rates-ar-390-night.png) |
| en | 1440 × 900 | night | [PNG](usage-rates-en-1440-night.png) |
| en | 390 × 844 | day | [PNG](usage-rates-en-390-day.png) |

## Ring-group fallbacks

Chromium verified the tenant's mailbox and IVR options and cleared the old destination when the fallback type changed on [`4c057eb`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/4c057eb7a8e699c583ab3c8c3c385f19b7f5998e). These captures use an isolated application and synthetic data.

| Language | Viewport | Theme | Capture |
| --- | --- | --- | --- |
| ar | 1440 × 900 | day | [PNG](ring-fallback-ar-1440-day.png) |
| ar | 390 × 844 | night | [PNG](ring-fallback-ar-390-night.png) |
| en | 1440 × 900 | night | [PNG](ring-fallback-en-1440-night.png) |
| en | 390 × 844 | day | [PNG](ring-fallback-en-390-day.png) |

## Ring-group pickup

Chromium checked that pickup starts disabled and that enabling it displays the live dial code for the typed group number. These captures use an isolated application and synthetic data on [`d703e99`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/d703e99ca9c26234bf0cefec508fe0b0268cafea).

| Language | Viewport | Theme | Capture |
| --- | --- | --- | --- |
| ar | 1440 × 900 | day | [PNG](ring-pickup-ar-1440-day.png) |
| ar | 390 × 844 | night | [PNG](ring-pickup-ar-390-night.png) |
| en | 1440 × 900 | night | [PNG](ring-pickup-en-1440-night.png) |
| en | 390 × 844 | day | [PNG](ring-pickup-en-390-day.png) |

## IVR destinations for V1

Chromium selected a ring group and a queue on the new IVR form on [`913defd`](https://github.com/nexvary/NEXVARY-CX-Cloud/commit/913defd5471cff9350f1ca9c17eb4483d6922d7b). The captures use synthetic data. The save and telephony paths have separate PostgreSQL and SIPp evidence.

| Language | Viewport | Theme | Capture |
| --- | --- | --- | --- |
| ar | 1440 × 900 | day | [PNG](ivr-destinations-ar-1440-day.png) |
| ar | 390 × 844 | night | [PNG](ivr-destinations-ar-390-night.png) |
| en | 1440 × 900 | night | [PNG](ivr-destinations-en-1440-night.png) |
| en | 390 × 844 | day | [PNG](ivr-destinations-en-390-day.png) |
