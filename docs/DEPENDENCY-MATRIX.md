# Supported dependency matrix (DEP05)

Declared per parent release; validated on the canary before promotion
("theme × ACF × WP combination verified" checklist line). Background
auto-update of ACF Pro and WP core is **disabled on fleet sites** — they
move through the same pinned/canary discipline as the theme.

| salt release | WordPress core | ACF Pro | PHP | Updater |
|---|---|---|---|---|
| v7.0.0 (requirements and harness) | 7.2 in the harness | ≥ 6.3.0; harness: 6.8.11 | 8.2+ (harness: 8.2 and 8.5) | Git Updater ≥ 12 or git-deploy |
| v7.0.0 (observed on 2026-12-27) | 7.2 | Installed version not recorded | 8.4.29 | Installed version not recorded |
| v6.3.0 (observed on 2026-12-27) | 7.2 | Installed version not recorded | 8.4.29 | Installed version not recorded |
| v6.0.x – v6.1.x | The latest release only (7.2 on 2026-12-11); `style.css` says Requires at least: 7.1 and Tested up to: 7.2. The real-ACF harness pins it exactly and fails when a newer release is out; any PHP deprecation, notice or warning fails the harness | ≥ 6.3.0 (pinned min, `SALT_MIN_ACF_VERSION`); harness: 6.8.11 | 8.2+ (harness: 8.2 and 8.5) | Git Updater ≥ 12 or git-deploy |
| v2.0.x | 6.5 – 6.8 | ≥ 6.3.0 (pinned min, `SALT_MIN_ACF_VERSION`) | 8.2+ | Git Updater ≥ 12 or git-deploy |
| v0.2.x – v1.0.x | 6.5 – 6.8 | ≥ 6.3.0 | 8.2+ | Git Updater ≥ 12 or git-deploy |

The operator recorded Breeze 2.6.5 on both canary versions. On 2026-12-27 the
installed v7.0.0 files matched the tag (fingerprint `1b5d5df24ca6767b`). Varnish
hits retained the security headers and each page's own meta policy. The stored
Breeze settings contained no CSP after the purge. A hit from Breeze itself remains
unverified. The harness uses Breeze 2.6.7. Confirm the installed ACF Pro and updater
versions and complete canary sign-off before promotion.

Optional per-site plugins (v2 integrations): a WP Consent API-compatible
CMP (Complianz/CookieYes/Cookiebot…) — without one, analytics stays
cookieless/denied and maps/embeds facades never load third parties.

## Vendored runtime libraries (SEC04/DEP02)

| Library | Version | Pin location | CVE owner |
|---|---|---|---|
| enshrined/svg-sanitize | 0.22.0 | composer.lock (committed) + vendor/enshrined (committed, CI byte-verified — FLEET08) | Parent-theme maintainer: watches GitHub security advisories + `composer audit` in every CI run; a disclosed bypass triggers a fast-tracked patch release (auto-update-eligible, RELEASE-POLICY.md) |
| posthog-js | ^1.396 (package-lock) | Bundled first-party into assets/dist/analytics/posthog.*.js (CI byte-verified) | Maintainer; npm audit in CI; bundle rebuilt per release |
| maplibre-gl | ^5.24 (package-lock) | Bundled into assets/dist/maps/maplibre.*.js, loaded only on user click | Maintainer; npm audit in CI |

## Single points of failure

- **ACF Pro** (DEP01): guarded — absence shows a blocking admin notice and
  safe fallbacks, never a fatal (`inc/acf.php`). Licensing: agency developer
  licence covers the fleet; record the licence account in the agency vault.
  Rechecked for v7.0.0 on 2026-12-27: [ACF Pro uses the vendor's update channel](https://www.advancedcustomfields.com/blog/installing-and-upgrading-to-the-latest-version-of-acf/).
  Secure Custom Fields is not a substitute. Recheck before each major release.
- **Node/npm toolchain**: dev-only, never on client sites. Pinned via
  package-lock.json + .nvmrc; reproducibility enforced by FLEET08.
