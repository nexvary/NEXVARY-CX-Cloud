# NEXVARY CX Cloud product vision

An organization runs its own communications platform and chooses its own
providers. An operator should be able to install it, understand service
health, change a route and recover from a failed update without handing
customer data to an intermediary. Measure quality against leading unified
communications products through reproducible operator tasks.

## Product decisions

- Prioritize reliable calling and safe upgrades. Preserve accounts, routing,
  media, tenant boundaries, spending controls and existing integrations.
  Keep cost tracking and budgets. Exclude resale, credit stores, paid
  subscription enforcement and resale payment gateways.
- Extend the current server and Android app. Share business rules on the
  server. Give each task one canonical home. Preserve old deep links.
  Show working actions with real authorized data. Explain missing data.
- Design for Arabic and English, RTL and LTR, keyboard use, phones and
  desktops in both themes. Test complete tasks across web and Android.
- Enforce least privilege, tenant scope, explicit consent, encryption,
  resource limits and auditable changes. Keep provider credentials server
  side. An unknown delivery outcome must never trigger a second charge.
- Keep the basic install independent of messaging, AI and other optional
  providers. Prebuild signed packages for Debian 12 and 13 amd64 with
  systemd. Keep two commands, SSH resilience, checkpoints, progress,
  a 5–15 minute target and one-time password handoff for nexvary.com.
  Keep signed panel updates compatible with existing data.
- Preserve the original [execution record](engineering/V1-FINAL-EXECUTION.md)
  and [requirements](FEATURE-PARITY.md). New features follow the
  [roadmap](PRODUCT-ROADMAP.md) without moving prior acceptance gates.
  OTP Center is deferred. Authentication, MFA and verification remain active.
