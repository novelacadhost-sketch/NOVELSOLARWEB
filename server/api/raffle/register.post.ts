import { parseRaffleEntry } from '#shared/partyRaffle'
import { registerRaffleTicket } from '../../utils/partyRaffle'

/**
 * POST /api/raffle/register { fullName, phone, role, company? }
 *
 * Public: the party raffle form. Returns the ticket (number and the token for
 * its verify QR code). `website` is a field real people never see; a bot that
 * fills it in gets a plausible answer and no ticket, so it learns nothing.
 */
export default defineEventHandler(async (event) => {
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  const body = await readBody<Record<string, unknown>>(event)
  if (typeof body?.website === 'string' && body.website.trim()) return { ticket: null }

  const parsed = parseRaffleEntry(body)
  if ('error' in parsed) throw createError({ statusCode: 400, statusMessage: parsed.error })
  return { ticket: await registerRaffleTicket(parsed.entry) }
})
