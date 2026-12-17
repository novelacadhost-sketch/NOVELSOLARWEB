import { deleteRaffleTicket } from '../../../utils/partyRaffle'

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

/** POST /api/admin/raffle/delete { id }: removes one ticket (a duplicate or a test). If it was the highest number, the next registration reuses it. */
export default defineEventHandler(async (event) => {
  const body = await readBody<{ id?: unknown }>(event)
  const id = typeof body?.id === 'string' ? body.id.trim() : ''
  if (!UUID.test(id)) throw createError({ statusCode: 400, statusMessage: 'Missing or invalid ticket id.' })
  if (!(await deleteRaffleTicket(id))) throw createError({ statusCode: 404, statusMessage: 'That ticket no longer exists.' })
  return { deleted: id }
})
