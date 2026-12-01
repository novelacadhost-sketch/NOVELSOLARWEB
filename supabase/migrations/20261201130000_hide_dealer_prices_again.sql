-- Re-apply 20261021140000. RUN THIS BY HAND.
--
-- On 2026-12-01 the anon key could again read every column of public.products,
-- dealer_price and raw included — a table-wide SELECT grant had been handed
-- back to anon/authenticated, undoing the 2026-10-21 fix. Verified that day:
-- `products?select=dealer_price` answered 200 with real figures, as did
-- `select=raw` and `select=*`. The anon key ships to every browser, so this is
-- the whole dealer discount structure in public.
--
-- This is the SECOND time the same grant has been reopened by hand. If it
-- happens again, look for whoever is resolving a "permission denied" in the
-- dashboard with a table-wide GRANT rather than naming columns.
--
-- Dealer pricing is resolved server-side by resolveIsDealerFromEvent() and
-- served through /api/inventory, /api/products and /api/checkout. No client
-- needs the column, and public_products has never carried it.
--
-- IF THE MOBILE APP BREAKS after this, it is doing select('*') or asking for
-- dealer_price on products. It must list the columns it needs, or read
-- public_products. That was the same advice on 2026-10-21.

REVOKE SELECT ON public.products FROM anon, authenticated;

GRANT SELECT (
  id, name, price, description, specs, gallery_urls, image_url,
  bitrix_image_id, quantity, section_id, section_name, active,
  created_at, synced_at
) ON public.products TO anon, authenticated;
