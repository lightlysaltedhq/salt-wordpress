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

While WordPress builds a page, Salt stamps its own inline scripts and styles with a nonce
that is new for that request. When the page is complete, Salt sends the CSP again with the
nonce replaced by the SHA-256 hashes of exactly those elements. The policy a cache stores
therefore allows only the inline code Salt printed for that page, and every render of the
page sends the same policy. The nonce attributes left in the HTML allow nothing, so a nonce
copied from a cached page cannot run an injected script.

Salt needs no cache setting, but check these four things on a cached site:

- The cache stores the `Content-Security-Policy` header with the page. A cache that keeps
  only the HTML serves its hits with no Salt CSP. Fetch a page twice and compare the
  headers of the miss and the hit.
- Nothing rewrites inline scripts or styles after WordPress. Inline JavaScript or CSS
  minification, combining or deferral in a cache or optimisation plugin changes the text
  after Salt hashed it, so the browser refuses Salt's own code. Turn those options off;
  minifying files is fine.
- WordPress's template output buffer stays on, since Salt sends the hashed policy through
  it. If a plugin turns it off (`wp_should_output_buffer_template_for_enhancement`), Salt
  keeps the per-request nonce policy, which a cache would share between visitors, so
  exclude those pages from the cache.
- Plugins' inline scripts stay refused unless Salt stamps them, as it does for the WP
  Consent API's settings, WordPress's speculation rules and Breeze's link-prefetch
  settings (below). A stamped script's hash joins the policy, so it keeps working in
  cached copies.

If a `salt_csp_policy` filter adds `'unsafe-inline'` to `script-src`, `script-src-elem`,
`style-src` or `style-src-elem`, Salt keeps it but logs a warning naming the directive, once
per request, because with no nonce in the page's policy it allows every inline script or
style on pages where Salt printed none of that kind.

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
imported, the permalinks are saved, and at a few other moments. Salt's CSP differs from page
to page, so Salt keeps it off that list: the home page's policy would refuse the inline code
of other pages. Pages Breeze serves from its own cache therefore carry the other security
headers but no CSP. That is a gap, not a fix; Salt's own policy returns on those pages with
6.2.0. Meanwhile, to keep every header on every page, turn off **Breeze > Basic Options >
Cache System** and keep Cloudways' Varnish on, since Varnish stores each page's headers with
it.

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
