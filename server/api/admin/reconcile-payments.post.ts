import { serverSupabaseServiceRole } from '#supabase/server'
import { logger } from '../../utils/logger'
import { isPaid, verifyTransaction } from '../../utils/paystack'
import { recordPaystackPayment } from '../../utils/recordPayment'

/**
 * Ask Paystack about orders that are still waiting for payment.
 *
 * A webhook would normally announce a payment, but a Paystack account has one
 * webhook URL per mode and other systems on this account hold the live one, so
 * this site cannot count on being told. The callback covers the customer who
 * comes back from the payment page. Nothing covers the customer who pays and
 * never returns — a closed tab, a dead connection, or on mobile an OS that
 * killed the app while the bank's app was in front of it. The money leaves
 * their account and the order sits pending.
 *
 * So rather than being pushed to, this pulls: every pending Paystack order in
 * the window is verified against Paystack, and a paid one goes to
 * `recordPaystackPayment` — the same function the webhook and the callback
 * use, so the confirmation, the order_events row and the Bitrix deal are
 * identical whichever route arrives first.
 *
 * Guarded by `adminGuard`: an admin session, or `Authorization: Bearer $CRON_SECRET`.
 */

// Long enough for the callback to have had its turn, so the ordinary path
// stays the one that confirms a payment and this only picks up what it missed.
const GRACE_MINUTES = 3

// After this, stop asking. An order nobody paid stays pending forever, and
// re-verifying a dead reference every ten minutes for weeks buys nothing.
const WINDOW_HOURS = 24

// One Paystack call each, run one at a time, inside a 60s function.
const BATCH_SIZE = 25

interface PendingOrder {
  id: string
  client_order_ref: string | null
  created_at: string
}

interface Tally {
  checked: number
  confirmed: number
  unpaid: number
  /** Paystack has no such reference: a transaction that was never opened. */
  unknown: number
  errors: number
}

interface PaystackErrorBody {
  message?: string
  code?: string
}

interface FetchErrorLike {
  data?: PaystackErrorBody
}

/**
 * Paystack refuses a reference it has never opened with HTTP 400 and a
 * machine-readable `code`, and ofetch turns that into a throw whose MESSAGE is
 * only `[GET] "…": 400 Bad Request` — the reason sits in the parsed body it
 * hangs off `.data`. So read the code rather than the message: the prose is
 * Paystack's to reword, and matching on it would fail silently the day they do.
 *
 * This is an ordinary outcome, not a fault — an order whose transaction was
 * never opened, or one belonging to a different integration — and it is worth
 * separating from "Paystack is unreachable" in the run's output.
 */
function classifyVerifyFailure(err: unknown): { unknownReference: boolean; detail: string } {
  const body = (err as FetchErrorLike | null)?.data
  const detail = body?.message || (err instanceof Error ? err.message : String(err))
  const unknownReference =
    body?.code === 'transaction_not_found' || /transaction reference not found/i.test(detail)
  return { unknownReference, detail }
}

export default defineEventHandler(async (event) => {
  const supabase = serverSupabaseServiceRole(event)

  const now = Date.now()
  const newestIso = new Date(now - GRACE_MINUTES * 60_000).toISOString()
  const oldestIso = new Date(now - WINDOW_HOURS * 3_600_000).toISOString()

  const { data, error } = await supabase
    .from('orders')
    .select('id, client_order_ref, created_at')
    .eq('status', 'pending')
    .eq('payment_method', 'paystack')
    .not('client_order_ref', 'is', null)
    .lte('created_at', newestIso)
    .gte('created_at', oldestIso)
    // Newest first: a payment that has just landed matters more than one that
    // has already had twenty chances. The cap only bites if more than
    // BATCH_SIZE orders are pending at once, and the oldest then fall out of
    // the window on their own.
    .order('created_at', { ascending: false })
    .limit(BATCH_SIZE)
    .returns<PendingOrder[]>()

  if (error) {
    logger.error('PaymentReconcile', 'Could not read pending orders', { error: error.message })
    throw createError({ statusCode: 500, statusMessage: 'Could not read pending orders' })
  }

  const pending = data ?? []
  const tally: Tally = { checked: 0, confirmed: 0, unpaid: 0, unknown: 0, errors: 0 }

  for (const order of pending) {
    const reference = order.client_order_ref
    if (!reference) continue

    tally.checked += 1

    try {
      const transaction = await verifyTransaction(reference)

      if (!isPaid(transaction)) {
        tally.unpaid += 1
        continue
      }

      const outcome = await recordPaystackPayment(event, transaction)

      if (outcome.result === 'confirmed') {
        tally.confirmed += 1
        logger.warn('PaymentReconcile', 'Found a paid order that nothing had confirmed', {
          reference,
          orderId: order.id,
          placed: order.created_at,
        })
      } else if (outcome.result === 'error') {
        tally.errors += 1
      }
      // already_confirmed and amount_mismatch are both settled elsewhere:
      // recordPaystackPayment has logged and, for a mismatch, flagged them.
    } catch (err) {
      const { unknownReference, detail } = classifyVerifyFailure(err)
      if (unknownReference) {
        tally.unknown += 1
      } else {
        tally.errors += 1
        logger.error('PaymentReconcile', 'Could not verify a pending order', { reference, error: detail })
      }
    }
  }

  if (tally.confirmed > 0 || tally.errors > 0) {
    logger.info('PaymentReconcile', 'Sweep finished', { ...tally })
  }

  return { success: true, ...tally }
})
