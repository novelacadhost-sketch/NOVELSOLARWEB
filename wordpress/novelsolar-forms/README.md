# NovelSolar Forms

The website's five forms (contact, quotation, partner registration, VIP list, Itel Energy). Saves every
submission in the database, emails staff, keeps uploaded files private. Replaces WPForms.

## Use
Put `[novelsolar_form id="contact"]` (or `quote`, `partner`, `vip`, `itel`) in an Elementor Shortcode widget.
Forms, fields, recipients and wording live in `includes/forms.php`.

## How it works
- Entries: table `{prefix}nsf_entries`. Admin screen "Form entries" (administrators only): list, view, delete, CSV export.
- Files: `wp-content/uploads/nsf-private/`, denied to the web by `.htaccess`; downloaded only through the admin screen.
- Mail: one email to the form's list, From the form's mailbox, Reply-To the sender. A mail failure never loses the entry; it is flagged in the list.
- Spam: hidden trap field, a server-signed token that must be 3 seconds to 24 hours old, per-address rate limit. No nonce, so cached pages work.
- The token request must never be cached (LiteSpeed ignores `no-store`; the plugin sends its own header and the script adds `&_=`).

## Testing
`php tests/validator-test.php` (163 checks, no WordPress needed).
To redirect notifications while testing: `wp option update nsf_recipient_override you@novelsolar.com`, then `wp option delete nsf_recipient_override`.

## Import from WPForms
`wp nsf import-wpforms --dry-run`, then without `--dry-run`. Idempotent. Copies files, does not touch WPForms' own data.

## Install
Upload the folder (not `tests/`) to `wp-content/plugins/`, activate. Zip with forward-slash entries.
