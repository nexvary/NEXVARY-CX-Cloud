# V1 web follow-up

CX12-005, CX12-006, CX12-013, CX12-014, CX12-016 and CX12-017 remain Partial.

At implementation revision `efd3c861c4435b1cd7304cd4dc9cd233b75d03de`, the existing Chromium acceptance passed in Arabic and English. Its call agent fixture exercised keyboard cancellation, return focus, the error state after one rejected deletion, retry through the application's actual DELETE endpoint, and persistence after reload. The layout check ran at 390 and 1440 pixels. Type checking, lint and the production build passed. This covers the web agent workflow. Other destructive actions, device evidence and the full accessibility matrix remain open with their respective QA owners.

The dashboard hourly metric now reports an integer for the selected organization and null without a valid selection. The tested cases distinguish a suspended or unselected organization from an observed zero, and exclude future-dated records. The Dashboard and FusionPBX feature suites passed 27 tests and 438 assertions on PostgreSQL. The remaining acceptance is reconciliation against live candidate sources across the dashboard.

The Chromium continuation exercised both provisioning actions and recording deletion on Arabic and English web accounts. Each action was canceled with the keyboard and restored focus. The simulated failure kept the row, and retry reached the real application endpoint. Recording deletion queued a request and announced the pending state. The dashboard showed different persisted counts per organization and an explicit unavailable live count. [Provisioning actions](V1-PROVISIONING-ACTIONS.md) · [Recording actions](V1-RECORDING-ACTIONS.md) · [Dashboard sources](V1-DASHBOARD-SOURCES.md)
