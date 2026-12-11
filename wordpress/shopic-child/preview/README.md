# Storefront preview (shopic-child/preview/)

In-progress Novel Solar storefront styling, served to opted-in staff only.
Every other visitor gets the live site exactly as it is today.

## Why this shape, and not a second theme

A `shopic-novel` child theme was the original plan. Reading the live theme
killed it:

- `shopic-child/functions.php` carries real work — the Jumia checkout button,
  the Elementor/Yoast H1 fixes, the image-alt fallback, the LCP tweaks for the
  logo and product hero, the guest admin-bar guard. A second theme starts
  without any of it, so the preview would differ from the live site in ways
  that have nothing to do with the redesign.
- Theme mods are stored per stylesheet (`theme_mods_shopic-child`), so a
  second theme also starts with no customizer logo and none of shopic's own
  options.

Gating inside the one child theme keeps all of that. The preview differs from
live by exactly the files in this folder, which is the comparison you want.

## Install

Upload this folder to `wp-content/themes/shopic-child/preview/`, then add one
line to the end of `shopic-child/functions.php`:

```php
require_once __DIR__ . '/preview/preview.php';
```

That line is the whole switch. Delete it and the folder does nothing.

## Use

- Turn on:  append `?novel_preview=1` to any front-end URL
- Turn off: append `?novel_preview=0`, or click "turn off" on the badge

While it is on, a badge sits bottom-left on every page so you cannot forget.

## Who can see it

A logged-in user with `edit_pages` who has explicitly turned it on. The
capability is the boundary, not the cookie. Verified against the real accounts
on 2026-12-09:

| account            | role                       | can preview |
|--------------------|----------------------------|-------------|
| admin_novelsolar   | administrator              | yes         |
| novel_sales        | editor                     | yes         |
| newuser            | editor, stock_update       | yes         |
| Ecommerce Orders   | order_fulfilment           | no          |
| NovelSolar_Agent   | novelsolar_agent           | yes*        |
| (logged out)       | —                          | no          |

\* The agent role does hold `edit_pages`, so it passes the capability check —
but it cannot hold a front-end session at all, because novelsolar-agent blocks
both the login form and the password reset for that account. It is API-only.

Logged-out visitors cannot turn it on — verified live: `?novel_preview=1` as a
guest sets no cookie, enqueues no stylesheet and renders no badge. The public
LiteSpeed cache is built from logged-out requests, so preview HTML can never
reach a customer.

## Caching

This site runs LiteSpeed with `cache-priv = 1`, so logged-in users are cached
privately, per user. `preview.php` sets `DONOTCACHEPAGE`, fires
`litespeed_control_set_nocache` and sends `nocache_headers()` on every preview
response — without that, a CSS edit looks like it did nothing because you are
being served your own stale copy.

## Adding work

- **CSS** goes in `style.css`, every rule scoped to `.novel-preview`.
- **PHP** goes in its own file beside `preview.php`, required from it, and
  every filter must no-op unless `nsp_preview_active()`. `stock.php` is the
  pattern: it rewords the availability line and nothing else changes for a
  customer until this folder goes live.
- **WooCommerce templates** go in `woocommerce/`, mirroring the plugin's own
  paths (e.g. `woocommerce/content-product.php`). A template that is not here
  falls through to the normal theme/plugin lookup, which is what keeps this
  incremental — override one template at a time.

## Partner pages

`partners.php`, `partner-page.php`, `partner-data.php` and `partner.css`
rebuild the six brand intro pages — `/powerchina/`, `/hithium/`, `/itel/`,
`/livoltek/`, `/yinergy/`, `/haisic/` — in the layout the Nuxt storefront used
for its partner pages.

These are a whole page template rather than a restyle, so they work by
`template_include` instead of CSS: in preview the page's Elementor content is
not rendered at all. For a customer nothing changes — same Elementor page,
byte for byte.

A brand is one entry in `partner-data.php`, keyed by page slug. Every section
(`banner`, `hero`, `trusted`, `features`, `quote`, `lines`, `picks`,
`reasons`, `stats`, `video`, `range`, `voices`, `reviews`, `cta`) is optional
and is skipped when absent, so a short page is short rather than half empty.
The product row comes from the brand `product_tag` the Bitrix sync writes, so
new stock reaches it without an edit here.

Going live for these is step 4 below rather than a rewrite: move the four
files up into the theme, enqueue `partner.css` from `functions.php` on those
pages, and keep resolving the brand by slug.

## Going live

1. Move the CSS rules into `shopic-child/style.css`, dropping the
   `.novel-preview` prefix.
2. Move `preview/woocommerce/` up to `shopic-child/woocommerce/`.
3. Move the PHP out of `preview/*.php` into `functions.php`, dropping the
   `nsp_preview_active()` guard at the top of each filter.
3. Delete the `require_once` line and this folder.
