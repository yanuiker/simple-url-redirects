# Simple URL Redirects

Small WordPress plugin: manage redirects under **Tools → Redirects** (*Werkzeuge → Weiterleitungen*).

- Redirect a path on the site (e.g. `/katalog`) to any URL (absolute or site-relative like `/kontakt/`) **or to a file from the media library**.
- Media targets are stored by attachment ID, so the redirect follows the file if it is replaced (e.g. with Enable Media Replace).
- 302 (default), 301 or 307; enable/disable per redirect; hit counter with last hit.
- Matching ignores case, trailing slash and query string. Works in subdirectory installs.
- Runs early on `template_redirect` (priority -10), so manual redirects win over other redirect code. Only requests WordPress handles can be redirected: real files on disk (e.g. `/wp-content/uploads/…`) are served directly by the web server.
- No dependencies, no custom tables: data lives in the option `sur_redirects` (removed when the plugin is deleted).
- English source strings, German translation included (`de_DE`, `de_CH`; `.l10n.php` files, WordPress 6.5+).
- `Update URI: false` prevents WordPress.org from offering a same-named plugin as an "update".

## Install

Copy the folder to `wp-content/plugins/simple-url-redirects/` (or upload a zip of it under Plugins → Add New) and activate.

Requires WordPress 6.5+, PHP 7.4+.
