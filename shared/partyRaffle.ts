/**
 * The party raffle: people register on a form, get the next number from 1 to
 * RAFFLE_MAX, and the draw happens offline from the exported list. Shared so the
 * form and the server apply the same rules.
 */
import { PARTY_EVENT } from './party'

export const RAFFLE_EVENT = PARTY_EVENT
export const RAFFLE_MAX = 1000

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
