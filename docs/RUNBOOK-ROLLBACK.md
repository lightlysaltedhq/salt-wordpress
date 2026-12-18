# Rollback & recovery runbook (FLEET02)

**Scenario:** a promoted parent release is breaking a live site. This runbook
is the rehearsed escape hatch — follow it top to bottom. Roll BACK first,
diagnose later.

**Downtime target: ≤ 15 minutes** from incident confirmation to the prior
tag serving traffic. Rollback is verified on the canary at every release
(release checklist line "rollback rehearsed").

## 0. Before every promotion (the insurance)

1. Record the site's current known-good tag in the site log (e.g. `v1.3.2`).
2. Snapshot the parent theme directory:
   `cp -r wp-content/themes/salt-wordpress wp-content/themes/.salt-backup-v1.3.2`
   (or rely on the host's file snapshot if it restores in < 5 min).
3. Confirm a filesystem access path (SFTP/SSH) INDEPENDENT of wp-admin.

## 0a. After every parent update on a Breeze site

Breeze replays one stored list of security headers on every page it serves from its own
cache, and stores that list inside each cached page too. A list captured before the site ran
6.2.0 may hold a `content-security-policy`, which keeps refusing the page's inline code after
the update (docs/HOSTING.md, "A Breeze list captured before 6.2.0"). Straight after the
update, over SSH from the WordPress root, with no browser login:

1. `grep -il 'content-security-policy' wp-content/breeze-config/*.php`. Stop on a missing
   or unreadable config. With no match and no HSTS change, skip step 2 only.
2. `wp eval 'Breeze_ConfigCache::write_config_cache();'` captures the list again, with Salt's
   filter in place.
3. `wp breeze purge --cache=all` clears Breeze's cache and Varnish.
4. Repeat step 1, which must now list no file. Use GET and HEAD on two pages, confirming
   the responding layer and a cache hit from its status or logs. Check the policy in the
   HTML as well as the shared header (docs/HOSTING.md). If the early HSTS include is
   enabled, verify a single intended value on HTTPS hits and misses and none on HTTP.
   Recheck after rollback: older parents may capture HSTS in Breeze again. A theme
   rollback does not undo a browser's HSTS state.

Until a Breeze site runs 6.2.0, don't log in to wp-admin as an administrator through
wp-login.php, and don't save Breeze's settings or the permalinks there. Each makes Breeze
capture its list again.

## A. wp-admin is reachable (non-fatal breakage)

**Tag zip install (the rollback path):**
1. Over SSH, from the WordPress root, install the prior tag's zip in place:
   `wp theme install https://github.com/lightlysaltedhq/salt-wordpress/archive/refs/tags/<prior-tag>.zip --force && wp cache flush`
   (and purge the page cache, e.g. `wp breeze purge --cache=all`).
   The zip's top-level folder is `salt-wordpress-<version>`; WP-CLI renames a
   GitHub archive to the repository name ("Renamed Github-based project from
   'salt-wordpress-5.0.0' to 'salt-wordpress'"), so it replaces
   `wp-content/themes/salt-wordpress` with no manual rename. Confirm with
   `wp theme list`: one `salt-wordpress`, active, at the prior version, and no
   `salt-wordpress-<version>` folder. If one appears (another installer), move
   it into place as in §B step 2.
2. Spot-check the pages that were broken + one composed page + one archive.

This is a plain download, not a GitHub API request, so it needs no token and
does not use the server's 60-an-hour API limit (measured on the canary: 0
requests per install). Run it as the SSH user PHP runs as, so the folder
keeps the owner Git Updater needs for later updates.

**Do not roll back with Git Updater's install.** `wp theme install-git` took
about 16 API requests per install on the canary (the WP Admin branch/tag
switcher also goes through the API; its count was not measured), out of 60 an hour shared by every
site on the server. Keep Git Updater for routine updates, where one refresh is
cached for 12 hours; use the zip for rollbacks and reinstalls.

**git-deploy transport:**
1. `cd wp-content/themes/salt-wordpress && git fetch --tags && git checkout <prior-tag>`
2. Same spot-checks.

## B. wp-admin is NOT reachable (fatal — the child can't even load)

A fatal in the parent takes wp-admin down with it (`Template: salt-wordpress` means the
child cannot boot without the parent). Do NOT try to fix forward on
production.

1. Over SFTP/SSH, move the broken parent aside:
   `mv wp-content/themes/salt-wordpress wp-content/themes/.salt-broken`
2. Restore the snapshot: `mv wp-content/themes/.salt-backup-<tag> wp-content/themes/salt-wordpress`.
   If no snapshot exists, install the prior tag from the public repository.
   The repository is public, so this needs no token, key or login (SEC03):
   `cd wp-content/themes && curl -fsSL -o salt-prior.zip https://github.com/lightlysaltedhq/salt-wordpress/archive/refs/tags/<prior-tag>.zip && unzip -q salt-prior.zip && mv salt-wordpress-<prior-version> salt-wordpress`,
   where `<prior-version>` is the tag without its `v` (GitHub names the
   extracted folder that way). That URL is a plain download, not a GitHub API
   request, so it is not held back by the 60-requests-an-hour limit (§Updates
   without a token). If the host cannot reach GitHub, upload the same zip from
   a copy kept with the release record, then unzip and rename it the same way.
   The zip needs no build step: it carries `assets/dist` and the vendored
   runtime libraries (FLEET08).
3. Confirm the site renders and wp-admin loads.
4. Keep `.salt-broken` for diagnosis; delete after the post-mortem.

## C. After any rollback

1. Re-pin the site to the restored tag so no auto-update re-breaks it.
2. Post in the fleet channel: site, symptom, rolled-back-to tag.
3. File the defect against the parent repo; the bad tag gets a `-yanked`
   note in CHANGELOG.md and must never be promoted to another site.
4. Re-run the site's override re-verify if the rollback crossed a major
   version (child overrides may target the newer markup).

## D. Moving an existing install to salt-wordpress (5.0.0)

From 5.0.0 the repo is `lightlysaltedhq/salt-wordpress`, and Git Updater
only matches a theme whose folder is the repo name. A site installed before
5.0.0 has the parent at `wp-content/themes/salt` and a child saying
`Template: salt`. Move it in this order, over SFTP/SSH with WP-CLI, outside
busy hours. Do not use Git Updater for any of it: until step 4 is done it
cannot see the theme.

1. **Back up.** Snapshot the parent and child folders and the theme options:
   `cp -r wp-content/themes/salt wp-content/themes/.salt-backup-pre-5.0.0`,
   the same for the child, and
   `wp option get template`, `wp option get stylesheet` and
   `wp option list --search='theme_mods_*' --format=json` saved to a file
   (or take a full DB backup).
2. **Rename the parent and repoint the child in one step**, with no page
   load in between. WordPress falls back to a default theme if it finds the
   active parent missing, so do all three together:
   `mv wp-content/themes/salt wp-content/themes/salt-wordpress`, change the
   child's `style.css` to `Template: salt-wordpress`, and
   `wp option update template salt-wordpress`. If the parent itself is the
   active theme (no child), also `wp option update stylesheet salt-wordpress`.
3. **Carry the theme mods if the parent was ever the active theme.**
   WordPress keys Customizer settings and menu locations by folder, so
   `theme_mods_salt` does not follow the rename. If it exists, copy it:
   `wp option get theme_mods_salt --format=json > /tmp/mods.json` then
   `wp option update theme_mods_salt-wordpress --format=json < /tmp/mods.json`.
   A site that only ever ran the child keeps its mods under the child's own
   folder and needs nothing here.
4. **Update the parent to 5.0.0** in place: in the parent folder,
   `git fetch --tags && git checkout v5.0.0` (git-deploy), or replace its
   contents with the v5.0.0 release, renaming the extracted
   `salt-wordpress-5.0.0/` folder to `salt-wordpress`. Then delete the
   site's `SALT_UPDATER_TOKEN` line from `wp-config.php` if it has one: the
   repo is public and updates need no token (§Updates without a token).
5. **Confirm Git Updater sees the repo.** Themes shows Salt 5.0.0 as the
   parent, the "Git Updater will not offer updates" notice is absent, and
   Git Updater's Remote Management/theme list shows
   `lightlysaltedhq/salt-wordpress` on branch `main` with no update error.
   Spot-check a composed page, an archive and menu locations.

To undo, restore the step 1 snapshots and the saved `template`/`stylesheet`
values.

## E. Taking a parent major on a site with a child theme (ID-3607)

The update every client site takes: the child is active, the parent is its
`Template: salt-wordpress`. Proved on the canary on 01/12/2026 with a child
cut from grain-wordpress (renamed by its `bin/rename.php`, pinned to v5.0.0)
taking v6.0.1 through Git Updater, with no token (record below). That child
needed no change, because Grain runs on both majors. The path for a child
that must change (step 4, second case) has not been rehearsed yet.

1. **Read the target's BREAKING sections** in `CHANGELOG.md`, every release
   between the pin and the target, against each row of the child's
   `OVERRIDES.md` and each entry of its `salt-overrides.json`. The child
   must change if any of its files relies on something a BREAKING section
   removes or changes. For example, a section file copied from 5.x that
   calls `salt_section_wrapper_args()` fatals on 6.x, which removed it in
   favour of `salt_section_contract_args()`.
2. **If the child must change, build and prove it on staging first.**
   Never ship the child or the parent to production on its own. A child
   file written for 6.x fails on a 5.x parent (see below), and a 5.x
   section file calling a removed function fails on a 6.x parent, on every
   page that has that section. On a staging copy of the site, make the
   child's changes on a branch of its repo, then rehearse step 4's
   maintenance window in the same order, with §A's tag zip install of the
   target in place of `wp theme update` (it uses no API requests, and it
   does not end maintenance mode, so run `wp maintenance-mode deactivate`
   after it). Time the window. Then work through the update flag and run
   the sign-off checklist there (step 6). Merge the child's branch, and
   note the commit staging passed on. Production changes only once
   staging passes.
3. **Record the starting state:** `wp theme list`, `wp option get template`,
   `wp option get stylesheet`, `wp plugin list`, and
   `curl -s https://api.github.com/rate_limit` (at least 20 left, see
   §Updates without a token). Snapshot the child as §0 does the parent:
   `cp -r wp-content/themes/salt-{client} wp-content/themes/.salt-{client}-backup`.
4. **Update the parent from the command line**, from the WordPress root, as
   the user PHP runs as. First
   `wp git-updater cache delete && wp theme update salt-wordpress --dry-run`
   (the dry run must offer the target). Then:
   - **The child needs no change:**
     `wp theme update salt-wordpress && wp cache flush && wp breeze purge --cache=all`.
     Git Updater offers and installs the parent while the child is active;
     the child is untouched. On the canary this took 12 s from cache clear
     to updated.
   - **The child must change:** deploy both in one maintenance window, each
     command straight after the last, in this order:
     1. `wp maintenance-mode activate`
     2. deploy the child commit staging passed on, the way the site's child
        is normally deployed;
     3. `wp theme update salt-wordpress`
     4. `wp cache flush && wp breeze purge --cache=all`, then
        `wp maintenance-mode status`, and `wp maintenance-mode deactivate`
        if it is still on.

     From the first command visitors get WordPress's "Briefly unavailable
     for scheduled maintenance" page (503), so no page is served with the
     child and the parent on different majors. WP-CLI keeps working while
     maintenance mode is on. The child goes in before the parent because
     the parent update ends maintenance mode itself: WordPress's theme
     updater deletes `.maintenance` when it finishes updating the active
     theme's parent, so a child deployed after it would leave a gap.
     WordPress also ignores a `.maintenance` file more than 10 minutes old,
     so the window must stay well under that. If `wp theme update` fails,
     the parent is still at the pin with the new child in place, and the
     updater may already have ended maintenance mode: put the child back at
     once (step 7).
5. **Check the result:** `wp theme list` shows the parent at the target and
   the child still active; the installed folder matches the tag
   (`find . -type f ! -name '.*' | sort | xargs sha1sum` against a
   `git archive` of the tag: 442 files identical for v6.0.1); the folder is
   owned by the application user. If the child changed, its folder is the
   commit staging passed on. On a Breeze site, run §0a's check now.
6. **Work through the update flag** (Themes or Updates screen, or
   `wp eval 'print_r( salt_override_flag_items( $l = salt_overrides_load(), salt_override_child_section_views( $l["child_dir"] ) ) );'`):
   it lists every `logic` entry and any disagreement between
   `salt-overrides.json` and the child's files. Re-verify each one, then
   run the §16 sign-off checklist and record the date and versions in the
   child's `OVERRIDES.md` ("Last parent update").
7. **If anything fails, roll back.** If the child did not change, roll the
   parent back with §A's tag zip install; the child needs nothing. If it
   did, roll both back together, in this order:
   1. `wp maintenance-mode activate`
   2. §A's tag zip install of the prior tag (skip it if the parent never
      left the pin). It does not end maintenance mode. The parent goes
      back first so that WP-CLI loads a matching parent and child while it
      installs.
   3. Put the child back from its step 3 snapshot:
      `mv wp-content/themes/salt-{client} wp-content/themes/.salt-{client}-broken && mv wp-content/themes/.salt-{client}-backup wp-content/themes/salt-{client}`
      (or redeploy its pre-update commit).
   4. `wp cache flush && wp breeze purge --cache=all && wp maintenance-mode deactivate`

   Then work through §C, including its step 4: re-verify the child's
   overrides against the restored pin, and spot-check the pages that use
   them.

Found while proving it:

- **Before 6.0.0, a child's section template is the whole section.** A
  child file written for 6.x (a view, or a `logic` section using
  `salt_section_contract_args()`) is loaded whole by a 5.x parent and fails
  on functions 5.x lacks. Check the child's section files against the
  pinned parent before cutting a site on an older pin; grain-wordpress's
  pricing recipe hands its row back to a 5.x parent's own section.
- **A 5.x parent ignores `salt-overrides.json`** (it does not read it); after
  the update to 6.x the flag listed the child's `logic` entry at once.
- **Downgrading to stage the proof used no API requests** (§A tag zip); the
  parent was on v5.0.0 for 27 s.

## Data-safety notes

- Parent releases in this line NEVER run destructive DB migrations; ACF
  values are keyed by field names whose stability is CI-enforced (FLEET07),
  so rolling the parent back cannot orphan content created under the newer
  tag unless that tag introduced NEW fields (their values simply go dormant
  and reappear on roll-forward).
- Options values (brand config etc.) are untouched by theme file swaps.

## Updates without a token (SEC03)

A site holds **no credential** to update the parent. The repository is public,
and Git Updater reads it unauthenticated. This is the handoff rule (SC-005): a
site we stop maintaining keeps working on its installed version, with nothing
to expire, rotate or revoke.

- **Why not a token.** A per-site token is a credential someone must issue,
  rotate and revoke, and a site nobody maintains any more cannot do that.
  Git Updater's own authenticated requests are also tied to its paid licence:
  once the 14-day trial ends it deletes stored access tokens every month
  unless licensed (`GU_Upgrade::flush_tokens()`). Unauthenticated reads of a
  public repo need neither a licence nor a credential.
- **Distribution.** A release is the repository's tag zipball (Git Updater
  fetches `api.github.com/repos/lightlysaltedhq/salt-wordpress/zipball/<tag>`).
  The tag carries `assets/dist` committed and the runtime libraries vendored
  (FLEET08), so the zipball installs as it stands: no build step on the site.
  We do not use release assets: Git Updater only reads them when the theme
  declares a `Release Asset` header, which also makes it fail the update if a
  release has no uploaded asset, and it adds a call to the releases endpoint.
- **Site setup.** Install Git Updater, put the theme in
  `wp-content/themes/salt-wordpress`, and add nothing to `wp-config.php`. Leave
  the Git Updater GitHub token field empty and do not click "Connect GitHub".
- **Legacy token.** A site set up before this rule may still have
  `SALT_UPDATER_TOKEN` in `wp-config.php`. The theme no longer reads it, so it
  does nothing. Delete the line, then revoke that token in GitHub → Settings →
  Developer settings so no live credential is left behind.
- **The 60-an-hour limit.** GitHub lets an unauthenticated client make 60 API
  requests an hour **per IP address**, shared by everything on that address.
  On shared hosting other sites' updaters and plugins draw on the same 60.
  One Git Updater refresh of this theme takes about 8 requests (file
  header, repo contents, assets, readme, changelog, tags, branches, repo
  metadata) and is cached for 12 hours, so one site normally uses far under 60.
  Clearing its cache and taking an update (§E) costs more: 17 requests each
  time it was measured on the canary (27/11/2026 and 01/12/2026), so check
  `core.remaining` first and allow at least 20.
  The tag zipball download is a redirect to `codeload.github.com`; in testing
  it did not count against the limit, but GitHub does not promise that.
- **When the limit is hit.** GitHub answers 403 or 429 with
  `x-ratelimit-remaining: 0` and a reset time. Git Updater (v14.5.0.10) gets
  no refresh token, so it stops asking for that theme for 5 minutes, leaves
  the refresh incomplete, and tries again within the hour. The site keeps
  running on its installed version, and wp-admin shows no update, or Git
  Updater's own error notice, until the limit resets. Nothing is lost and
  nothing needs a token. To confirm from the server:
  `curl -s https://api.github.com/rate_limit` (this call is free) shows
  `core.remaining` and the `core.reset` time in epoch seconds. If the shared
  address stays exhausted, wait for the reset, or install the release with the
  tag zip install in §A, which uses none of the limit.

## Rehearsal

"Rollback rehearsed on canary" is a named line on the release checklist:
before promoting any release beyond the canary, perform step A (and step B
once per quarter) on the canary site and record the time taken.

### Rehearsal record

| Date | Release | Path | Back to prior tag | Forward again | Token on site | Result |
| --- | --- | --- | --- | --- | --- | --- |
| 26/11/2026 | v6.0.0 → v5.0.0 → v6.0.0 | B: public tag zip over SSH | 2 s | 1 s (snapshot restore) | none | Site and wp-login 200 throughout; no PHP warning or fatal; restored folder identical to the snapshot |
| 26/11/2026 | v6.0.0 → v5.0.0 → v6.0.0 | Git Updater `install-git`, tag `v5.0.0` then `v6.0.0` (no longer a rollback path) | 6 s | 6 s | none | As above, but used 24 of the server's 60 API requests (16 for the first install) |
| 26/11/2026 | v6.0.0 → v5.0.0 → v6.0.0 | A: `wp theme install <tag zip> --force` | 3 s | 4 s | none | Site and wp-login 200 throughout; no PHP warning or fatal; folder renamed to `salt-wordpress` by WP-CLI; final folder identical to the snapshot; API requests left 36 before and 36 after both installs |
| 01/12/2026 | v6.0.1 → v5.0.0 → v6.0.1, child cut from grain-wordpress active | Back: A (tag zip); forward: §E, Git Updater `wp theme update` | 5 s | 12 s (cache clear to updated) | none | Front page, search, archive, post, login, REST and feed 200 and not-found 404 on both versions; no PHP warning or fatal; 442 files identical to the v6.0.1 tag; API requests left 58 before, 41 after; automated sign-off (axe, one h1, layout, links) clean with the child active; site returned to its starting state |
| 12/12/2026 | v6.1.0 → v6.0.1 → v6.1.0 | A: `wp theme install <tag zip> --force`, then `wp cache flush` and `wp breeze purge --cache=all` | 4.8 s | 4.4 s | none | Home, a page and wp-login 200 at each step; no PHP warning or fatal; folder owned by the application user throughout; final folder identical to the snapshot and to the v6.1.0 tag (446 files); API requests left 51 before and 51 after |

Found during that rehearsal, on a shared host:

- **The 60-an-hour limit is per server address, shared with every site on it.** Before the rehearsal the canary's server had 0 of 60 requests left. One Git Updater install of a tag used 16 requests, and the reinstall used 8. The tag zip install (§A) used none, measured before and after, so it is the rollback path.
- **WP-CLI's `wp theme install-git` will not overwrite an existing folder** ("Destination folder already exists"). `wp theme install <zip> --force` does, and renames the GitHub archive's folder to `salt-wordpress`.
- **Install the parent as the user PHP runs as.** On Cloudways that is the application user, not the server's master user. A parent folder copied in over SSH as another user with `755` permissions cannot be replaced by Git Updater from WP Admin, so the next update fails. Check with `stat -c %U wp-content/themes/salt-wordpress` against the owner of `wp-content/cache` or `wp-content/uploads`.
