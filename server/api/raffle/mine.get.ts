import { readRaffleTicket } from '../../utils/partyRaffle'
import { RAFFLE_COOKIE } from '../../utils/raffleCookie'

/**
 * GET /api/raffle/mine: the ticket this browser registered, read from its
 * cookie. Lets the form show the ticket again after the page's own storage was
 * cleared. Null when there is no cookie or its ticket no longer exists.
 */
export default defineEventHandler(async (event) => {
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const token = getCookie(event, RAFFLE_COOKIE)
  const ticket = token ? await readRaffleTicket(token) : null
  return { ticket }
})
