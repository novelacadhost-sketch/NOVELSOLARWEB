-- Raffle for the 2026 end-of-year party. One row per adult who has checked in
-- on the night; the draw picks from rows still 'in'. Guests have no name on
-- file (RSVPs hold counts only), so a guest row is named after the person who
-- brought them. Written by the server with the service role only.
--
-- status: in = in the draw, won = drawn, absent = drawn but not in the room
-- (out of the draw for good). One prize each: a won/absent row is never drawn again.

CREATE TABLE IF NOT EXISTS public.party_raffle_entries (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  event text NOT NULL,
  ticket integer NOT NULL,
  name text NOT NULL,
  source text NOT NULL,
  -- The RSVP this adult came from; null for a walk-in. No FK on purpose: an RSVP
  -- deleted afterwards must not take a ticket that has already been issued.
  rsvp_kind text,
  rsvp_id uuid,
  status text DEFAULT 'in' NOT NULL,
  prize text,
  won_at timestamp with time zone,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT party_raffle_entries_pkey PRIMARY KEY (id),
  CONSTRAINT party_raffle_entries_ticket_key UNIQUE (event, ticket),
  CONSTRAINT party_raffle_entries_source CHECK (
    source IN ('staff', 'staff_guest', 'partner', 'partner_plus_one', 'walk_in')
  ),
  CONSTRAINT party_raffle_entries_status CHECK (status IN ('in', 'won', 'absent')),
  CONSTRAINT party_raffle_entries_rsvp_kind CHECK (rsvp_kind IS NULL OR rsvp_kind IN ('staff', 'partner')),
  CONSTRAINT party_raffle_entries_name CHECK (length(name) BETWEEN 1 AND 120)
);

CREATE INDEX IF NOT EXISTS party_raffle_entries_rsvp_idx
  ON public.party_raffle_entries (event, rsvp_kind, rsvp_id);

ALTER TABLE public.party_raffle_entries ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON public.party_raffle_entries FROM anon, authenticated;
GRANT ALL ON public.party_raffle_entries TO service_role;
