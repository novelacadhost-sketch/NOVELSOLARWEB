-- Raffle for the 2026 end-of-year party. People scan a QR code, fill in a form
-- and are given the next number from 1 to 1000. The draw happens offline from
-- the exported list; the ticket's own QR code opens /raffle/verify/<token>.
--
-- Replaces party_raffle_entries (an on-the-night check-in design, never used,
-- empty when dropped).
--
-- token is the unguessable part of the verify link, so only someone holding the
-- ticket can open it. One ticket per phone number: phone_key is the last ten
-- digits, so +234 803 123 4567 and 0803 123 4567 are the same person.

DROP TABLE IF EXISTS public.party_raffle_entries;

CREATE TABLE IF NOT EXISTS public.party_raffle_tickets (
  id uuid DEFAULT gen_random_uuid() NOT NULL,
  event text NOT NULL,
  number integer NOT NULL,
  token text NOT NULL,
  full_name text NOT NULL,
  name_key text NOT NULL,
  phone text NOT NULL,
  phone_key text NOT NULL,
  -- staff, partner or guest
  role text NOT NULL,
  company text,
  created_at timestamp with time zone DEFAULT now() NOT NULL,
  CONSTRAINT party_raffle_tickets_pkey PRIMARY KEY (id),
  CONSTRAINT party_raffle_tickets_number_key UNIQUE (event, number),
  CONSTRAINT party_raffle_tickets_phone_key UNIQUE (event, phone_key),
  CONSTRAINT party_raffle_tickets_token_key UNIQUE (token),
  CONSTRAINT party_raffle_tickets_number_range CHECK (number BETWEEN 1 AND 1000),
  CONSTRAINT party_raffle_tickets_role CHECK (role IN ('staff', 'partner', 'guest')),
  CONSTRAINT party_raffle_tickets_lengths CHECK (
    length(full_name) BETWEEN 1 AND 80 AND length(phone) BETWEEN 7 AND 20 AND (company IS NULL OR length(company) <= 120)
  )
);

ALTER TABLE public.party_raffle_tickets ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON public.party_raffle_tickets FROM anon, authenticated;
GRANT ALL ON public.party_raffle_tickets TO service_role;
