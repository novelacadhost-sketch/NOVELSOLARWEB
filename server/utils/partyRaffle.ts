import { randomBytes } from 'node:crypto'
import { getSupabaseAdminClient } from './supabaseAdmin'
import { logger } from './logger'
import {
  RAFFLE_EVENT,
  RAFFLE_MAX,
  raffleNameKey,
  rafflePhoneKey,
  type RaffleAdminRow,
  type RaffleEntry,
  type RaffleRole,
  type RaffleTicket,
} from '#shared/partyRaffle'

interface TicketRow {
  id: string
  number: number
  token: string
  full_name: string
  name_key: string
  phone: string
  phone_key: string
  role: RaffleRole
  company: string | null
  created_at: string
}

const COLUMNS = 'id, number, token, full_name, name_key, phone, phone_key, role, company, created_at'

type DbError = { message: string; code?: string } | null

const toTicket = (r: TicketRow): RaffleTicket => ({
  number: r.number,
  token: r.token,
  fullName: r.full_name,
  role: r.role,
  company: r.company,
  phoneHint: `••••${r.phone_key.slice(-3)}`,
  createdAt: r.created_at,
})

function dbFail(message: string, error: { message: string }): never {
  logger.error('Party raffle', message, { error: error.message })
  throw createError({ statusCode: 500, statusMessage: 'Something went wrong. Please try again.' })
}

async function findByPhone(phoneKey: string): Promise<TicketRow | null> {
  const { data, error } = (await getSupabaseAdminClient()
    .from('party_raffle_tickets')
    .select(COLUMNS)
    .eq('event', RAFFLE_EVENT)
    .eq('phone_key', phoneKey)
    .maybeSingle()) as { data: TicketRow | null; error: DbError }
  if (error) dbFail('Ticket lookup failed', error)
  return data
}

/**
 * The ticket this phone number already holds, if the name matches (so a lost
 * picture can be fetched again). The same number under another name is refused,
 * so nobody can read a stranger's ticket by typing their phone number.
 */
export async function findExistingRaffleTicket(entry: RaffleEntry): Promise<RaffleTicket | null> {
  const existing = await findByPhone(rafflePhoneKey(entry.phone)!)
  if (!existing) return null
  if (existing.name_key === raffleNameKey(entry.fullName)) return toTicket(existing)
  throw createError({ statusCode: 409, statusMessage: 'That phone number is already registered under another name.' })
}

/**
 * Gives the next number. Registering again with the same phone number AND the
 * same name returns the ticket already issued (a lost picture can be fetched
 * again); the same number under another name is refused, so nobody can read a
 * stranger's ticket by typing their phone number.
 */
export async function registerRaffleTicket(entry: RaffleEntry): Promise<RaffleTicket> {
  const supabase = getSupabaseAdminClient()
  const phoneKey = rafflePhoneKey(entry.phone)!
  const nameKey = raffleNameKey(entry.fullName)

  const existing = await findByPhone(phoneKey)
  if (existing) {
    if (existing.name_key === nameKey) return toTicket(existing)
    throw createError({ statusCode: 409, statusMessage: 'That phone number is already registered under another name.' })
  }

  for (let attempt = 0; attempt < 6; attempt++) {
    const { data: top, error: topError } = (await supabase
      .from('party_raffle_tickets')
      .select('number')
      .eq('event', RAFFLE_EVENT)
      .order('number', { ascending: false })
      .limit(1)) as { data: { number: number }[] | null; error: DbError }
    if (topError) dbFail('Ticket number read failed', topError)

    const number = (top?.[0]?.number ?? 0) + 1
    if (number > RAFFLE_MAX) {
      throw createError({ statusCode: 409, statusMessage: `All ${RAFFLE_MAX} raffle tickets have been given out.` })
    }

    const { data, error } = (await supabase
      .from('party_raffle_tickets')
      .insert({
        event: RAFFLE_EVENT,
        number,
        token: randomBytes(16).toString('base64url'),
        full_name: entry.fullName,
        name_key: nameKey,
        phone: entry.phone,
        phone_key: phoneKey,
        role: entry.role,
        company: entry.company,
      } as never)
      .select(COLUMNS)
      .single()) as { data: TicketRow | null; error: DbError }

    if (!error && data) return toTicket(data)

    if (error?.code === '23505') {
      // Two people took the same number, or the same phone registered twice at once.
      const raced = await findByPhone(phoneKey)
      if (raced) {
        if (raced.name_key === nameKey) return toTicket(raced)
        throw createError({ statusCode: 409, statusMessage: 'That phone number is already registered under another name.' })
      }
      continue
    }
    dbFail('Ticket insert failed', error ?? { message: 'no row returned' })
  }
  throw createError({ statusCode: 503, statusMessage: 'Lots of people are registering at once. Please try again.' })
}

export async function readRaffleTicket(token: string): Promise<RaffleTicket | null> {
  const { data, error } = (await getSupabaseAdminClient()
    .from('party_raffle_tickets')
    .select(COLUMNS)
    .eq('event', RAFFLE_EVENT)
    .eq('token', token)
    .maybeSingle()) as { data: TicketRow | null; error: DbError }
  if (error) dbFail('Ticket read failed', error)
  return data ? toTicket(data) : null
}

/** Every ticket in number order, with the full phone number. Admins only. */
export async function listRaffleTickets(): Promise<RaffleAdminRow[]> {
  const { data, error } = (await getSupabaseAdminClient()
    .from('party_raffle_tickets')
    .select(COLUMNS)
    .eq('event', RAFFLE_EVENT)
    .order('number', { ascending: true })
    .range(0, RAFFLE_MAX)) as { data: TicketRow[] | null; error: DbError }
  if (error) dbFail('Ticket list failed', error)
  return (data ?? []).map((r) => {
    const { phoneHint: _hint, ...rest } = toTicket(r)
    return { ...rest, id: r.id, phone: r.phone }
  })
}

export async function deleteRaffleTicket(id: string): Promise<boolean> {
  const { data, error } = (await getSupabaseAdminClient()
    .from('party_raffle_tickets')
    .delete()
    .eq('event', RAFFLE_EVENT)
    .eq('id', id)
    .select('id')) as { data: { id: string }[] | null; error: DbError }
  if (error) dbFail('Ticket delete failed', error)
  return Boolean(data?.length)
}
