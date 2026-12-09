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

### `page-calculator.php`

Page template **"Solar Load Calculator"**, the WordPress port of the Nuxt
`/calculator`. ~1,140 lines, mostly client-side JS.

**It hardcodes 21 WooCommerce post IDs** as a ladder of recommended packages
(`$candidate_specs`, watts → kWh → product). The guard is correct — a product
that is missing, not published or out of stock is skipped — so a dead id
degrades the ladder rather than breaking the page.

As of 2026-12-09, **18 of the 21 resolve and 3 are dead**, all three at the
bottom of the ladder:

| ID | Product | State |
|---|---|---|
| 9957 | Itel Power Go Smart AIO Portable Power Station | in trash (not ours) |
| 9048 | Hthium 1kWh Solar Generator | deleted 2026-12-08 in the draft clean-up |
| 9449 | Itel 500W/1000Wh Power Tank | deleted 2026-12-08 in the draft clean-up |

All three were drafts or trashed, so the guard was already skipping them and no
customer-visible behaviour changed when they went. But the effect stands: the
300 W and two 500 W tiers are gone, so the smallest load a visitor can enter now
recommends the **1.1 kVA Complete Solar System** (`8595`, 900 W / 2.4 kWh), which
is over-specified for a few bulbs and a fan.

**Fixing it is a product decision, not a code one** — someone has to say which
current SKU serves sub-500 W. Until then the ladder simply starts higher.

Any future deletion of WooCommerce products should check this file first:

```
grep -oE "'id'[[:space:]]*=>[[:space:]]*[0-9]+" page-calculator.php
```

### `preview/`

The storefront preview gate — in-progress styling served only to staff who opt
in. See `preview/README.md`. Turn it on with `?novel_preview=1`.
