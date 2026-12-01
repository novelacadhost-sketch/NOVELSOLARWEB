-- Give WordPress real stock, reversing 20260923120000.
--
-- That migration nulled public_products.quantity for one stated reason: "Davies
-- wants WordPress left unchanged" while products.quantity was filled with real
-- stock for the first time. It was never a privacy measure — products.quantity
-- has been selectable by anon and authenticated since 20260914170000 and is how
-- the mobile app reads stock, so the numbers are already public. Davies asked
-- for WooCommerce to carry stock on 2026-12-01.
--
-- No plugin change is needed. The WordPress plugin already switches WooCommerce
-- stock management on by itself the moment a non-null quantity appears, and
-- leaves it off when the column is null.
--
-- What the numbers mean, unchanged by this migration:
--   a real number  -> that many in stock across ALL warehouses
--   0              -> genuinely out of stock; WooCommerce will refuse the sale
--   null           -> not a tracked catalogue product (services, and the ~107
--                     products Bitrix has no catalog record for). WooCommerce
--                     leaves these unlimited, which is the right default for a
--                     service and the honest one for a product we cannot count.
--
-- The mirror's stock is NIGHTLY. Inventory movements in Bitrix are documents
-- and do not fire the product webhook, so WooCommerce stock can be up to a day
-- behind. The Nuxt site does not rely on this — it re-checks stock live against
-- Bitrix at checkout. WooCommerce has no such check, so a WooCommerce order
-- placed against a stale number can still oversell.
--
-- CREATE OR REPLACE rather than DROP + CREATE: identical column names, types
-- and order, so it is permitted, keeps the existing grants, and does not
-- disturb product_categories. Safe to re-run, and reversed by re-running
-- 20260923120000.

CREATE OR REPLACE VIEW public.public_products
WITH (security_invoker = true) AS
SELECT
  id,
  name,
  price,
  description,
  specs,
  gallery_urls,
  image_url,
  quantity,
  section_id,
  section_name
FROM public.products
WHERE active = true;
