import { RAFFLE_CLOSES_LABEL, RAFFLE_OPENS_LABEL, parseRaffleEntry, raffleStatus } from '#shared/partyRaffle'
import { findExistingRaffleTicket, readRaffleTicket, registerRaffleTicket } from '../../utils/partyRaffle'
import { RAFFLE_COOKIE, rememberRaffleTicket } from '../../utils/raffleCookie'

/**
 * POST /api/raffle/register { fullName, phone, role, company? }
 *
 * Public: the party raffle form. Returns the ticket (number and the token for
 * its verify QR code).
 *
 * One ticket per phone number, and one per browser: a browser that already holds
 * a ticket (its cookie) is refused a second, unless the form is the same person
 * asking again, in which case they get the same ticket back. A private tab or
 * another browser gets around the cookie; the phone-number rule still applies.
 *
 * Dormant until RAFFLE_OPENS_AT and shut from RAFFLE_CLOSES_AT: outside that
 * window nobody gets a number, whatever the page shows, so an early scan of the
 * poster's QR code cannot use up numbers. Tickets already issued stay readable.
 *
 * `website` is a field real people never see; a bot that fills it in gets a
 * plausible answer and no ticket, so it learns nothing.
 */
export default defineEventHandler(async (event) => {
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const status = raffleStatus()
  if (status === 'waiting') {
    throw createError({
      statusCode: 403,
      statusMessage: `The raffle opens at ${RAFFLE_OPENS_LABEL}. Please come back then.`,
      data: { code: 'RAFFLE_NOT_OPEN' },
    })
  }
  if (status === 'closed') {
    throw createError({
      statusCode: 403,
      statusMessage: `The raffle closed at ${RAFFLE_CLOSES_LABEL}. Thank you for taking part.`,
      data: { code: 'RAFFLE_CLOSED' },
    })
  }
  const body = await readBody<Record<string, unknown>>(event)
  if (typeof body?.website === 'string' && body.website.trim()) return { ticket: null }

  const parsed = parseRaffleEntry(body)
  if ('error' in parsed) throw createError({ statusCode: 400, statusMessage: parsed.error })

  // Same person asking again: the ticket they already have.
  const existing = await findExistingRaffleTicket(parsed.entry)
  if (existing) {
    rememberRaffleTicket(event, existing.token)
    return { ticket: existing }
  }

  const cookieToken = getCookie(event, RAFFLE_COOKIE)
  const held = cookieToken ? await readRaffleTicket(cookieToken) : null
  if (held) {
    throw createError({
      statusCode: 409,
      statusMessage: `This phone has already been used to get a raffle ticket (number ${String(held.number).padStart(4, '0')}, ${held.fullName.split(' ')[0]}). Each person needs to register on their own phone.`,
      data: { code: 'DEVICE_ALREADY_USED' },
    })
  }

  const ticket = await registerRaffleTicket(parsed.entry)
  rememberRaffleTicket(event, ticket.token)
  return { ticket }
})
