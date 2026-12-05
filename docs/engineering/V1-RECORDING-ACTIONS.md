# V1 recording authorization and deletion

| Action | Authorized role and boundary | Local evidence |
| --- | --- | --- |
| Web listing and playback or download | Tenant member can view owned recording metadata. Only an administrator of that organization can stream or download the audio. | The Inertia controls match direct access. The listing never returns storage paths. Browser range requests return partial audio to the owner. |
| Mobile API listing and playback | Owning tenant administrator with the explicit recording read grant. | The grant permits listing and playback. A base mobile grant or unrelated management grant cannot read audio. A foreign or expired recording returns 404. |
| Retention and consent | Tenant administrator in the owning organization, with a local PBX for consent publication. | Member denial preserves organization settings. A foreign consent destination is refused. The existing consent fixture checks a successful publish and recovery from simulated reload failure. |
| Request deletion | Tenant administrator acting on an owned recording. | Member and foreign denials leave the PostgreSQL deletion queue, recording reference and file unchanged. An authorized request queues one deletion and hides the recording while storage cleanup runs. |

The local PostgreSQL suite passed 546 tests and 6,171 assertions. Bilingual Chromium at 390 and 1440 pixels exercised the localized delete confirmation, keyboard activation, cancellation with focus restoration, a failed request and a retry that received HTTP 202. This covers the recording surface of CX07-003, CX12-014 and CX12-017. Security QA continues with the remaining administrative settings. Web QA continues with the remaining native confirmations and failure states.

## Organization profile

The web form is for administrators bound to an organization. The save route now rejects an unbound platform account before validation and does not use its last selection as a target. The authorized write locks the active organization row and preserves settings outside the submitted fields. The PostgreSQL test verifies member denial, unbound platform denial, a successful own-organization edit, and preservation of another organization even when its ID is included in the request. The action does not invoke the switch.
