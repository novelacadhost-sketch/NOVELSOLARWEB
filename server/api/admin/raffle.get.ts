import { listRaffleTickets } from '../../utils/partyRaffle'

/** GET /api/admin/raffle: every raffle ticket with full details. Admins only, via adminGuard. */
export default defineEventHandler(async () => ({ tickets: await listRaffleTickets() }))
