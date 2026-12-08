import { createHmac, timingSafeEqual } from 'node:crypto'
import type { H3Event } from 'h3'
import { z } from 'zod'
import { serverSupabaseServiceRole } from '#supabase/server'
import { logger } from '../../utils/logger'
import { createOrderDeal } from '../../utils/orderDeal'
import { queueOrderDeal } from '../../utils/crmQueue'

/**
 * Receives a finished WooCommerce order and files it in Bitrix as a deal.
 *
 * WooCommerce orders have never reached the CRM. Only this app's own checkout
 * and the mobile app create deals, so every sale made on the WordPress site
 * has been invisible in Bitrix — tolerable while WordPress was the legacy
 * storefront, and not tolerable now that it is the main one.
 *
 * The bridge plugin (wordpress/novelsolar-order-bridge) sends an order here
 * once it is paid, or once staff move it to Processing or Completed. This end
 * owns everything CRM-shaped: pipeline, stage, contact, product rows, the
 * warehouse line and the branch-manager prompt all come from `createOrderDeal`,
 * the same function the website checkout and the outbox drain call. That is the
 * point of the split — three storefronts, one definition of what a deal is.
 *
 * MONEY IS TAKEN AS WOOCOMMERCE SENT IT. Every other path through
 * `createOrderDeal` re-derives prices from Bitrix, because there the browser
 * supplied the cart. Here WooCommerce already charged the customer, or already
 * promised them a price to pay at the branch, and the CRM must agree with the
 * receipt they are holding. Re-pricing against the catalogue would make the
 * deal disagree with what was actually paid. The HMAC is what makes this safe:
 * a body that does not carry the shared secret's signature never reaches the
 * parser.
 */

const itemSchema = z.object({
  bitrixProductId: z.string().nullable().optional(),
  name: z.string().min(1).max(500),
  quantity: z.number().int().min(1).max(999),
  unitPrice: z.number().min(0),
  lineTotal: z.number().min(0),
})

const payloadSchema = z.object({
  source: z.literal('woocommerce'),
  orderId: z.string().min(1).max(64),
  wooOrderId: z.number().int().positive(),
  orderNumber: z.string().optional(),
  placedAt: z.string().nullable().optional(),
  status: z.string().max(40).optional(),
  currency: z.string().max(8).optional(),
  customer: z.object({
    firstName: z.string().max(200).optional(),
    lastName: z.string().max(200).optional(),
    email: z.string().email(),
    phone: z.string().max(60).optional(),
    address: z.string().max(1000).optional(),
  }),
  branch: z
    .object({ bitrixId: z.string(), name: z.string() })
    .nullable()
    .optional(),
  fulfillment: z.enum(['pickup', 'delivery']),
  paymentMethod: z.string().max(60).optional(),
  paymentMethodTitle: z.string().max(200).optional(),
  paid: z.boolean(),
  paidAt: z.string().nullable().optional(),
  transactionId: z.string().nullable().optional(),
  subtotal: z.number().min(0),
  discountTotal: z.number().min(0),
  shippingTotal: z.number().min(0),
  total: z.number().min(0),
  items: z.array(itemSchema).min(1).max(100),
  customerNote: z.string().max(2000).nullable().optional(),
})

type Payload = z.infer<typeof payloadSchema>

interface OrderRowInsert {
  user_id: null
  customer_email: string
  customer_first_name: string
  customer_last_name: string
  customer_phone: string
  shipping_address: string
  fulfillment: string
  branch: Record<string, unknown> | null
  payment_method: string
  subtotal: number
  shipping: number
  total: number
  status: string
  fulfilment_status: string
  client_order_ref: string
}

interface OrderItemInsert {
  order_id: string
  bitrix_product_id: string | null
  name: string
  unit_price: number
  quantity: number
}

/**
 * The signature covers the raw bytes, so the body must not be re-serialised
 * before it is checked — the same discipline the Paystack webhook follows, and
 * for the same reason: JSON.stringify does not reproduce another language's
 * key order or number formatting.
 */
function signatureMatches(raw: string, header: string, secret: string): boolean {
  const sent = header.startsWith('sha256=') ? header.slice(7) : header
  const expected = createHmac('sha256', secret).update(raw, 'utf8').digest('hex')
  // timingSafeEqual throws on a length mismatch, so compare lengths first.
  if (sent.length !== expected.length) return false
  return timingSafeEqual(Buffer.from(sent), Buffer.from(expected))
}

export default defineEventHandler(async (event) => {
  const secret = useRuntimeConfig().wooBridgeSecret

  if (!secret) {
    // Unset means the bridge is not configured, which is the deployed state
    // until the secret is added. Refuse rather than accept unsigned orders.
    logger.error('WooBridge', 'WOO_BRIDGE_SECRET is not set; order refused')
    throw createError({ statusCode: 503, statusMessage: 'Order bridge is not configured.' })
  }

  const raw = await readRawBody(event, 'utf8')
  const signature = getHeader(event, 'x-novelsolar-signature')

  if (!raw || !signature || !signatureMatches(raw, signature, secret)) {
    logger.warn('WooBridge', 'Rejected an order with a bad or missing signature')
    throw createError({ statusCode: 401, statusMessage: 'Invalid signature.' })
  }

  let parsedJson: unknown
  try {
    parsedJson = JSON.parse(raw)
  } catch {
    throw createError({ statusCode: 400, statusMessage: 'Body is not JSON.' })
  }

  const parsed = payloadSchema.safeParse(parsedJson)
  if (!parsed.success) {
    logger.warn('WooBridge', 'Rejected an order that did not validate', {
      issue: parsed.error.issues[0]?.message,
      path: parsed.error.issues[0]?.path.join('.'),
    })
    // 400, deliberately: the sender treats this as permanent and stops
    // retrying, because a malformed order will be malformed next time too.
    throw createError({ statusCode: 400, statusMessage: parsed.error.issues[0]?.message || 'Invalid order.' })
  }

  const order = parsed.data
  const supabase = serverSupabaseServiceRole(event)

  // `client_order_ref` is the idempotency key, and it is why the plugin sends
  // WC-<id> rather than a bare number: the column is shared with the ORD-
  // references this app and the mobile app issue.
  const { data: existing } = (await supabase
    .from('orders')
    .select('id, status')
    .eq('client_order_ref', order.orderId)
    .maybeSingle()) as { data: { id: string; status: string } | null }

  if (existing) {
    return await settleRepeatSend(event, existing, order)
  }

  const orderRow: OrderRowInsert = {
    user_id: null,
    customer_email: order.customer.email,
    customer_first_name: order.customer.firstName ?? '',
    customer_last_name: order.customer.lastName ?? '',
    customer_phone: order.customer.phone ?? '',
    shipping_address: order.customer.address ?? '',
    fulfillment: order.fulfillment,
    branch: order.branch ? { ...order.branch } : null,
    payment_method: order.paymentMethod ?? 'woocommerce',
    subtotal: order.subtotal,
    shipping: order.shippingTotal,
    total: order.total,
    // An unpaid pay-at-branch order is pending, exactly as the website's own
    // pay-at-store orders are. The Paystack reconcile sweep never touches it:
    // that only looks at payment_method 'paystack'.
    status: order.paid ? 'confirmed' : 'pending',
    fulfilment_status: 'received',
    client_order_ref: order.orderId,
  }

  const { data: inserted, error: insertError } = (await supabase
    .from('orders')
    .insert(orderRow as never)
    .select('id')
    .single()) as { data: { id: string } | null; error: { message: string } | null }

  if (insertError || !inserted) {
    logger.error('WooBridge', 'Could not mirror the order', {
      orderId: order.orderId,
      error: insertError?.message,
    })
    // 500, so the plugin retries: this is a transient database failure, and
    // dropping the order here would lose the sale from the CRM for good.
    throw createError({ statusCode: 500, statusMessage: 'Could not record the order.' })
  }

  const itemRows: OrderItemInsert[] = order.items.map((item) => ({
    order_id: inserted.id,
    bitrix_product_id: item.bitrixProductId ?? null,
    name: item.name,
    unit_price: item.unitPrice,
    quantity: item.quantity,
  }))

  const { error: itemsError } = (await supabase.from('order_items').insert(itemRows as never)) as {
    error: { message: string } | null
  }
  if (itemsError) {
    // The header is written and the deal still carries the full cart, so this
    // costs the admin order screen its line items, not the sale.
    logger.error('WooBridge', 'Order mirrored but line items failed', {
      orderId: order.orderId,
      error: itemsError.message,
    })
  }

  await writeEvent(event, inserted.id, order)

  const dealInput = buildDealInput(order)

  let dealId: string | null = null
  let queued = false

  try {
    const deal = await createOrderDeal(dealInput)
    dealId = deal.dealId
    logger.info('WooBridge', 'WooCommerce order filed as a deal', {
      orderId: order.orderId,
      dealId,
      wooOrderId: order.wooOrderId,
    })
  } catch (error) {
    // Bitrix being down must not make the plugin retry forever: the outbox
    // drain already exists for exactly this, and it is better at it (backoff,
    // five attempts, then parked for someone to look at).
    queued = await queueOrderDeal({ ...dealInput, source: 'woocommerce' })
    logger.error('WooBridge', 'Deal creation failed; order queued', {
      orderId: order.orderId,
      queued,
      error: error instanceof Error ? error.message : String(error),
    })
  }

  return {
    success: true,
    orderRecordId: inserted.id,
    dealId,
    queued,
  }
})

/**
 * The plugin sends on payment AND on Processing/Completed, so the same order
 * arrives more than once by design. The deal is never created twice; what a
 * later send can still do is tell us the order has since been paid, which is
 * how a pay-at-branch order settles when staff take the money at the counter.
 */
async function settleRepeatSend(event: H3Event, existing: { id: string; status: string }, order: Payload) {
  if (!order.paid || existing.status !== 'pending') {
    return { success: true, duplicate: true, orderRecordId: existing.id, dealId: null, queued: false }
  }

  const supabase = serverSupabaseServiceRole(event)

  const { data: claimed } = (await supabase
    .from('orders')
    .update({ status: 'confirmed', updated_at: new Date().toISOString() } as never)
    .eq('id', existing.id)
    .eq('status', 'pending')
    .select('id')
    .returns<{ id: string }[]>()) as { data: { id: string }[] | null }

  if (claimed?.length) {
    await supabase.from('order_events').insert({
      order_id: existing.id,
      status: 'confirmed',
      message: 'Payment received',
      meta: { source: 'woocommerce', woo_order_id: order.wooOrderId, payment_method: order.paymentMethod ?? null },
    } as never)
  }

  return { success: true, duplicate: true, confirmed: Boolean(claimed?.length), orderRecordId: existing.id, dealId: null, queued: false }
}

async function writeEvent(event: H3Event, orderRecordId: string, order: Payload) {
  // Customers can read their own order_events rows, so `message` is written to
  // be read by them and `meta` holds no email or staff identity.
  const { error } = (await serverSupabaseServiceRole(event).from('order_events').insert({
    order_id: orderRecordId,
    status: order.paid ? 'confirmed' : 'pending',
    message: order.paid ? 'Payment received' : 'Order received',
    meta: {
      source: 'woocommerce',
      woo_order_id: order.wooOrderId,
      woo_status: order.status ?? null,
      payment_method: order.paymentMethod ?? null,
      transaction_id: order.transactionId ?? null,
    },
  } as never)) as { error: { message: string } | null }

  if (error) {
    logger.warn('WooBridge', 'Could not write order_event', { orderId: order.orderId, error: error.message })
  }
}

function buildDealInput(order: Payload) {
  return {
    orderId: order.orderId,
    customer: {
      firstName: order.customer.firstName,
      lastName: order.customer.lastName,
      email: order.customer.email,
      phone: order.customer.phone,
      address: order.customer.address,
      note: order.customerNote ?? undefined,
    },
    cart: order.items.map((item) => ({
      id: item.bitrixProductId ?? undefined,
      name: item.name,
      price: item.unitPrice,
      quantity: item.quantity,
    })),
    total: order.total,
    branch: order.branch ? { ...order.branch } : null,
    // `describePaymentMethod` reads this, and WooCommerce's own title is the
    // wording the customer saw at its checkout ("Pay at the branch").
    paymentMethod: order.paymentMethodTitle || order.paymentMethod || 'WooCommerce',
    fulfillment: order.fulfillment,
    userId: null,
    // The WooCommerce store is the Novel Solar shop. Home Essentials is served
    // only by this app, so nothing from WordPress can belong to it.
    site: 'solar' as const,
  }
}
