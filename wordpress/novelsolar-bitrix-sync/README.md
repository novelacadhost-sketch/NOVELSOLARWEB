# NovelSolar Bitrix Sync

Keeps WooCommerce products in step with the Bitrix24 catalogue by reading the
Supabase product mirror — the same source the Flutter app uses.

## Publishing

By default **nothing publishes itself** — see the rule below.

There is one opt-in exception: **Publish automatically → "Publish products that
have a picture"** on the settings page. With it on, any imported product that
has a picture goes live at the next sync; products with no picture stay drafts.

- **The picture is the whole condition**, and it is checked *after* the image is
  actually attached in WordPress — not merely because the catalogue has one. A
  product whose image download fails stays a draft rather than going live as an
  empty grey card.
- **Your decisions still win.** The plugin records the status it last set. If
  the current status differs, a human changed it, and the plugin never touches
  that product's status again. Unpublish something by hand and it stays
  unpublished through every future sync.
- **Out of stock goes back to draft.** A product whose stock reaches zero is
  taken off the shop, and goes live again by itself when stock returns. A
  product with *no* stock figure at all (services, and anything the warehouse
  does not count) is left alone — "not counted" is not "sold out".
- **Turning the setting back off does not hide anything.** It only stops new
  products going live, and stops sold-out ones being taken down. Unpublishing
  is always yours to do.
- Requires **Import product images** to be on.

## The rule that matters

**Nothing publishes itself, unless you switch that on above.**

- A product the sync has never seen before is created as a **draft**. It is not
  visible on the site and cannot be bought. (With auto-publish on, one that has
  a picture is published immediately after that picture lands.)
- Once a product exists, the sync **never touches its status again**. Publish it
  and it stays published; leave it drafted and it stays drafted. Later runs only
  refresh the name, price, category and image.
- The single exception: a product **deleted from Bitrix** is set back to draft
  (or trashed, or left alone — your choice in settings).

There is no "publish everything automatically" option, on purpose.

## Stock

WooCommerce carries real stock from Bitrix, counted across **all** warehouses.

- a number — that many in stock
- **0** — sold out: WooCommerce refuses the sale, and with auto-publish on the
  product is taken back to draft
- no figure — not a counted catalogue product (services, and about a hundred
  products Bitrix holds no catalogue record for). WooCommerce leaves these
  unlimited, which is right for a service and honest for a product nobody counts.

**The figures are up to a day old.** Stock movements in Bitrix are documents
and do not notify this system, so WooCommerce stock refreshes on the sync, not
on the sale. The Nuxt site re-checks stock live against Bitrix at checkout;
WooCommerce has no such check, so a WooCommerce order placed against a stale
figure can still oversell.

## Categories

Bitrix sections arrive one-for-one by default, which is how the shop ended up
with **Inverter**, **Inverters**, **Hybrid Inverter** and **Power Inverter** as
four categories splitting one search term between them — where novelsolar.com
shows a single **Inverters**.

Switch on **Group them the way the website does** and the shop uses the site's
own grouping instead: **25 Bitrix sections become 12 categories**. A section
nobody has placed yet lands in Accessories, exactly as on the website, so a new
Bitrix section is never category-less. Services keep their own name rather than
being swept in with merchandise.

It is off by default, because switching it on rewrites the taxonomy of a live
shop. The setting is part of each product's content hash — the same trick
auto-publish uses — so flipping it re-files every product on the next sync
instead of leaving them on their old terms until each happens to change for
some other reason. Expect one long run.

**Your old categories are not deleted**, only emptied. Any category descriptions
you wrote are still there, and switching back restores the products to them.

The map is **generated**, not transcribed: `includes/category-map.php` comes
from `shared/productCategories.ts`, the file the website reads, via
`node scripts/generate-wp-category-map.mjs`. `--check` fails if the committed
copy has gone stale, so adding a Bitrix section cannot silently leave the two
shops disagreeing.

## Brands

A product's **category** is owned by this plugin: every sync *sets* it, so a
second category filed alongside the real one is wiped on the next run. That is
not a hypothetical — it is why the partner pages (PowerChina, Itel, Livoltek,
Haisic) went empty. Their product grids read a brand category like
`itel-inverter`, the sync overwrote it, and the only products left in those
categories were old ones carried over from before the plugin, which it cannot
see and so never touched.

Switch on **Tag each product with the brand named in its title** and the brand
is written as a **tag** instead. Nothing in the sync sets tags wholesale, so a
brand tag holds, and the grids can be pointed at it once and left alone.

Brands live in `includes/brands.php`, keyed by the tag a customer sees, with the
spellings that appear in real product names. Misspellings are listed on purpose:
the catalogue genuinely contains *Hthium* and *livlotek*, and a product the
brand page misses is worse than an alias that looks wrong in the file. Matching
is case-insensitive and on word boundaries, so `itel` does not match inside
*Mitel*; a space in an alias also matches a hyphen, so `power china` catches
*Power-China*.

**Only the brands in that file are ever added or removed.** Any other tag on a
product is left exactly where it is — the plugin owns the brand, not the tag
list. If a product is renamed from one brand to another, its old brand tag goes
and the new one arrives; everything else is untouched.

Off by default, and part of the content hash like the settings above, so
switching it on tags every product on the next sync. Expect one long run.

## Install

1. Copy the `novelsolar-bitrix-sync` folder into `wp-content/plugins/`, or upload
   the zip via **Plugins → Add New → Upload Plugin**.
2. Activate it. WooCommerce must already be active.
3. Go to **WooCommerce → Bitrix Sync** and fill in:
   - **Supabase URL** — `https://<project>.supabase.co`
   - **Supabase anon key** — the publishable anon key, *not* the service role key
4. Click **Save & test connection**, then **Sync now**.

Optionally put the credentials in `wp-config.php` instead, which takes precedence
over the settings form and greys those fields out:

```php
define( 'NSBS_SUPABASE_URL', 'https://xxxx.supabase.co' );
define( 'NSBS_SUPABASE_ANON_KEY', 'eyJhbGci...' );
```

## What actually syncs

| Field | Where it comes from | Coverage today |
|---|---|---|
| Name | mirror `name` | 1156 / 1156 |
| Price | mirror `price` | all but 21 |
| Category | mirror `section_name` → `product_cat` | 28 categories |
| Image | mirror `image_url` (Cloudinary) | 70 |
| Description | mirror `description` | **none exist in Bitrix** |
| Stock | mirror `quantity` | **null for every product** |

With the default rules (skip SERVICES, skip zero-priced) that is **1131
products**, 66 of them with a picture.

Two of those gaps are upstream, not plugin bugs:

- **Stock.** Bitrix holds real quantities, but the Nuxt sync reads
  `crm.product.list`, which does not return `QUANTITY`. Until that changes, the
  plugin leaves WooCommerce stock management **off** rather than claiming
  everything is in stock with a made-up number. The moment the mirror carries a
  real quantity, stock management switches on by itself — no plugin change.
- **Descriptions.** Bitrix has none at all. Nothing can sync what does not exist.

## How it runs

- **At 6am and 6pm**, site time, if "Run automatically" is on. The settings page
  shows when the next run is due. WP-Cron only fires when somebody visits the
  site, so those are the earliest times a run happens, not guaranteed ones.
- Products are processed in chained batches (40 by default) through Action
  Scheduler, which WooCommerce already bundles. Lower the batch size if your host
  times out.
- A row whose content has not changed is skipped by hash, so routine runs are
  cheap even at 1100+ products.

### WP-CLI

```
wp nsbs sync            # run a full sync in the foreground
wp nsbs sync --force    # ignore a stale lock
wp nsbs status          # show the last run
```

## Notes

- Products are matched by the `_nsbs_bitrix_id` post meta. Renaming that key
  orphans everything already imported.
- Images are downloaded once and reused by source URL. An image you set by hand
  in WordPress is never overwritten.
- SKUs are set to `BX-<bitrix id>` on creation only, and skipped if that SKU is
  already taken.
- The plugin only ever reads from Supabase. It writes nothing back.
- Orders placed through WooCommerce do **not** reach Bitrix. Only the Nuxt site
  and the mobile app create CRM deals.
