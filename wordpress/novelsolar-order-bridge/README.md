# Novel Solar Order Bridge

Sends paid and staff-confirmed WooCommerce orders to the Novel Solar API, which
files them in Bitrix as deals — and asks pickup customers which branch they are
collecting from, because WooCommerce has no concept of one.

WooCommerce orders have never reached the CRM. Only the Nuxt storefront and the
mobile app create deals, which was tolerable while WordPress was the legacy site
and stopped being tolerable when it became the main shop.

## What it does

1. **Branch at checkout.** A select listing the 37 branches, shown only when a
   pickup shipping method is chosen. The list is generated from the Nuxt app's
   own registry (`app/utils/locations.ts`) by `scripts/generate-wp-branches.mjs`
   — never typed out by hand, so the two cannot drift. The branch's Bitrix
   element id goes on the order as `_nsob_branch_bitrix_id`.
2. **Delivery note.** A line under the delivery option saying an agent will call
   to confirm the cost, because the cost is not known at checkout. Optional.
3. **Send.** On `woocommerce_payment_complete`, `…_status_processing` and
   `…_status_completed`, the order is queued through Action Scheduler and POSTed
   to the API.

## Settings

WooCommerce → Order Bridge.

| Setting | Notes |
| --- | --- |
| Send orders | Off by default. Orders placed while off are not queued; use **Send to Bitrix** on the order. |
| API endpoint | `https://<host>/api/woocommerce/order`, exact, https, no trailing slash. Redirects are not followed. |
| Shared secret | Must equal `WOO_BRIDGE_SECRET` on the Novel Solar side. Leave blank when saving to keep the current one. |
| Delivery message | The "an agent will call" note at checkout. |

## How it authenticates

HMAC-SHA256 over the exact bytes posted, sent as
`X-Novelsolar-Signature: sha256=<hex>` — the same shape as a Paystack webhook. A
bearer token would authenticate as well, but signing the body means a captured
request cannot be edited and replayed with a different total. That matters here
more than anywhere else in the system: this is the one path where the server
takes the prices as given instead of re-deriving them from Bitrix, because the
customer has already been charged and the CRM must agree with their receipt.

## Retries

Action Scheduler, with backoff of 1, 5, 15 and 60 minutes, then parked after 5
attempts with an order note. A 400, 401, 403 or 422 is treated as permanent and
not retried — the API will refuse it the same way next time.

The API is idempotent on the `WC-<id>` reference, so a duplicate send creates
nothing. A later send of an order that has since been paid does still settle it.

## Why the deal is built on the other side

Pipeline, stage, contact, product rows, the warehouse line and the branch-manager
prompt are all decided by `server/utils/orderDeal.ts`, shared with the Nuxt
checkout and the mobile-app outbox drain. Three storefronts, one definition of
what a deal is. This plugin sends facts about the order and nothing
Bitrix-shaped.

## Notes

- The branch field uses the **shortcode** checkout's hooks. The block checkout
  does not fire them; switching would need a block equivalent.
- The field is always rendered and toggled by script. Changing shipping method
  refreshes the order review, not the form, so a field rendered only for pickup
  is simply missing for anyone who starts on delivery and changes their mind.
- Line items carry the Bitrix product id from `_nsbs_bitrix_id`, stamped by the
  sync plugin. Products that predate it have none; those lines reach the deal by
  name only.

## Telling a collecting customer their order is ready

Staff move the order to **Ready for pickup** — from the status dropdown, or
with the **Mark ready for pickup** bulk action on the order list — and the
customer is emailed that they can collect, with the branch name and address.

The status itself comes from Yoast Local SEO, which already registers it. Its
email does not work and is removed from WooCommerce > Emails, for two reasons:

- it fires only on `transporting -> ready-for-pickup`, so the move staff
  actually make (Processing -> Ready for pickup) sends nothing, silently;
- its `get_content_html()` looks the template up without its own template base,
  so WooCommerce cannot find it and the body renders empty.

Ours fires whenever an order *enters* the status, whatever it was in before.

A delivery order marked ready for pickup is a mistake rather than an
instruction to send someone to a branch, so nothing is sent and the order gets
a note saying why — a silent no-send reads as a broken email.

The **Processing** email also gains a line for collections only: that we will
email when the order is ready, and not to travel before then. The branch does
not otherwise appear in any customer email, because WooCommerce builds emails
from a different template than the order page the branch is hooked onto.

`ready-for-pickup` is added to WooCommerce's paid statuses, so an order waiting
to be collected still counts in reports exactly as it did at Processing.
