-- Photo review: an honest way to clear a photo of a product that already has one.
--
-- The picker stopped offering products that already carry a picture (2026-12-03).
-- A reviewer who recognised such a product then had no way to say so, and cleared
-- the file with "Not a product" instead -- 37 real product photos were buried that
-- way in a single 30-minute session, because "not a product" drops a file out of
-- the pile and out of any future upload run.
--
-- 'already_pictured' records what actually happened. It names no product (the
-- reviewer cannot select one), so it stays outside the targets_present check,
-- which only constrains 'main' and 'gallery'.

alter table public.photo_review_choices
  drop constraint if exists photo_review_choices_role_check;

alter table public.photo_review_choices
  add constraint photo_review_choices_role_check
  check (role in ('main', 'gallery', 'unknown', 'not_a_product', 'already_pictured'));
