# Move to Redirect Bridge (`moveredirect`)

A lightweight DokuWiki action plugin that listens to the [Move plugin](https://www.dokuwiki.org/plugin:move)'s `PLUGIN_MOVE_PAGE_RENAME` (`AFTER`) event and automatically updates the [Redirect plugin](https://www.dokuwiki.org/plugin:redirect)'s `conf/redirect.conf` file using `helper_plugin_redirect`.

Neither the Move plugin nor the Redirect plugin needs to be modified.

## Requirements

- DokuWiki (compatible with modern namespaced `dokuwiki\Extension` APIs)
- [Move plugin](https://www.dokuwiki.org/plugin:move)
- [Redirect plugin](https://www.dokuwiki.org/plugin:redirect)
- Web server write permission to `conf/redirect.conf`

## Installation

1. Extract this archive so the files live at `lib/plugins/moveredirect/`.
2. Verify that `conf/redirect.conf` is writable by your web server user.
3. Optionally review the settings under **Admin -> Configuration Settings -> Moveredirect**.

## Behavior

- **Automatic redirect creation:** Every page moved via the Move plugin (single rename or tree move) adds `<old_id> <new_id>` to `conf/redirect.conf`.
- **Chain flattening (on by default):** If `page:a` already redirects to `page:b`, and `page:b` is moved to `page:c`, the rule is rewritten to `page:a -> page:c` (preserving any `#section` anchor). External `http://` / `https://` targets are left untouched.
- **Loop prevention (on by default):** If `page:a` redirects to `page:b`, and `page:b` is later moved back to `page:a`, the old `page:a -> page:b` rule is removed so the destination page stays reachable.
- **Preserves formatting:** Blank lines, `#` comment lines, and inline `#` comments are kept intact.
- **Zero hard coupling:** If either `move` or `redirect` is uninstalled or disabled, this plugin becomes a harmless no-op.

## Configuration

| Setting | Default | Description |
| --- | --- | --- |
| `enabled` | On | Master toggle for recording page moves in `redirect.conf` |
| `flatten_chains` | On | Rewrite existing rules pointing to the old ID to point directly to the new ID |
| `prevent_loops` | On | Remove existing rules whose source matches the newly moved destination ID |

## License

GPL 2.0 (matching DokuWiki and both companion plugins)
