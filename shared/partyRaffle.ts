/**
 * The party raffle: people register on a form, get the next number from 1 to
 * RAFFLE_MAX, and the draw happens offline from the exported list. Shared so the
 * form and the server apply the same rules.
 */
import { PARTY_EVENT } from './party'

export const RAFFLE_EVENT = PARTY_EVENT
export const RAFFLE_MAX = 1000

/**
 * The form stays dormant until RAFFLE_OPENS_AT, so numbers are handed out only
 * once the party is under way, and stops at RAFFLE_CLOSES_AT. Lagos time (UTC+1).
 */
export const RAFFLE_OPENS_AT = '2026-12-19T13:00:00+01:00'
export const RAFFLE_OPENS_LABEL = '1pm on Saturday 19 December'
export const RAFFLE_CLOSES_AT = '2026-12-19T17:00:00+01:00'
export const RAFFLE_CLOSES_LABEL = '5pm on Saturday 19 December'

export type RaffleStatus = 'waiting' | 'open' | 'closed'

export function raffleStatus(now: Date | number = new Date()): RaffleStatus {
  const t = typeof now === 'number' ? now : now.getTime()
  if (t < new Date(RAFFLE_OPENS_AT).getTime()) return 'waiting'
  return t < new Date(RAFFLE_CLOSES_AT).getTime() ? 'open' : 'closed'
}

/**
 * Where people are sent after saving their ticket, so the raffle brings visitors
 * to the main site. The utm tags let marketing see that traffic in analytics.
 */
export const RAFFLE_AFTER_SAVE_URL =
  'https://novelsolar.com/?utm_source=party-raffle&utm_medium=ticket&utm_campaign=eoy-2026'

export const RAFFLE_ROLES = {
  staff: 'Novel Solar staff',
  partner: 'Dealer or partner',
  guest: "Staff member's guest",
} as const
export type RaffleRole = keyof typeof RAFFLE_ROLES

export interface RaffleEntry {
  fullName: string
  phone: string
  role: RaffleRole
  company: string | null
}

/** What the person is shown after registering, and what the verify link returns. */
export interface RaffleTicket {
  number: number
  token: string
  fullName: string
  role: RaffleRole
  company: string | null
  /** Last digits only: the verify link is a URL anyone holding the ticket can open. */
  phoneHint: string
  createdAt: string
}

/** Admin list row, with the full phone number. */
export interface RaffleAdminRow extends Omit<RaffleTicket, 'phoneHint'> {
  id: string
  phone: string
}

const clean = (value: unknown) => (typeof value === 'string' ? value.replace(/\s+/g, ' ').trim() : '')

/** Lower-case words, letters only, sorted: "Obi,  ADA" and "ada obi" are the same name. */
export function raffleNameKey(value: string): string {
  return value
    .toLowerCase()
    .normalize('NFKD')
    .replace(/\p{M}/gu, '')
    .split(/[^a-z]+/)
    .filter(Boolean)
    .sort()
    .join(' ')
}

/**
 * Tickets whose names look like the same person: the same words in any order, or
 * one name's words all inside the other's ("Ada Obi" and "Ada Chidi Obi"). Only
 * names of two or more words are compared, so a single shared first name proves
 * nothing. Returns, for each ticket id, the numbers of the OTHER tickets it
 * resembles. A flag for a person to look at, never a reason to refuse anyone:
 * two people can genuinely share a name.
 */
export function raffleLikelyDuplicates(rows: { id: string; number: number; fullName: string }[]): Map<string, number[]> {
  const words = rows.map((r) => new Set(raffleNameKey(r.fullName).split(' ').filter(Boolean)))
  const found = new Map<string, number[]>()
  const subset = (a: Set<string>, b: Set<string>) => [...a].every((w) => b.has(w))
  for (let i = 0; i < rows.length; i++) {
    for (let j = i + 1; j < rows.length; j++) {
      const a = words[i]!
      const b = words[j]!
      if (Math.min(a.size, b.size) < 2) continue
      if (!subset(a, b) && !subset(b, a)) continue
      found.set(rows[i]!.id, [...(found.get(rows[i]!.id) ?? []), rows[j]!.number])
      found.set(rows[j]!.id, [...(found.get(rows[j]!.id) ?? []), rows[i]!.number])
    }
  }
  return found
}

/** The last ten digits, so +234 803 123 4567 and 0803 123 4567 match. Null if too short to be a phone number. */
export function rafflePhoneKey(value: string): string | null {
  const digits = value.replace(/\D/g, '')
  return digits.length >= 10 ? digits.slice(-10) : null
}

export const raffleTicketLabel = (n: number) => String(n).padStart(4, '0')

/** Checks a submitted form, returning it cleaned or a message for the person filling it in. */
export function parseRaffleEntry(input: unknown): { entry: RaffleEntry } | { error: string } {
  const body = (input ?? {}) as Record<string, unknown>

  const fullName = clean(body.fullName)
  if (raffleNameKey(fullName).split(' ').filter(Boolean).length < 2) {
    return { error: 'Please enter your full name: first name and surname.' }
  }
  if (fullName.length > 80) return { error: 'That name is too long.' }

  const phone = clean(body.phone)
  if (!/^[+\d][\d\s().-]{5,}$/.test(phone) || phone.length > 20 || !rafflePhoneKey(phone)) {
    return { error: 'Please enter a phone number we can reach you on, for example 0803 123 4567.' }
  }

  const role = body.role
  if (typeof role !== 'string' || !(role in RAFFLE_ROLES)) return { error: 'Please say who you are with.' }

  const company = clean(body.company)
  if (company.length > 120) return { error: 'That company name is too long.' }
  if (role === 'partner' && !company) return { error: 'Please enter your company name.' }

  return { entry: { fullName, phone, role: role as RaffleRole, company: company || null } }
}
