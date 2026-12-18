<template>
  <div class="min-h-screen bg-slate-50 py-10 sm:py-16 px-4">
    <div class="max-w-xl mx-auto">
      <header class="text-center mb-8">
        <img src="/images/logo.png" alt="Novel Solar" width="325" height="92" class="h-14 w-auto mx-auto mb-8" >
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E0533C] mb-3">{{ PARTY.name }}</p>
        <h1 class="text-3xl sm:text-4xl font-black text-[#0B1F6B] mb-3 text-balance">Win a prize at the party</h1>
        <p v-if="ticket || status === 'open'" class="text-slate-600 text-balance">
          Fill in your details to get your raffle number. Save the picture you are given and bring it on
          {{ PARTY.partyDate }}.
        </p>
      </header>

      <div
        v-if="!ticket && status === 'waiting'"
        class="bg-white rounded-3xl border border-slate-100 shadow-xl shadow-blue-900/5 p-8 text-center flex flex-col gap-2"
      >
        <p class="text-lg font-black text-slate-900">The raffle opens at {{ RAFFLE_OPENS_LABEL }}</p>
        <p class="text-slate-500 text-balance">
          Come back to this page then and fill in your details to get your raffle number. This page opens by itself.
        </p>
      </div>

      <div
        v-else-if="!ticket && status === 'closed'"
        class="bg-white rounded-3xl border border-slate-100 shadow-xl shadow-blue-900/5 p-8 text-center flex flex-col gap-2"
      >
        <p class="text-lg font-black text-slate-900">The raffle is now closed</p>
        <p class="text-slate-500 text-balance">
          Registration closed at {{ RAFFLE_CLOSES_LABEL }}. Thank you for taking part.
        </p>
        <p class="text-sm text-slate-400 text-balance">
          Already registered? Open this page on the phone you registered with to see your ticket.
        </p>
      </div>

      <form
        v-else-if="!ticket"
        class="bg-white rounded-3xl border border-slate-100 shadow-xl shadow-blue-900/5 p-6 sm:p-8 flex flex-col gap-6"
        @submit.prevent="submit"
      >
        <label class="flex flex-col gap-1.5" for="raffle-name">
          <span class="text-sm font-bold text-slate-700">Full name</span>
          <input
            id="raffle-name"
            v-model="form.fullName"
            autocomplete="name"
            placeholder="First name and surname"
            maxlength="80"
            class="px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:border-[#0B1F6B]"
            required
          >
        </label>

        <label class="flex flex-col gap-1.5" for="raffle-phone">
          <span class="text-sm font-bold text-slate-700">Phone number</span>
          <input
            id="raffle-phone"
            v-model="form.phone"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            placeholder="0803 123 4567"
            maxlength="20"
            class="px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:border-[#0B1F6B]"
            required
          >
          <span class="text-xs text-slate-400">One ticket per phone number. We call this number if you win.</span>
        </label>

        <fieldset class="flex flex-col gap-2">
          <legend class="text-sm font-bold text-slate-700 mb-2">I am</legend>
          <label
            v-for="(label, value) in RAFFLE_ROLES"
            :key="value"
            :for="`raffle-role-${value}`"
            class="flex items-center gap-3 px-4 py-3 rounded-xl border-2 text-sm cursor-pointer transition"
            :class="form.role === value ? 'border-[#0B1F6B] bg-blue-50/60' : 'border-slate-200'"
          >
            <input :id="`raffle-role-${value}`" v-model="form.role" type="radio" name="role" :value="value" class="accent-[#0B1F6B]" >
            <span class="font-semibold text-slate-800">{{ label }}</span>
          </label>
        </fieldset>

        <label v-if="form.role === 'partner'" class="flex flex-col gap-1.5" for="raffle-company">
          <span class="text-sm font-bold text-slate-700">Company</span>
          <input
            id="raffle-company"
            v-model="form.company"
            autocomplete="organization"
            placeholder="Your company's name"
            maxlength="120"
            class="px-4 py-3 rounded-xl border border-slate-200 focus:outline-none focus:border-[#0B1F6B]"
            required
          >
        </label>

        <!-- Real people never see this; a bot that fills it in gets no ticket. -->
        <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden" >

        <p v-if="error" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl px-4 py-3">{{ error }}</p>
        <button
          type="submit"
          :disabled="busy || !form.role"
          class="w-full py-4 rounded-2xl bg-[#0B1F6B] text-white font-bold hover:bg-[#08164d] disabled:opacity-60 transition"
        >
          {{ busy ? 'Getting your number…' : 'Get my raffle number' }}
        </button>
      </form>

      <div
        v-else
        class="bg-white rounded-3xl border border-slate-100 shadow-xl shadow-blue-900/5 p-6 sm:p-8 flex flex-col gap-5 text-center"
      >
        <div>
          <p class="text-sm font-bold text-emerald-600 mb-1">You are in, {{ firstName }}!</p>
          <h2 class="text-xl font-black text-slate-900">Your raffle number is {{ raffleTicketLabel(ticket.number) }}</h2>
          <p class="text-sm text-slate-500 mt-1">
            Save this picture to your phone. It is your ticket, and its QR code shows your details when scanned.
          </p>
        </div>

        <img
          v-if="picture"
          :src="picture"
          :alt="`Raffle ticket number ${ticket.number} for ${ticket.fullName}`"
          class="w-full max-w-sm mx-auto rounded-2xl border border-slate-200"
        >
        <p v-else class="text-sm text-slate-400 py-16">Preparing your ticket…</p>

        <button
          v-if="picture"
          type="button"
          :disabled="saving"
          class="w-full py-4 rounded-2xl bg-[#0B1F6B] text-white font-bold hover:bg-[#08164d] disabled:opacity-70 transition"
          @click="saveAndGo"
        >
          {{ saving ? 'Saving… taking you to novelsolar.com' : 'Save my ticket' }}
        </button>
        <p v-if="picture" class="text-xs text-slate-500 -mt-2">
          After saving you will be taken to novelsolar.com. Your ticket stays on this phone: open this page again any time to see it.
        </p>
        <p class="text-xs text-slate-400">
          If the button does nothing on your phone, press and hold the picture and choose Save image, or take a screenshot.
        </p>
      </div>
    </div>

    <!-- Drawn onto the ticket picture; never shown. -->
    <div v-if="ticket" ref="qrHost" class="fixed -left-[9999px] top-0" aria-hidden="true">
      <QrcodeVue :value="verifyUrl" :size="560" :margin="2" level="H" render-as="canvas" background="#ffffff" foreground="#0B1F6B" />
    </div>
  </div>
</template>

<script setup lang="ts">
import QrcodeVue from 'qrcode.vue'
import { PARTY } from '#shared/party'
import {
  RAFFLE_AFTER_SAVE_URL,
  RAFFLE_CLOSES_LABEL,
  RAFFLE_OPENS_LABEL,
  RAFFLE_ROLES,
  raffleStatus,
  raffleTicketLabel,   type RaffleRole,
  type RaffleTicket,
} from '#shared/partyRaffle'

/**
 * The party raffle sign-up, opened from the QR code on the poster. A page on its
 * own, like /partner-rsvp. The ticket is kept in this phone's storage so
 * coming back shows the same number instead of asking again.
 */
definePageMeta({ layout: false })
useHead({ title: `${PARTY.name}: raffle`, meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

const { $apiFetch } = useNuxtApp()
const STORAGE_KEY = 'novelsolar-raffle-ticket'

const form = reactive({ fullName: '', phone: '', role: '' as RaffleRole | '', company: '', website: '' })
const busy = ref(false)
const error = ref('')
const ticket = ref<RaffleTicket | null>(null)
const picture = ref('')
const qrHost = ref<HTMLElement | null>(null)

// The server's clock is handed to the browser, so both render the same page; the
// browser then ticks on its own and the form appears the moment the raffle opens.
const now = useState('raffle-now', () => Date.now())
const status = computed(() => raffleStatus(now.value))
let ticker: ReturnType<typeof setInterval> | undefined
onMounted(() => {
  now.value = Date.now()
  ticker = setInterval(() => {
    now.value = Date.now()
    if (status.value === 'closed') clearInterval(ticker)
  }, 5000)
})
onBeforeUnmount(() => clearInterval(ticker))

const firstName = computed(() => () => ticket.value?.fullName.split(' ')[0] ?? '')
const verifyUrl = computed(() => (ticket.value ? `${window.location.origin}/raffle/verify/${ticket.value.token}` : ' '))

function loadImage(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image()
    img.onload = () => resolve(img)
    img.onerror = reject
    img.src = src
  })
}

function roundRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.arcTo(x + w, y, x + w, y + h, r)
  ctx.arcTo(x + w, y + h, x, y + h, r)
  ctx.arcTo(x, y + h, x, y, r)
  ctx.arcTo(x, y, x + w, y, r)
  ctx.closePath()
}

/** Draws the ticket as one PNG: number, name and the verify QR code with the logo in its centre. */
async function drawTicket(t: RaffleTicket): Promise<string> {
  await nextTick()
  const qr = qrHost.value?.querySelector('canvas')
  if (!qr) throw new Error('QR code not ready')
  const logo = await loadImage('/images/logo.png').catch(() => null)

  const W = 1080
  const H = 1520
  const canvas = document.createElement('canvas')
  canvas.width = W
  canvas.height = H
  const ctx = canvas.getContext('2d')!
  const font = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'

  ctx.fillStyle = '#0B1F6B'
  ctx.fillRect(0, 0, W, H)
  ctx.fillStyle = '#ffffff'
  roundRect(ctx, 50, 50, W - 100, H - 100, 56)
  ctx.fill()

  ctx.textAlign = 'center'
  if (logo) {
    const lh = 90
    const lw = (logo.width / logo.height) * lh
    ctx.drawImage(logo, (W - lw) / 2, 110, lw, lh)
  }
  ctx.fillStyle = '#E0533C'
  ctx.font = `700 32px ${font}`
  ctx.fillText(PARTY.name.toUpperCase(), W / 2, 275)
  ctx.fillStyle = '#64748b'
  ctx.font = `600 34px ${font}`
  ctx.fillText('RAFFLE TICKET', W / 2, 325)

  ctx.fillStyle = '#0B1F6B'
  ctx.font = `900 270px ${font}`
  ctx.fillText(raffleTicketLabel(t.number), W / 2, 590)

  ctx.fillStyle = '#0f172a'
  ctx.font = `800 58px ${font}`
  let name = t.fullName
  while (ctx.measureText(name).width > W - 200 && name.length > 4) name = `${name.slice(0, -2)}…`
  ctx.fillText(name, W / 2, 700)
  ctx.fillStyle = '#64748b'
  ctx.font = `500 34px ${font}`
  ctx.fillText(t.company ? t.company : RAFFLE_ROLES[t.role], W / 2, 755)

  const size = 540
  const qx = (W - size) / 2
  const qy = 810
  ctx.strokeStyle = '#e2e8f0'
  ctx.lineWidth = 4
  roundRect(ctx, qx - 24, qy - 24, size + 48, size + 48, 32)
  ctx.stroke()
  ctx.drawImage(qr, qx, qy, size, size)
  if (logo) {
    // Level H leaves room for a logo over about a fifth of the code.
    const lw = size * 0.24
    const lh = (logo.height / logo.width) * lw
    ctx.fillStyle = '#ffffff'
    roundRect(ctx, W / 2 - lw / 2 - 12, qy + size / 2 - lh / 2 - 10, lw + 24, lh + 20, 14)
    ctx.fill()
    ctx.drawImage(logo, W / 2 - lw / 2, qy + size / 2 - lh / 2, lw, lh)
  }

  ctx.fillStyle = '#64748b'
  ctx.font = `600 32px ${font}`
  ctx.fillText('Scan to verify this ticket', W / 2, 1418)
  ctx.font = `500 28px ${font}`
  ctx.fillText(`${PARTY.partyDate}. Keep this picture.`, W / 2, 1448)

  return canvas.toDataURL('image/png')
}

async function show(t: RaffleTicket) {
  ticket.value = t
  try {
    picture.value = await drawTicket(t)
  } catch {
    error.value = 'Your number is saved, but the picture could not be made. Take a screenshot of this page.'
  }
}

onMounted(async () => {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null') as RaffleTicket | null
    if (saved?.token && saved.number) {
      await show(saved)
      return
    }
  } catch {
    localStorage.removeItem(STORAGE_KEY)
  }
  // Storage was cleared but the browser's cookie still knows its ticket.
  try {
    const res = await $apiFetch<{ ticket: RaffleTicket | null }>('/api/raffle/mine')
    if (res.ticket) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(res.ticket))
      await show(res.ticket)
    }
  } catch {
    // No cookie answer: the form simply stays open.
  }
})

const saving = ref(false)

/**
 * Downloads the ticket picture, then sends the person to novelsolar.com. The
 * short wait lets the phone start the download before this page is left.
 */
async function saveAndGo() {
  if (!picture.value || !ticket.value || saving.value) return
  saving.value = true
  try {
    const blob = await (await fetch(picture.value)).blob()
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `novelsolar-raffle-${ticket.value.number}.png`
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 10000)
  } catch {
    // The picture on screen can still be saved by hand; carry on to the site.
  }
  setTimeout(() => {
    window.location.href = RAFFLE_AFTER_SAVE_URL
  }, 2000)
}

async function submit() {
  error.value = ''
  busy.value = true
  try {
    const res = await $apiFetch<{ ticket: RaffleTicket | null }>('/api/raffle/register', { method: 'POST', body: form })
    if (!res.ticket) return
    localStorage.setItem(STORAGE_KEY, JSON.stringify(res.ticket))
    await show(res.ticket)
  } catch (err) {
    const e = err as { statusCode?: number; data?: { statusMessage?: string; message?: string } }
    error.value =
      e?.statusCode === 429
        ? 'Too many tries. Please wait a minute and try again.'
        : e?.data?.statusMessage || e?.data?.message || 'Could not register you. Please try again.'
  } finally {
    busy.value = false
  }
}
</script>
