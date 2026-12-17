import type { H3Event } from 'h3'

/** Remembers, in the browser itself, which raffle ticket it registered. HttpOnly: page scripts cannot read or edit it. */
export const RAFFLE_COOKIE = 'raffle_ticket'

export function rememberRaffleTicket(event: H3Event, token: string): void {
  setCookie(event, RAFFLE_COOKIE, token, {
    httpOnly: true,
    sameSite: 'lax',
    secure: process.env.NODE_ENV === 'production',
    path: '/',
    maxAge: 60 * 60 * 24 * 120,
  })
}
