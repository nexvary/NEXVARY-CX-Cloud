# APP_KEY incident review — 2026-12-01

## Status and release gate

**Phase G0.0 — application-key incident containment and deployment verification. Status: open; blocks release.**

The owner supplied a GitGuardian alert identifying a Laravel application key in `nexvary/NEXVARY-CX-Cloud`, with a reported push time of **2026-12-01 20:53:14 UTC**. A read-only review of the fetched repository history identified two distinct application-key literals. Both occur in historical versions of `phpunit.xml`, on line 24 before remediation. One remains in the reviewed branch tips.

These are confirmed source findings. They are **not evidence of a successful intrusion**, unauthorized decryption, or production use of either value. Deployment use remains unverified. The exact GitGuardian occurrence has not yet been correlated with its detector record, file, commit, and fingerprint. The email's reported push time does not establish the first source introduction or the first public exposure time.

Repository containment is implemented in `a13c344c884ca488b0a887150d4683b074e9b371`; its Cloud CI run passed. The corrected application-image gate passed on `014a0f3`; the full stack/media run and deployed-environment checks remain separate. This document does not claim that the alert is closed or that deployed keys have been rotated. No live deployment was accessed or changed during this investigation.

## Evidence baseline and coverage

The source baseline was `22aaa4ebe99077a074728c22687fdd5892082a13` on `feature/cx-engineering-integration`. Its preceding application revision was `4ecbf4089dbd54274a3c13bde1c0133d8720c0c8`. A fresh remote fetch did not advance the integration branch before this review. The branch inventory below records the state **before the incident remediation**.

The initial clone used a partial `blob:none` filter. One batch fetch hydrated the missing reachable objects; the final scan had zero missing objects.

| Review operation | Observed coverage or result |
| --- | --- |
| Reachable history | 333 commits and 5,516 Git objects |
| Unique blobs | 2,162 |
| Text-pattern scan | 2,098 text blobs; 41,428,454 bytes |
| Binary blobs excluded from text-pattern classification | 64 |
| Branch/ref inventory | 10 remote branch tips, the remote HEAD alias, and the local integration branch: 12 refs in total |
| APP_KEY candidate search | Laravel base64 literals plus raw key-like assignments and quoted key-length values on application-key lines |
| Known-value verification | Both complete Laravel-prefixed literals and their decoded raw byte sequences searched across all 2,162 blobs, including the 64 binary blobs |
| Matches for the two known literals | Four distinct blob versions; all were `phpunit.xml` |
| Matches for their decoded raw byte sequences | Zero |
| Additional quoted 16-, 24-, or 32-character raw candidates on application-key lines | Zero |

The review captured file paths, line numbers, object/commit identifiers, timestamps, lengths, and SHA-256 fingerprints. It did not print key values, matching secret lines, full environment files, or patches containing the values. The working evidence report is metadata only.

### Scope limits

- The scan covers history reachable from the fetched local refs. It does not establish the contents of deleted or unfetched refs, forks, other clones, or external caches.
- The exact-byte search includes binary blobs, but it does not decompress archives or decrypt embedded content. The pattern scan is an APP_KEY-focused check, not a complete audit of every possible secret format.
- No live `.env`, effective production configuration, database, long-running worker, GitGuardian occurrence detail, Actions log, published image, existing Docker build cache, or installed artifact was inspected by this history review.
- No matching literal or decoded bytes were found outside PHPUnit configuration in the scanned repository objects. This does not prove that a person or deployment process never copied a value into an installation.
- Commit timestamps establish source history. They do not by themselves establish when a commit first became publicly accessible.

## The two repository candidates

### Fingerprint definitions

**Literal SHA-256** hashes the exact UTF-8 bytes of the committed Laravel representation, including its `base64:` prefix and encoded characters. It excludes surrounding XML quotes and whitespace.

**Decoded SHA-256** hashes the key bytes after base64 decoding. The installed-application checker uses this form so that the same material can be recognized whether configuration represents it as a Laravel base64 string or as raw bytes. A literal fingerprint and a decoded fingerprint are expected to differ.

| Candidate | Pre-remediation location | Literal length | Decoded length | First source introduction | Current disposition |
| --- | --- | --- | --- | --- | --- |
| Current fixture, literal fingerprint prefix `f160102408f7613e` | `phpunit.xml:24` | 51 characters | 32 bytes | `a0d9103dc1fab2470287e76184506cdf0e559e47`, 2026-11-22 19:35:02 UTC | Valid key length for configured AES-256-CBC; present on nine reviewed remote branch tips |
| Earlier fixture, literal fingerprint prefix `a4d2cc94f36ce10e` | Historical `phpunit.xml:24` | 51 characters | 31 bytes | `6df80764470afc5d52b08d4e43dbef6247bdaf12`, 2026-11-22 19:16:10 UTC | Replaced in `a0d9103dc1fab2470287e76184506cdf0e559e47`; absent from the reviewed branch tips |

The earlier 31-byte value is incompatible with the repository's configured AES-256-CBC cipher. That is a property of this value and cipher combination, not a reason to dismiss the alert or assume that every installation is unaffected.

Full fingerprints, with no key values:

| Candidate | Representation hashed | SHA-256 |
| --- | --- | --- |
| Current fixture | Committed Laravel literal | `f160102408f7613e34a7e7ca227ca6e2ab139200e669bbb82a1eff7945bf8b28` |
| Current fixture | Decoded 32-byte material | `c4edaab87a27e76e1853eb10017184903929e57dc23d8394ccdb836f4374a1ea` |
| Earlier fixture | Committed Laravel literal | `a4d2cc94f36ce10ee4a8c1606db4d6a99e39a6f44418b8976b241d6ad1efd970` |
| Earlier fixture | Decoded 31-byte material | `fcd1c7001db93a5739e6a09a5f7b17069f2a3a8f83435ac68b9759b3faa9b0b9` |

Both values were configured with `APP_ENV=testing`. The current pre-remediation PHPUnit configuration forced that environment. The replacement commit explicitly described a test-key correction. These facts support classification as committed test fixtures in the inspected source; they do not establish their actual deployment history.

### Source history

| UTC time | Commit | Observed change |
| --- | --- | --- |
| 2026-11-22 19:16:10 | `6df80764470afc5d52b08d4e43dbef6247bdaf12` | Foundation commit introduced the earlier 31-byte fixture in `phpunit.xml` |
| 2026-11-22 19:35:02 | `a0d9103dc1fab2470287e76184506cdf0e559e47` | Replaced the earlier fixture with the current 32-byte fixture |
| 2026-11-22 19:40:54 | `19f9f13c0c9fa18f168a1189027e96cabbbe6a38` | Later PHPUnit configuration version retained the current fixture |
| 2026-11-22 20:01:17 | `c7b86000c483a77c74b6826034e131e85ee613ae` | PHPUnit environment settings gained forced values; the current fixture remained |
| 2026-12-01 20:53:14 | Not independently correlated with a commit | Push time reported by the owner's GitGuardian alert |

### Affected remote branch tips before remediation

All nine branches below contained the current 32-byte fixture at `phpunit.xml:24` when inspected. Fixing the integration working tree does not remove it from these other branch heads or from existing history.

| Remote branch | Inspected head |
| --- | --- |
| `origin/docs/engineering-charter` | `2d747d6df340c7a902b40411ccf1d27dafb84a41` |
| `origin/feature/cx-engineering-integration` | `22aaa4ebe99077a074728c22687fdd5892082a13` |
| `origin/feature/docker-integration-bootstrap` | `7b3d4e55fbc56346191895c0295cb5c13ca74a0b` |
| `origin/feature/fusionpbx-status` | `f484e557ecffe1d015f05e2f3e0420e10f579b4f` |
| `origin/feature/stage-1-foundation` | `36cc726cc51dc16f106f032ac588f571c73bfe23` |
| `origin/feature/tel-003-trunk-edit-reconcile` | `5083681d3aba66b9fce0bd72eb0e020e41ffee18` |
| `origin/fix/foundation-app-ci` | `09bc68226d35277ba4d91241e8b4a4dcbea00dbe` |
| `origin/fix/integration-provider-catalog` | `0cdbe076b8a8d6bcaaabbc3366670d4618a4b49d` |
| `origin/fix/tel-002-extension-enable-guard` | `db14e964f6df92b0a6d14c4cab42f40bb5fd7426` |

`origin/master`, at `a82ce2f25216bac5302fb2070fb433028eb349e1`, had no matching candidate. The remote HEAD alias pointed to `origin/feature/stage-1-foundation`. The local integration branch matched its remote head. The earlier 31-byte fixture was historical only.

## Runtime and artifact findings

Static source inspection found no fixed APP_KEY fallback in `config/app.php`: it reads the environment and supports `APP_PREVIOUS_KEYS`. The inspected deployment templates do not contain either candidate. Native and Docker installers generate application keys for new installations and preserve existing configuration on subsequent runs. The initial foundation configuration also had no literal APP_KEY fallback.

The current application uses Laravel encryption for `storage/installation-settings` (including stored database/Redis settings loaded during application boot), user MFA secrets, trunk SIP secrets, pending extension-operation secrets, and provider credentials. A blind key replacement can therefore affect startup and persistent data as well as encrypted cookies. Password hashes are a separate mechanism. The operator must verify the actual installed schema and settings inventory before planning a migration.

This source evidence reduces the likelihood of an automatic installation path copying a PHPUnit fixture, but it cannot establish the effective key of an existing installation. A configuration cache, injected environment, manually copied setting, previous-key list, or an older running process must be assessed in its actual deployment context.

A separate source finding concerns Docker build contexts. Before remediation, there was no root `.dockerignore`; the application Dockerfile copied the root build context into its Node and production stages. The Docker installer writes `deploy/.env` before building the application image. Consequently, generated deployment secrets could be copied into local image layers or build caches. This is an identified inclusion path, not proof that an image containing secrets was published or obtained by an attacker.

Native source checkouts can include tracked PHPUnit configuration without executing it as runtime configuration. The reviewed release-bundle workflow packages installer/documentation content rather than directly packaging `phpunit.xml`. Existing images, bundles, installed checkouts, and caches were not inspected for their actual contents.

## Remediation batch under verification

The following changes form the local containment batch. Their presence or design does not substitute for the pending executed evidence.

| Area | Change and intended result | Verification status in this document |
| --- | --- | --- |
| PHPUnit bootstrap | Replace the committed key with a fresh cryptographically random 32-byte key per test process. Require testing mode; synchronize the test environment and key across PHP environment stores; clear inherited previous keys; isolate the configuration-cache path so a deployed cache cannot restore an installation key. | Local implementation completed, including synchronized APP_ENV and a random absent APP_CONFIG_CACHE path; hosted PHP passed on `a13c344` in Cloud CI 46751213580 |
| Encryption regression coverage | Verify effective application-key identity using boolean assertions, key length, independent process fingerprints, empty previous keys, an encryption round trip, and rejection outside testing. Assertions must not print key values when they fail. | Passed on `a13c344` in Cloud CI 46751213580 |
| Current-tree guard | `scripts/check-app-key-literals.py` rejects application-key literals across the current tracked source tree. `scripts/tests/test_app_key_literals.py` covers the guard's intended detections, and CI invokes both. | Implementation owner reports 15 local Python tests passed; hosted CI pending |
| Docker context | Root `.dockerignore` excludes environment files, Git history, runtime data/caches, and private key material while retaining the two environment templates. The Dockerfile recreates required runtime directories and builds assets/dependencies in their designated stages. | Static compatibility reviewed; real context matcher passed on `a13c344`; application-image build/probe passed on `014a0f3`; full stack/media result remains separate |
| Docker CI probes | `scripts/qa-docker-context.sh` and its CI step check that runtime-secret probe files are excluded from the application context. | Implementation owner reports local shell syntax and ignore-rule fixture checks passed; actual hosted Docker verification pending |
| Installed-application diagnostic | `scripts/check-installed-app-key.php` reads effective configuration and reports metadata for the current key and every previous-key slot, comparing decoded material against both known fingerprints. | Passed on `a13c344` in Cloud CI 46751213580; no deployment execution performed |

The preceding source audit missed both historical literals. Its existing TruffleHog workflow used `--only-verified`, which did not establish APP_KEY coverage or absence of an exposed key. The remediation adds the dedicated offline APP_KEY check; the generic scanner separately reports verified findings and verification errors with `--results=verified,unknown --fail-on-scan-errors`. This is not a claim that every unverified secret format is covered.

The current-tree guard is a prevention control for new source changes. It does not purge historical commits, scan every external artifact, or prove that a deployment uses a different key. The Docker exclusion change applies to future builds with that context; it does not remove secrets from previously created image layers or caches.

### Validation record

| Evidence | State |
| --- | --- |
| Historical repository scan and branch inventory at the recorded baseline | Completed; scope and limitations recorded above |
| Exact literal/decoded-byte comparison over reachable Git blobs | Completed; matches confined to historical PHPUnit configuration |
| Local Python and shell checks for the remediation batch | Implementation owner reports 15 Python tests, `bash -n`, `git diff --check`, and local ignore-rule fixture checks passed; these are not PHP execution or Docker build evidence |
| Hosted PHPUnit suite and diagnostic regression tests | Passed on `a13c344`: 348 tests / 2,572 assertions, including 13 diagnostic and 3 bootstrap cases |
| Hosted Docker context probes and affected build checks | Context matcher passed on `a13c344`: 25 excluded / 13 retained; application-image build/probe passed on `014a0f3`; full stack/media result remains separate |
| Effective configuration of each deployed application/replica | Unverified; not accessed |
| Existing workers, image layers, build caches, and distributed artifacts | Unverified; not inspected |
| Exact GitGuardian occurrence correlation and disposition | Pending; alert remains open |

Record the actual tested source SHA, CI run, command, and result when these checks execute. A passing unrelated workflow does not close any of the pending gates.

The staged current-tree guard additionally passed across **596 tracked files** before publication. This check does not re-scan Git history or deployments.

## Hosted containment evidence — a13c344

[Cloud CI run 46751213580](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751213580) completed successfully on exact source commit `a13c344c884ca488b0a887150d4683b074e9b371`, source tree `4169a8d6ff091fc836a1ad7193bf0a3b00e1f44e`. This was a push checkout, not inferred evidence from a different PR merge revision.

- Security Audit job `143014536825` passed all 15 Python guard regressions and the current-tree scan over 596 tracked files. The same detector was also checked locally against the two original historical PHPUnit blobs and found both with fingerprint-only diagnostics.
- Docker BuildKit exercised the actual ignore matcher: all 25 excluded synthetic paths were absent and all 13 required source/template paths remained. This is executed context evidence, not yet evidence for the complete application image or an existing deployment.
- Frontend, backend, localization, installer and the aggregate CI gate passed. Backend job `143014536662` passed **348 tests / 2,572 assertions** (42.30 seconds), including all 13 diagnostic and 3 test-bootstrap cases. Both separate-process CLI tests passed: cached-key precedence and safe handling of malformed environment files.
- GitHub reported PR mergeability as `dirty` and did not create PR-triggered workflows. A read-only local merge of base `36cc726cc51dc16f106f032ac588f571c73bfe23` and this head returned success with the exact source tree. No merge or history rewrite was attempted. The follow-up workflow change enables the existing Docker Integration gate on pushes to the active integration branch while preserving its PR gate, so application-image verification does not depend on that pending PR state.
- Actual application-image build/probe, existing artifacts, deployed current/previous keys and alert correlation remain pending. No production incident closure follows from the successful CI run.

[Cloud CI run 46751824192](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751824192) also passed all six jobs on follow-up commit `55e51fb33d6e92c9c7361067357e0b1237888deb` (tree `a0c310c787c2b361a50b1f251b5c34fa9b201474`). [Docker Integration 46751824123](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46751824123) started from that exact push revision; its application-image gate must be checked separately before calling it passed.

### Image-gate correction after the first application build

Docker Integration `46751824123` on `55e51fb` completed the application/RTC build successfully, then failed the new image-inspection step before recording a path-check result. The initial selector assumed `docker compose config --images app` returned one line, although the command can include dependency service images. That run does not prove that runtime files were found in the image and does not pass the image gate.

The follow-up selects only `services.app.image` from Compose JSON without resolving service env-file contents into that output, resolves its local immutable image ID, and reports only the specific checked path on failure. The app build/image check now precedes the independent, potentially lengthy FreeSWITCH build so this containment check is resolved first. A new run must pass the corrected step before image acceptance is recorded; stack/media regression remains a separate result.

## Accepted image boundary and current handoff — 014a0f3

The corrected image probe passed on exact source/workflow commit `014a0f36793822690080c03b133461237a6bf09a`, tree `cf7f97b62d2a02f3f32747b9a72a1e53f2768357`:

- [Cloud CI 46753654212](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46753654212) completed successfully on that SHA.
- [Docker Integration job 143023221764 in run 46753653907](https://github.com/nexvary/NEXVARY-CX-Cloud/actions/runs/46753653907/job/143023221764) passed `Build app and rtc-bridge images` and `Verify application image contains no runtime key files` at 21:54:57 UTC on 2026-12-01. The latter inspects the local immutable app image without Compose environment injection, mounts, networking or application startup: the five known runtime-secret/history paths are absent and the four required application/asset paths are present.
- At that observation the rest of Docker Integration was still running, starting the independent FreeSWITCH acquisition/build. This receipt accepts only the two named steps. It does not claim the full media/native regression passed or inspect existing customer images.
- The preceding failed run `46751824123` remains failed. Its selector assumption was corrected, not ignored or reclassified as success. Current-tree containment and the image boundary are implemented and verified; live-key matching, other affected active branches, old artifacts and exact alert disposition remain open release gates.

The final handoff documentation commit may follow this tested revision. Report its documentation SHA separately from the source/workflow SHA actually tested. The updated Arabic execution prompt starts from these remaining gates and then G0.1, preserving the complete sequential module scope and the explicit release blocker.

## Read-only verification in a deployed environment

After reviewing and validating the diagnostic, an authorized operator should run it **inside the same application environment** that serves the deployment, with the correct checkout, installed `vendor` dependencies, mounted files, injected environment variables, application account, and configuration-cache path. An arbitrary shell with different environment variables can produce a misleading result.

From the application's checkout:

```sh
php scripts/check-installed-app-key.php
```

For the repository's Compose deployment, from its authorized host checkout:

```sh
docker compose --env-file deploy/.env exec -T app php scripts/check-installed-app-key.php
```

These commands assume the reviewed script is available in that deployment. Making it available must follow the installation's authorized maintenance process. Do not copy or print the environment file to perform this comparison, and do not run the test bootstrap against production.

The diagnostic loads Laravel environment/configuration handling, including cached configuration when present. It does not boot application service providers, decrypt application data, connect to the database, generate keys, write caches, or alter configuration. It suppresses configuration-error details that could otherwise contain source values. Normal output contains only key-slot labels, status, decoded-byte fingerprint prefixes, lengths, cipher validity, known-fixture matches, and cache/scope metadata.

| Exit status | Meaning and required interpretation |
| --- | --- |
| `0` | The current key and configured previous keys are valid for the recognized cipher and do not match either known fixture in this CLI configuration. This is not proof that the environment has never been compromised. |
| `1` | At least one key/cipher condition needs attention. Inspect the metadata: a known-fixture match, missing or invalid key, or unsupported/invalid configuration must not be treated as the same finding. |
| `2` | Configuration could not be read. No clean-key conclusion is available; configuration was not changed. |

The output's `sha256_prefix` refers to **decoded key bytes**. Compare it with `c4edaab87a27e76e` for the current public fixture or `fcd1c7001db93a57` for the earlier fixture, not with the literal prefixes in the history table.

A new CLI process cannot inspect configuration retained by existing PHP-FPM, queue, scheduler, or other application workers. Record this limitation, check each replica/environment, and account for long-running processes when planning remediation. A local development result is not deployment evidence.

## If a deployed current or previous key matches

Treat a matching valid key as exposed and keep G0.0 open. A match establishes use of known public key material; it does not establish who accessed data or whether an intrusion occurred. An invalid matching key also needs correction and investigation, even though it cannot operate with the recorded cipher.

1. **Preserve evidence and recoverability.** Record sanitized metadata, affected environments, revisions, configuration sources, and times. Securely back up the database and relevant encrypted storage, and retain the necessary old decryption material in the installation's approved secret-storage process. Verify a recovery plan without placing keys in source control, tickets, logs, or this document.
2. **Inventory actual encrypted and key-dependent data.** Identify encrypted model fields, settings, stored integration credentials, files, cookies/session state, signatures, jobs, and backup workflows that actually depend on APP_KEY in this installation. Do not assume a key change is harmless because unit tests pass or because the key originated as a test fixture.
3. **Plan a controlled replacement and data migration.** Generate and install an independent replacement through the approved secret-management process. Define how each persistent encrypted field will be decrypted with the old key and re-encrypted with the new key, how writes will be coordinated, and how failure/rollback will preserve access to data. Do not run a blind `key:generate` operation against a live installation.
4. **Handle previous keys explicitly.** Keeping an exposed key in `APP_PREVIOUS_KEYS` continues to accept material encrypted under that key. It is not complete revocation. If a migration requires a temporary compatibility window, bound and document it; finish migration and remove the exposed value from all previous-key slots. Do not commit either old or new key material.
5. **Refresh key consumers and authentication state.** Rebuild configuration caches with the intended environment and restart or replace all processes that consume the key. Invalidate affected sessions/cookies and other key-dependent authentication material as required by the actual application behavior. Review whether separately stored credentials also need rotation based on their exposure, without assuming every password hash depends on APP_KEY.
6. **Verify the outcome.** Repeat the metadata comparison in every affected environment and replica, verify current and previous-key slots, confirm long-running processes received the intended configuration, and exercise the relevant encrypted-data workflows. Retain only sanitized evidence. Review appropriate access/security records for evidence of misuse.
7. **Address retained artifacts.** Inventory affected images, build caches, backups, and distributed artifacts. Rebuild clean images after context exclusions are verified and handle obsolete sensitive artifacts through the authorized retention/cleanup process. Preserve recovery evidence where required.

Do not close the GitGuardian alert solely because the source value was removed or classified as a test fixture. Correlate the exact occurrence and record the deployed-key/artifact assessment first. Do not rewrite repository history, force-push branches, change visibility, or delete artifacts as an automatic part of this remediation. Any separately authorized history cleanup cannot revoke a key that has already been copied elsewhere.

## G0.0 exit evidence

**Phase 0 status — BLOCKED — EXTERNAL EVIDENCE.** An exact literal and decoded-byte check of all ten fetched branch trees at integration baseline `59b65e6` found matches only in `phpunit.xml` on seven older tips. The integration, default and master trees were clear. The current-tree guard passed across 818 tracked files at the baseline. The older tips, public history, effective deployment configuration and retained artifacts remain in scope for the incident owner. The two separate TruffleHog URI findings were synthetic fixtures. [Phase 0 evidence](../engineering/CURRENT-ACCEPTANCE.md#phase-0-ci-repair)

G0.0 remains a release blocker until the incident owner records:

- The exact GitGuardian occurrence and its relationship to the reviewed repository candidates, with no raw key values in the record.
- The remediation commit and applicable hosted PHP, guard, Docker-context, and affected build results, including actual run identifiers and limitations.
- A disposition for affected active branches and release inputs; historical occurrences remain explicitly recorded.
- An environment/artifact inventory and effective-key comparison, including previous keys and the limits of checking existing workers. If no relevant deployment exists, record that owner-confirmed inventory rather than inventing a runtime test.
- For any matched deployment, completed migration/revocation, session/process handling, recovery verification, and remaining incident-review actions.

Source containment, runtime verification, and alert disposition are distinct pieces of evidence. Until their results are recorded, the repository fix is a containment change under verification and the incident remains open.
