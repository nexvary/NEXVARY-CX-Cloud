# Runtime dependency and license evidence

This audit covers the checked-in dependency manifests of draft PR #10 and the installed web and bridge runtime packages. The SBOMs record resolved component versions and declared licenses. Runtime libraries added through the OS, the complete Android transitive graph, and native libraries extracted from release APKs still require artifact-level inventory.

| Scope | Evidence | Result |
| --- | --- | --- |
| Web JavaScript | [CycloneDX SBOM](sbom/web.cdx.json) and `npm audit --audit-level=high` | 89 runtime packages. Audit service reported zero vulnerabilities. |
| Signaling bridge | [CycloneDX SBOM](sbom/rtc-bridge.cdx.json) and `npm --prefix rtc-bridge audit --audit-level=high` | One runtime package. Audit service reported zero vulnerabilities. |
| Laravel / PHP | [CycloneDX SBOM](sbom/php.cdx.json), derived from `composer.lock` runtime packages, and `composer audit --locked --format=json` | 95 runtime packages. Audit service returned no advisories or abandoned packages. |
| Android | [Gradle declaration inventory](sbom/android-declarations.md) | Direct declarations and the Compose BOM are listed. Resolve `releaseRuntimeClasspath` and inspect the actual APK for a full transitive inventory. |
| Icons | [Icon design system](../design/ICON-DESIGN-SYSTEM.md) | Original Microsoft Fluent UI System Icons – Color 1.1.347, MIT. The copyright and license accompany the assets. |
| PBX and codecs | [Third-party notices](../OPEN_SOURCE_COMPONENTS.md) | FreeSWITCH and its standard codec code follow the upstream project license. The Opus library carries BSD terms and published patent terms. |

The npm runtime set declares MIT, ISC and BSD-3-Clause terms. PHP includes Laravel under MIT and the PDF renderer and font/SVG libraries under LGPL terms. Nette packages declare BSD-3-Clause alongside GPL alternatives. The package manifests provide the exact license declarations. SIP.js and Recharts are represented in the web SBOM. Review the Linphone SDK and its native libraries against the intended Android distribution before signing. The web stylesheet declares fallback fonts but this batch vendors no font files.

## مراجعة الاعتماديات

تتضمن ملفات CycloneDX حزم تشغيل الويب وجسر الإشارة وPHP وتراخيصها المعلنة. لم يُبلغ فحص npm وComposer عن ثغرات منشورة في الاعتماديات المفحوصة. أصول الأيقونات من Microsoft Fluent UI Color بترخيص MIT. يلزم جرد الحزم الأصلية في صورة التشغيل، واستكمال شجرة Android ومكتبات APK قبل اعتماد حزمة إصدار.
