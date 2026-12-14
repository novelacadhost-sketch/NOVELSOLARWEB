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
  every filter must no-op unless `nsp_preview_active()` — `shop.php` is the
  pattern. A slice that proves out moves the other way: the stock wording
  started here as `stock.php` and went live on 2026-12-14 as
  `inc/ns-stock-wording.php`, losing its guards and its `nsp_` prefix, with
  the matching CSS copied into the theme's own `style.css`.
- **WooCommerce templates** go in `woocommerce/`, mirroring the plugin's own
  paths (e.g. `woocommerce/content-product.php`). A template that is not here
  falls through to the normal theme/plugin lookup, which is what keeps this
  incremental — override one template at a time.

## The header

279px of chrome before a single word of the page — a grey tagline strip, a
logo row, a grey menu band and a 20px empty spacer — against Nuxt's one
white 80px bar. It is now **81px**, sticky, with the menu inline beside the
logo, and the page starts 199px higher.

The header is an **Elementor template**, so it is site content shared by
every visitor: editing it could not be put behind the preview cookie, and
would be live for everyone the moment it was saved. The collapse is done in
CSS instead, which the gate can hold. `display: contents` drops the boxes of
the sections, containers, columns and widget wraps, which promotes the
widgets themselves — logo, menu, search, wishlist, cart, account — into one
flex row. **No markup moves**, so the cart drawer, the search and the mobile
menu all keep working on the classes they were bound to.

**There are two header templates, and they are not variations of each
other.** 6289 is the header everywhere except the home page; **6319, the
home one, bundles the hero banner into the header itself**. Flattening that
put the Christmas banner inside the bar and made the header 765px tall, so
the whole treatment is scoped to `.elementor-6289`. A home header of this
shape is a rebuild of 6319, not a selector. If the header is ever rebuilt,
that id changes with it.

Three tiers, and the 1280 floor is measured rather than chosen — the menu's
six items need 550px, and below about 1240 the bar cannot give them that
without dropping the search or the wishlist:

| width | header | what happens |
| --- | --- | --- |
| 1280+ | 81px | one row |
| 1025–1279 | 184px | rows stay stacked, chrome goes |
| below 1025 | 157px | untouched; it is already one row |

Four faults found by measuring, each of which rendered *something*:

- Elementor gives every widget `width: 100%`, right in a stacked row and
  wrong in a flex line: the groups each claimed the full 1200px and flex
  shrink squeezed the menu — the only shrinkable item — to zero.
- Hiding the grey strip took the account link with it, because that link
  lives in the strip. Above 1280 the strip is flattened into the bar
  instead, so the link rides along.
- `.cart-content` is not the cart's label but its wrapper, so hiding it hid
  the cart. The price is hidden instead; the icon and count stay.
- The spacer's `display: none` lost to the flattening rule, which is more
  specific — it was promoted into the bar rather than hidden, and its inner
  box took 409px out of the menu's share. It now carries an extra class to
  tie the specificity, where the later rule wins.

The right-hand labels are dropped on purpose: the bar is a width budget, and
every label kept there is a menu item pushed onto a second row. The account
shows an icon rather than the customer's name, which also stops the bar
changing width from one visitor to the next.

## The thank-you page

The last screen of a purchase, and the one a customer screenshots. Nuxt's
(`bae29ab^: app/pages/thank-you.vue`) was a single centred card — white,
rounded-3xl, slate-100 hairline, shadow-xl, a green check in a circle. This
brings WooCommerce's own markup into that shape: the overview `<ul>` becomes
four fact cells, the details table loses the theme's borders, and nothing is
added or removed from the page.

**Seeing it at all is the hard part**, and worth writing down:

- `/checkout/order-received/<id>/?key=…` asks a guest to verify the order's
  email before showing anything, so a plain fetch returns only the thank-you
  line and a verification form.
- Rendering it through WP-CLI does not work either: the endpoint does not
  resolve from `parse_request()` in that context and the render falls
  through to the 404 template.
- What does work: render `checkout/thankyou.php` for a real order with
  `wc_get_template()`, and splice that fragment into a page shell fetched
  over HTTP. Real markup, real chrome, real figures.

Customer details (the addresses) do not appear in that fragment — the
partial hides them unless the viewer owns the order — so those rules are
written against the markup and will first be seen by a real buyer.

Two faults found by measuring rather than looking, both of which rendered
*something* and so would have passed a glance:

- The theme sets its own width on the overview `li`, which a grid column
  does not override: the cells came out 34px wide inside 134px columns and
  every label wrapped to one letter a line.
- The theme clears that list's float with `::before`/`::after`, and a grid
  turns a pseudo-element into a grid ITEM — so the clearfix ate the first
  cell and pushed the fourth fact onto a row of its own.

## The navigation bar

Matched to the Nuxt navbar (`bae29ab^: app/layouts/default.vue`), which was
14px/600 gray-700 going `#002888` on hover, with white dropdowns on a
gray-200 hairline, 8px radius and shadow-xl.

Three reds were leaking, all measured on the live site:

| | was | now |
|---|---|---|
| top-level links | `rgb(8, 0, 0)` | `#374151` |
| every dropdown link | `rgb(252, 4, 4)` | `#374151`, blue on hover |
| dropdown panel | `rgb(248, 246, 246)` | `#fff` |
| page background | `rgb(248, 246, 246)` | `#f8fafc` |

The phone menu was worse than off-palette: a black panel with the current
item in `#002888`, a contrast ratio of 1.3:1. It is now the white drawer the
Nuxt one was, so the blue reads.

**The labels are title case now, and the menu itself had to be fixed first.**
They had been stored inconsistently — "HOME", "PRODUCT", "ABOUT US" in
capitals against "Solar Solutions", "Our Partners" in title case — so the
theme's `text-transform` was covering a content problem, and removing it
alone would have printed that across the bar. 14 labels were retyped in
Appearance > Menus on 11 Dec to the Nuxt wording verbatim (Home, Product,
About Us, Partners, Support, Quote Request; Branch outlets, Blog, Become a
Partner, Itel, Contact Us, FAQ, Request a quote, Load calculator), the
duplicate top-level "Solar Load Calculator" was removed — the same link
already sat under Quote Request, where Nuxt had it — and the transform then
came off here.

**That makes this the one rule in the folder whose effect depends on content
outside it.** A label typed in capitals in Appearance > Menus will now show
in capitals instead of being normalised by CSS.

The bar was trimmed the same day: **Solar Solutions moved under Product**,
where it is the twelfth item beside the eleven shop categories, and its own
eight sub-items were stripped from the menu. Only the menu entries went —
every one of those category pages is still live and still reachable from
the shop sidebar and from `/product-category/solar-solutions/`. Six
top-level items now: Home, Product, About Us, Partners, Support, Quote
Request.

Left alone: the header's three rows (50px strip, 100px logo row, 108px menu
band) against Nuxt's single 80px bar. That is the Elementor template's
structure, not a colour, and the light band is doing real work separating
the rows — collapsing it would need the header rebuilt, not restyled.

## The blog

`blog.php` is the one place in this folder that changes what the site *says*
rather than how it looks, and it was measured before it was written.
`/blog-page/` renders four posts with `the_content()` rather than an excerpt,
so the index ships four complete articles: 35,922px tall, 4,740 words, 23
images, 345 KB. The fourth headline is about forty screens down, and every
article then exists in full at two URLs.

The theme assembles a listing item from an action, not a template:

```php
add_action( 'shopic_loop_post', 'shopic_post_content', 30 );
```

so swapping that one callback is the whole change, and the single view is a
different hook (`shopic_single_post`) that nothing here touches.

Filtering `the_content` was tried first and is the wrong tool twice over: the
excerpt WordPress generates for a post with no manual excerpt is itself made
by running `the_content`, so the filter re-enters itself, and it then has to
win a priority argument with Yoast and Elementor, which both filter
`the_content` on this site. The first version lost that argument silently —
registered, conditions all true, and the content still unchanged.

With the swap in place the index is 3,312px: four cards, two to a row.

## Partner pages — shipped

The six brand intro pages were built here and went live on 2026-12-11. They
now live in the theme proper: `inc/ns-partners.php`, `inc/ns-partner-page.php`,
`inc/ns-partner-data.php`, `assets/ns-partner.css`, required from
`functions.php`. See the theme README.

They are worth knowing about as the pattern for anything that replaces a page
rather than restyling one: `template_include` behind the same gate, judged
against the real header, footer and product cards, then moved up.

## Going live

1. Move the CSS rules into `shopic-child/style.css`, dropping the
   `.novel-preview` prefix.
2. Move `preview/woocommerce/` up to `shopic-child/woocommerce/`.
3. Move the PHP out of `preview/*.php` into `functions.php`, dropping the
   `nsp_preview_active()` guard at the top of each filter.
3. Delete the `require_once` line and this folder.
