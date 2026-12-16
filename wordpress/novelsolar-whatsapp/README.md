# NovelSolar WhatsApp Rotator

Shares WhatsApp enquiries across several numbers instead of one. Click to Chat's
free version allows a single number; this sits alongside it and changes which
number that button opens, without changing how the button looks.

## What it does

Each visitor is given one agent from the list and every WhatsApp link on the
page opens that agent's chat. The next visitor gets a different one.

- **The split is even.** Over 30,000 simulated visits with three numbers the
  worst case was 9,942 / 9,960 / 10,098. A "Share" column lets one number take
  more than the others if somebody is full time on it and somebody else is not.
- **A returning customer reaches the same person** for 7 days by default, so a
  conversation already under way is not handed to someone who knows nothing
  about it. Set it to 0 to pick fresh every time.
- **Clicks are counted per number**, which is the only way to tell whether the
  split is really happening rather than quietly collapsing onto one person.

## Setting it up

1. Upload the zip via **Plugins → Add New → Upload Plugin**, and activate.
2. Go to **Settings → WhatsApp Rotator**.
3. Add the numbers. Type them however you like — `0803 123 4567`,
   `+234 803 123 4567` and `2348031234567` all work. After saving, the
   **Sends to** column shows exactly what WhatsApp will be given; check it.
4. Leave **Where the button comes from** on *Use the buttons already on the
   site*. Click to Chat stays exactly as it is.

Nothing else needs changing, and Click to Chat does not need to be deactivated.

## Where the button comes from

- **Use the buttons already on the site** (default) — the plugin finds every
  WhatsApp link on the page and repoints it. That covers Click to Chat's
  floating button, WhatsApp links in menus, pages, products and widgets, and
  anything else that links to `wa.me` or `api.whatsapp.com`. The button keeps
  its own appearance; only the destination changes.
- **This plugin's own floating button** — for when Click to Chat is switched
  off. Position is configurable; raise it above the phone menu bar.
- **Both** — gives two buttons while Click to Chat is still active.

## Why the number is chosen in the browser

The site is full-page cached by LiteSpeed. A number chosen in PHP is baked into
the cached HTML, so the first visitor to warm a page would decide which agent
every later visitor got until that page's cache expired — one person taking
every enquiry on the busiest pages. Worse, it would look fine when tested while
logged in, because admins bypass the cache.

Choosing in the browser keeps the HTML identical for everyone and therefore
cacheable, and makes the choice per visitor. **No cache exclusions are needed
and no cache rules have to be changed.**

The trade-off: every number appears in the page source. These are public
business numbers already shown on the site, but a scraper can now collect all of
them in one go instead of one at a time. If that ever matters, the fix is a
server-side redirect endpoint, which is a different build.

## Number format

WhatsApp only accepts digits with a country code and no `+`. The plugin converts
what you type:

| Typed | Sent to WhatsApp |
|---|---|
| `0803 123 4567` | `2348031234567` |
| `+234 803 123 4567` | `2348031234567` |
| `8031234567` | `2348031234567` |
| `002348031234567` | `2348031234567` |
| `+44 7911 123456` | `447911123456` (left alone) |

A number long enough to carry its own country code is never touched, so a
foreign number is not mangled. One that does not start with the configured
country code is flagged in the admin rather than silently accepted.

## Click counts

Counted by a small request sent when a WhatsApp link is clicked. The endpoint is
public, because a cached page cannot carry a working nonce — a cached nonce is
either stale or shared with everyone, so it proves nothing. Nothing there is
worth forging: the only thing a flood could achieve is an inflated counter, so
writes are throttled per IP, the number is checked against the configured list,
and the whole thing is one option row that cannot grow past the agent count.

Switch it off under **Count clicks** if you would rather it made no requests at
all. The rotation works either way.

## What it does not do

- **It is not round-robin.** It is a weighted random draw, which evens out over
  hundreds of clicks but can give the same person two in a row. Strict
  round-robin needs server-side state on every click, which the page cache rules
  out without a redirect endpoint.
- **It does not know who is available.** There are no working hours and no
  online check. Switch an agent off in the admin when they are away.
- **It does not read or record conversations.** It only decides which number a
  link opens.

## Click statistics

**Settings → WhatsApp Clicks** shows how many chats each number was given:

- **Ranges:** 24 hours (hour by hour), 7 days, 1 month, 3 months, or any dates
  picked by hand (up to a year, ending today at the latest). Days are counted in
  the site's own timezone.
- **Chart and table:** a stacked bar per hour or day, coloured per number, with
  each number's clicks and share. Hover a bar for the exact figures.
- **Where clicks came from:** the ten pages that sent the most clicks. Only the
  page path is kept, never a query string.
- **CSV download** of the current range.

Each click is stored as one row in `wp_nswa_clicks` (agent, time, page). Rows
older than 400 days are deleted daily. The detailed history starts the day this
version is installed; clicks counted before that exist only in the all-time
totals on the settings page and cannot be placed in a date range. "Clear click
counts" empties both.

## Notes

- Switching the plugin off leaves the site exactly as it was. Nothing is removed
  from Click to Chat or any other plugin.
- Settings and counts survive deactivation.
- Verified by test rather than by hand: 32 behaviour tests over the real script
  (even split, weights, sticky assignment, every WhatsApp link format Click to
  Chat produces, late-added links, counting), and 40 over the real settings
  class in PHP (number conversion, form input cleaning, duplicate and junk
  numbers, corrupt stored config), run under `E_ALL` with no warnings. `php -l`
  is clean on every file, and nothing uses syntax newer than the PHP 7.4 floor
  in the plugin header.
