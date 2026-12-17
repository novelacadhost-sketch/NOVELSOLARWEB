import { readRaffleTicket } from '../../../utils/partyRaffle'

/**
 * GET /api/raffle/verify/<token>: what the ticket's QR code opens. The token is
 * unguessable, so this shows basic details (and only the end of the phone
 * number) to whoever holds the ticket.
 */
export default defineEventHandler(async (event) => {
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const token = String(getRouterParam(event, 'token') ?? '')
  if (!/^[\w-]{16,40}$/.test(token)) throw createError({ statusCode: 404, statusMessage: 'Ticket not found.' })
  const ticket = await readRaffleTicket(token)
  if (!ticket) throw createError({ statusCode: 404, statusMessage: 'Ticket not found.' })
  // The token stays out of the reply: the page already has it in its own URL.
  const { token: _token, ...safe } = ticket
  return { ticket: safe }
})
