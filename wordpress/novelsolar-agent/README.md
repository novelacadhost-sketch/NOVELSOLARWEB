# NovelSolar Agent Account

A scoped WordPress role for an AI assistant connecting over the REST API or
MCP. It exists so that access can be given without handing over an
administrator account.

## What the role can and cannot do

**Can:** edit and publish pages and posts, upload media, edit products, read
everything.

**Cannot:** publish or delete products, delete anything at all, change any
setting, reach WooCommerce settings or Analytics, install or edit plugins or
themes, edit files, see or change users — or sign in.

Product *visibility* stays the shop owner's, which is the same rule
`novelsolar-bitrix-sync` has followed since it was written.

## The account cannot be signed in to

An Application Password authenticates REST and XML-RPC **only**; it cannot open
wp-admin and cannot be used at the login form. But that on its own leaves the
account's **email address** as a way in — whoever can read that mailbox could
reset the password and then log in through the browser as a user that can edit
every page on the site.

So both halves of that path are closed. `nsag_block_interactive_login()` refuses
the login unless the request is one an Application Password could arrive on, and
`nsag_block_password_reset()` refuses the reset itself. An administrator who
also holds the role is exempt from both, so a misassignment cannot lock you out.

"A request an Application Password could arrive on" is checked three ways —
`REST_REQUEST`, `XMLRPC_REQUEST`, or HTTP Basic credentials being present — and
any one is enough. Application passwords are validated on `determine_current_user`
in some paths and through the `authenticate` filter in others, and `REST_REQUEST`
is not reliably defined by the time either runs, so the Basic credentials are
the signal that always holds. A wp-login.php form POST matches none of the three.

## Why the capability list is the rest of the boundary

Unlike `novelsolar-fulfilment` there is no admin-page allowlist here, because
the account never reaches wp-admin at all. What it can do is exactly what its
capabilities allow.

There is still a second layer. `nsag_filter_caps()` denies the dangerous
capabilities at runtime even if something writes them into the role in the
database — a user-role plugin, or an admin resolving a "permission denied" with
a broad grant.

The role is **not** removed on deactivation. A user's role assignment lives in
their own user meta, so if an admin edited that user while the plugin was off,
the assignment would be replaced and lost for good.

## Installing

1. Upload the zip via **Plugins → Add New → Upload Plugin**, activate.
2. **Users → Add New**: create a user with role **NovelSolar Agent**. Give it an
   email you alone control — `folorunsod+wpagent@novelsolar.com` works, and is
   not a mailbox someone could create later.
3. Edit that user → **Application Passwords** → add one → copy it once.

To revoke, delete that Application Password. Access stops immediately, and
nothing else about the site changes.

## What edits actually stick

The Bitrix sync rewrites `post_title`, price, description, short description
and stock on every run, and its change detection hashes the *Bitrix* data — so a
WooCommerce-side edit to those fields survives until that product next changes
in Bitrix, then silently reverts. Fix product content in Bitrix, not here.

Yoast SEO meta is never touched by the sync (verified by grep: no reference to
Yoast or any SEO meta key anywhere in that plugin), so SEO edits are permanent.
Pages and Elementor layouts are not touched either.

## Notes

- Wordfence can disable Application Passwords. If one cannot be created, check
  Wordfence → Login Security first.
- Verified by test rather than by hand: 47 tests over the real capability list,
  the real runtime filter and the real login and reset blocks — forbidden
  capabilities stripped, every `delete_*` stripped, form login refused while
  Basic auth and REST pass, reset refused, admins and other roles untouched.
  `php -l` clean, no syntax newer than the PHP 7.4 floor.
