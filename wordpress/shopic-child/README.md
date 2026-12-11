# shopic-child — the live WordPress child theme

A mirror of what is running on the WordPress host at
`~/public_html/wp-content/themes/shopic-child/`. Pulled into the repo on
2026-12-09, verified byte-identical by md5 at the time.

Parent is **Shopic** (Pavothemes, commercial). Only the child theme is here.

## Nothing deploys this

There is no pipeline. A change lands by copying the file up over SSH to
`wp-content/themes/shopic-child/` on the WordPress host. **This repo is public,
so the host, user, port and key are not written down here** — they are in the
private working notes alongside it.

Lint any PHP on the server's own interpreter before and after, because a fatal
here white-screens the shop. Note the box's default CLI PHP is too old (a
bundled plugin fatals on it); use the alt-php 8.3 binary.

`wordpress/.gitattributes` pins LF under this folder, so a copy out of the
working tree is byte-identical to what git holds even on Windows.

## Deliberately not versioned

- `error_log` — a log, and it carries absolute server paths.
- `screenshot.jpg` — 165 KB, and it is the parent theme's artwork. This repo is
  public; the child theme works without it (WordPress shows a placeholder).

Both are in `.gitignore`.

## What is here

### `style.css`

The theme header plus the **Novel Solar colour scheme**, matched from the Nuxt
storefront. Written by Davies, December 2026.

```css
--primary:       #002888   /* the chrome blue the site actually wears */
--primary_hover: #1e3a8a   /* Tailwind's `primary` in the Nuxt build */
--secondary:     #ef4444
--text:          #64748b
```

These are **shopic's own variable names**, which is what makes them work —
shopic's components read `--primary`. Do not introduce a parallel `--novel-*`
set, or half the page restyles and the rest stays on the old blue.

### `functions.php`

Seven hooks, all load-bearing:

| Hook | What it does |
|---|---|
| `woocommerce_review_order_after_payment` | "Buy from Jumia" button on checkout |
| `elementor/widget/render_content` | site logo `H1` → `p`; breadcrumb `div` → `H1` on archives |
| `template_redirect` | output buffer fixing the single-post `H1` |
| `wp_get_attachment_image_attributes` ×2 | fallback `alt` text; LCP `fetchpriority` on the logo and product hero |
| `woocommerce_structured_data_breadcrumblist` | emptied — Woo's copy duplicates Yoast's |
| `show_admin_bar` | off for guests, priority 999 (guards against novelsolar-fulfilment) |

The last line loads `preview/preview.php` (see below).

### `page-calculator.php` and `inc/ns-calc-catalog.php`

Page template **"Solar Load Calculator"**, the WordPress port of the Nuxt
`/calculator`. ~1,140 lines, mostly client-side JS.

It hardcoded 21 WooCommerce post IDs as its ladder of recommended packages
until 2026-12-09, and three of them were dead by then. It now **reads the
catalogue**: `ns_calc_package_catalog()` finds published, in-stock bundles and
sizes each from its NAME, falling back to the `Components:` table in its
description; anything that yields neither is left out rather than guessed at.
`ns_calc_core_components()` does the same for the inverter-and-battery-only
suggestion, parsing size and system voltage out of product names.

So there are **no product ids in this file to go stale**, and deleting a
WooCommerce product no longer needs a grep here. The levers are publishing and
stock: an unpublished bundle drops out of the ladder by itself.

Both parsers only accept a product whose name states what it is. A bundle or
battery named loosely is skipped — a wrongly sized suggestion is worse than no
suggestion.

### `inc/ns-partners.php`, `inc/ns-partner-page.php`, `inc/ns-partner-data.php`, `assets/ns-partner.css`

The six brand intro pages — `/powerchina/`, `/hithium/`, `/itel/`,
`/livoltek/`, `/yinergy/`, `/haisic/` — rebuilt in the layout the Nuxt
storefront used, live since 2026-12-11.

**These pages are not Elementor any more.** Their Elementor content is still in
the database, untouched; `template_include` simply swaps this template in, so
removing the `require_once` in `functions.php` puts the old pages straight
back. Nothing else reverts.

The brand is resolved by page **slug** (not id — ids are database values, the
slug is the URL customers hold), so saving a page in Elementor cannot quietly
drop the redesign.

One brand is one entry in `ns-partner-data.php`, and all 14 sections (`banner`,
`hero`, `trusted`, `features`, `quote`, `lines`, `picks`, `reasons`, `stats`,
`video`, `range`, `voices`, `reviews`, `cta`) are optional — a section with no
content is not rendered, which is what lets a 4-section Haisic and an
11-section Itel share one template.

The product row is `[products tag="<brand>"]`, i.e. the brand tags the Bitrix
sync writes, so new stock reaches a partner page with no edit here.

Icons are inline SVG in `nspp_icon()` rather than an icon font: the Nuxt pages
used Material Symbols, which this site does not load, and a webfont for nine
glyphs is a render-blocking request.

To change copy, edit `ns-partner-data.php`. To add a brand, add an entry keyed
by its page slug — nothing else needs touching.

### `preview/`

The storefront preview gate — in-progress styling served only to staff who opt
in. See `preview/README.md`. Turn it on with `?novel_preview=1`.
