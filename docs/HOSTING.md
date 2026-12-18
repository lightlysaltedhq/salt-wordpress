# Hosting requirements for section editing

For Salt 6.0.0, configure the PHP runtime serving WordPress admin (not just CLI):

| Setting | Requirement |
|---|---|
| `max_input_vars` | **At least 20000**. Larger pages or additional plugin fields may need more. PHP's default of 1000 is not sufficient for long section pages. |
| `max_execution_time` | Allow enough time for the largest page's save. Start with **120 seconds or more**, and check the PHP, web-server and proxy timeouts together. The real-ACF fixture page has taken 20–40 seconds locally, exceeding a 30-second limit. |

Ask the host to apply these settings and verify their effective values for web requests.
Salt cannot raise `max_input_vars` at runtime. Test the largest representative page on
staging after changing the limits. The harness uses 20000 inputs and a 600-second time
allowance for its full run; that allowance is not a production performance guarantee.

## What happens if a form is cut short

Salt puts a final hidden completion marker after the classic post editor's fields,
associated with its form through HTML's `form` attribute. Browsers submit successful
controls in document order, including this marker. If PHP discards the end of a form
because it exceeds `max_input_vars`, the marker is missing. Salt refuses the request
with HTTP 400 **before WordPress saves the post, revisions or ACF metadata**. The editor
sees “Salt stopped this save because the editor form was incomplete”, instructions for
the host and a Back link. The protection itself does not need JavaScript or ACF's AJAX
validation and applies to drafts as well as publishing and updating.

Go back to retain the unsaved form, ask the host to raise the limit, then retry. Do not
refresh the error page or close the original editor while relying on unsaved changes.
If the limit is already sufficient, check that the editor finished loading. An editor
opened before the theme update lacks the marker: reload it after preserving unsaved edits.

The guard covers full classic-editor post/page saves (`post.php`, `action=editpost`),
including collection editors. It deliberately refuses custom integrations posting that
action without the completion marker; they must send the complete rendered form or use
WordPress/ACF's PHP APIs instead. It does not cover options forms, custom front-end forms,
direct PHP/REST writes, raw SQL, or make saves transactional against execution timeouts.
Plugins must not move the marker ahead of editable fields or append editable controls
after it. Keep the hosting limits high enough even with the guard installed.

## Existing v5.0.0 sites

The `v5.0.0` source registers the same ACF `sections` flexible-content container on
pages, with no input-completeness guard or `max_input_vars` check. Those sites are
exposed to the same PHP/ACF truncation mechanism when an editor submits more variables
than the host allows. The threshold depends on the layouts and plugins in use; the
6.0.0 fixture count is not a measured v5.0.0 threshold. No live site was inspected.
Until a protected release is installed, have the host raise the limit before re-saving
long pages, and keep a recoverable database backup. Raising the limit does not restore
rows already lost.

The disposable reproduction and negative control are documented in
[the real-ACF harness](../tests/real-acf/README.md).

# Behind a page cache

Salt sends a Content Security Policy (CSP) with every front-end page. A full-page cache
(a caching plugin, Varnish or a CDN) stores that header with the page and serves both to
every visitor until the entry expires, so the policy must hold nothing unique to one
response.

Salt sends the shared directives in the HTTP header, even for HEAD requests. The page's
`<meta http-equiv="Content-Security-Policy">` immediately after `<meta charset>` carries the
full policy except `frame-ancestors`, `report-uri` and `sandbox`, which need a header.
The neighbouring referrer meta also survives a cache that stores HTML alone.

Only the meta governs scripts and styles. Salt replaces its request nonce with SHA-256
hashes of the inline elements it stamped. Copying the nonce from a cached page grants
nothing. Browsers enforce policies independently: leaving `default-src 'self'` in the
header would still block inline code authorised by the meta, so that fallback also lives
in the page. Header-only scanners cannot assess script or style enforcement. Keep the
other directives added by `salt_csp_policy` identical across pages. A header-only reporting
endpoint cannot receive reports of violations of the meta policy.

| Cache | Keeps PHP's headers | What a hit carries |
|---|---|---|
| Varnish (Cloudways), WP Super Cache with "Cache HTTP headers" | Yes | Shared header, page-specific meta and Salt's other security headers |
| nginx `fastcgi_cache`, LiteSpeed, Cloudflare APO and CDNs, the Kinsta, WP Engine and SiteGround caches | Yes, as far as known (not checked) | As above |
| Breeze's own page cache, WP Rocket, W3 Total Cache disk-enhanced, WP Super Cache static | No | The meta policy and the referrer policy. No `frame-ancestors`, so another site may frame the page, and no `X-Content-Type-Options` or `Permissions-Policy` unless the cache replays them (Breeze replays its list: below) |
| Any of these with inline JavaScript or CSS minification, combining or delayed JavaScript | — | **Known gap.** The plugin changes inline code after Salt hashed it, so the meta refuses Salt's own inline scripts and styles. Turn those options off |
| WordPress template buffer off | — | Nonce meta at the start of `wp_head`. Never cache these pages |
| Buffered child template missing a charset before the body | — | Salt logs the problem and falls back to the full hash header. Bypass page caching until the template is fixed |

Check these four things on a cached site:

- Confirm a miss and a hit using the serving layer's cache status or logs. Compare two
  different pages with GET and HEAD. No normal CSP header should contain a nonce or hash.
  Inspect the HTML and browser console too: the meta must enforce the page's hashes and
  Salt's scripts and styles must run. Purge old HTML and stored headers together on update.
- Nothing rewrites inline scripts or styles after WordPress. Inline JavaScript or CSS
  minification, combining or deferral in a cache or optimisation plugin changes the text
  after Salt hashed it, so the browser refuses Salt's own code. Turn those options off;
  minifying files is fine.
- WordPress's template output buffer stays on so Salt can hash the finished page's inline
  code and insert the meta policy. If a plugin turns it off
  (`wp_should_output_buffer_template_for_enhancement`), exclude those pages from caches.
  Keep `wp_head()` before any executable markup in child headers: a meta policy cannot
  protect content that precedes it. Do not omit the hook. Put charset first in the head.
- Plugins' inline scripts stay refused unless Salt stamps them, as it does for the WP
  Consent API's settings, WordPress's speculation rules and Breeze's link-prefetch
  settings (below). A stamped script's hash joins the policy, so it keeps working in
  cached copies.

If a `salt_csp_policy` filter adds `'unsafe-inline'` to `script-src`, `script-src-elem`,
`style-src` or `style-src-elem`, Salt keeps it but logs a warning naming the directive, once
per request, because with no nonce in the page's policy it allows every inline script or
style on pages where Salt printed none of that kind.

# Object caches and host proxies

Redis or Object Cache Pro stores data, not the final HTTP response. Keep a separate key
namespace per installation. Invalidate stale settings through WordPress when changing
policy or integrations. Do not cache rendered nonce-bearing fragments. Flushing objects
does not clear Breeze, Varnish or a CDN. Purge each page cache from origin outwards and
verify both the origin and the public response. Bypass page caching for signed-in users,
private responses and unbuffered templates. Keep HTTP and HTTPS entries separate.

# Strict Transport Security (HSTS)

Off by default. Choose **one** owner per hostname. Only enable after HTTPS, redirects
and certificate renewal are reliable. Start with `max-age=300` and increase only after
checking the site. Neither subdomains nor preload are opted in. Keep HTTPS working for
at least the last advertised lifetime, even after rolling back the theme.

- If Cloudflare or another edge can answer without PHP, set HSTS there on HTTPS only,
  including cached responses, redirects, errors and static assets. Do not append a second
  copy at the origin. Require a validated HTTPS origin and prevent direct bypass.
- On Cloudways, do not rely on Apache `.htaccess` headers surviving nginx and Varnish.
  If the host controls the final response, ask it to apply the same HTTPS-only rule.
  Otherwise, for WordPress responses that reach PHP, use the early include below.
  Varnish must retain it on HTTPS hits. A static cache that bypasses PHP and discards
  headers needs an edge rule or must be disabled.

For the early include, copy the release's `inc/hsts.php` to `salt-hsts.php` beside
`wp-config.php` under the same deployment controls. Keep it independent of the theme
directory so updating or rolling back the parent cannot break boot. After defining
`ABSPATH` and **before** loading `wp-settings.php`, add:

```php
define( 'SALT_HSTS_MAX_AGE', 300 );
require_once __DIR__ . '/salt-hsts.php';
```

This runs before Breeze's `advanced-cache.php`, unlike a theme or mu-plugin. Confirm the
server sets `HTTPS` to `on` or `1` only for genuine HTTPS. A TLS-terminating proxy must
normalise this at a trusted boundary; never trust a visitor's `X-Forwarded-Proto` directly.
Use an edge rule instead if the scheme is uncertain. With the constant set, Salt excludes
HSTS from Breeze's site-wide capture. Recapture and purge as below even if no CSP was
stored. Check that the saved list no longer includes `strict-transport-security`.

Use GET on a miss and a confirmed hit, over each scheme without following redirects.
Expect exactly one `Strict-Transport-Security: max-age=300` on HTTPS and none on HTTP.
Check both Breeze and Varnish, then the public edge. To withdraw, send `max-age=0`
over HTTPS, recapture, purge and verify again. Keep serving zero for the previous lifetime
before removing the configuration. Removing a header alone does not clear browser state.

# A host plugin's inline scripts

Some hosts install a plugin on every site, and some of those plugins print inline scripts.
Salt's CSP refuses any inline script it did not stamp, so the plugin's feature quietly stops
working and the browser logs a CSP error on every page.

Salt's rule (decided December 2026): Salt stamps a host plugin's inline script by default
only when all three hold. The host installs the plugin on every site, WordPress prints the
script through its script API (so Salt can match it by its id as it prints), and the script's
text comes only from the site's settings, never from a visitor. Salt then allows that one
script by its id and nothing else from the plugin. Any other inline script is the site's
call: turn the plugin's feature off, allow the script in the child theme as shown below, or
adjust the policy through the `salt_csp_policy` filter.

## Worked case: Breeze on Cloudways

Cloudways installs Breeze on every site, and Breeze's **Preload Links** option is on by
default. It prints its settings as `<script id="breeze-prefetch-js-extra">`, which Salt
stamps, so Breeze's prefetch on hover works with no setup.

Without the stamp, the browser refuses that script on every page and logs a CSP error.
Breeze's settings are then undefined, and every hover over a link throws a JavaScript error.
If a page shows that error, check the site runs a Salt release that stamps the script, and
that a newer Breeze still prints it under that id.

To run one script fewer, turn off **Breeze > Preload > Preload Links**. WordPress's own
link prefetch, which Salt allows, still runs and starts when a link is pressed rather than
hovered. Breeze's inline JavaScript and CSS minify and combine options must stay off, as
described above.

Breeze's own page cache keeps the HTML but not the page's headers. On each page it serves
from that cache, Breeze sends one site-wide list of security headers instead. It captures
that list from the home page when an administrator logs in, Breeze's settings are saved or
imported, the permalinks are saved, and at a few other moments. Salt keeps CSP off this
list even though the normal header can now be shared: a child missing the charset tag
still needs a page-specific fallback. Pages Breeze serves carry the other headers from
that list, and their CSP comes from the page's own meta policy, which is that page's. They
have no `frame-ancestors`, which a meta policy cannot carry. To keep every header on every
page, turn off **Breeze > Basic Options > Cache System** and keep Cloudways' Varnish on,
since Varnish stores each page's headers with it.

### A Breeze list captured before 6.2.0

Salt's filter acts only when Breeze next captures its list. A site whose list was captured
before it ran 6.2.0 may already hold a `content-security-policy`, which Breeze keeps
replaying after the update. That old policy and the page's meta policy are both enforced,
so the old one refuses the page's inline scripts and styles. Breeze also stores the list
inside each cached page, so the cache has to go as well. After updating a Breeze site,
over SSH from the WordPress root, with no browser login:

1. Read the stored list:
   `grep -il 'content-security-policy' wp-content/breeze-config/*.php`. No file listed
   means no CSP match only if the files exist and are readable. Skip recapture only
   when the list is clean and the HSTS configuration has not changed. Still purge.
2. Capture the list again, with Salt's filter now in place:
   `wp eval 'Breeze_ConfigCache::write_config_cache();'`.
3. Clear Breeze's cache, which also clears Varnish: `wp breeze purge --cache=all`.
4. Run step 1 again, which must list no file. Verify a miss and a hit using the cache
   status or logs. Compare GET and HEAD on two different pages. Any CSP header must
   contain neither nonces nor hashes. Check the hash policy in each page's HTML too.

docs/RUNBOOK-ROLLBACK.md has the same check as a step after every parent update.

## Allowing another plugin's script in a child theme

When a plugin prints an inline script through WordPress (`wp_add_inline_script()` or
`wp_localize_script()`), the child theme can stamp that one script by its id:

```php
add_filter(
	'wp_inline_script_attributes',
	static function ( array $attributes ): array {
		if ( 'example-plugin-js-extra' === ( $attributes['id'] ?? '' ) ) {
			$attributes['nonce'] = salt_csp_nonce();
		}
		return $attributes;
	}
);
```

Match one exact id, never a pattern, and only for a script whose text comes from the site's
settings. Salt adds the stamped script's hash to the page's policy, so it also works in
cached copies. A script the plugin echoes itself, outside WordPress's script API, cannot be
stamped this way. Turn that feature off, or ask the plugin's authors to print it through
WordPress.
