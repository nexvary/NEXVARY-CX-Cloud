# FIELD-007 visual comparison

Headless Chromium captured the CX Cloud app with an isolated PostgreSQL,
Redis and FreeSWITCH fixture. Before uses f8f8cbc. After uses this change.
Both use the same fixture, routes and viewports. The identities and traffic
in the fixture are synthetic.

| Route | Viewport and theme | Before | After |
|---|---|---|---|
| Dashboard | English LTR, day, 1440 px | [Before](evidence/field007/before-dashboard-en-day.png) | [After](evidence/field007/after-dashboard-en-day.png) |
| New SIP gateway | Arabic RTL, night, 390 px | [Before](evidence/field007/before-gateways-ar-night.png) | [After](evidence/field007/after-gateways-ar-night.png) |
| Server | English LTR, day, 1440 px | [Before](evidence/field007/before-server-en-day.png) | [After](evidence/field007/after-server-en-day.png) |
| About the Developer | Arabic RTL, night, 390 px | [Before](evidence/field007/before-developer-ar-night.png) | [After](evidence/field007/after-developer-ar-night.png) |

Browser assertions cover both directions and themes on all four routes,
visible feature icons, image loads, unique gradient IDs, public brand
marks and viewport overflow. Functional icon labels remain on the
controls. Decorative vectors are hidden from assistive technology.

## Artwork

The shared gradients, housing and face vectors use the approved
[NEXVARY-Design icon source](https://github.com/nexvary/NEXVARY-Design/blob/34a45a64d4f8ae56ced99322c8097a7f63445f46/packages/icons/artwork.ts).
CX-specific symbols use that palette. Existing Fluent artwork supplies the
voice, contact-center, telephony and other product-specific marks. Its MIT
notice remains with the SVGs. The local React adapter preserves the existing
Vite build and app architecture.

Telnyx, Twilio and SignalWire marks come from their own sites. The Twilio
header wordmark retains the provider's brand red. Site marks identify the
corresponding provider or destination. All marks retain their owners'
trademarks. Other providers use the gateway symbol and their visible name.
[Telnyx artwork](https://telnyx.com/images/home-v7/telnyx-black.svg) ·
[Twilio header](https://www.twilio.com/en-us/press) ·
[SignalWire header](https://signalwire.com/)

The Facebook, GitHub, YouTube and X vectors use the NEXVARY-Design library's
Font Awesome Free 6.7.2 outlines, with the bundled CC BY 4.0 attribution.
Social destinations are taken from the company website. [Company site](https://nexvary.com) ·
[Attribution](../../public/licenses/FONT-AWESOME-BRANDS.txt)
