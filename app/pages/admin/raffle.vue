<template>
  <div class="min-h-screen bg-slate-50 py-8 px-4">
    <div class="max-w-5xl mx-auto flex flex-col gap-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <NuxtLink to="/admin" class="text-sm font-bold text-slate-500 hover:text-slate-800">&larr; Admin</NuxtLink>
          <h1 class="text-2xl font-black text-[#0B1F6B]">Party raffle</h1>
          <p class="text-sm text-slate-500">
            Numbers 1 to {{ RAFFLE_MAX }}, given out as people register. Download the list to run the draw offline.
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-sm font-bold" @click="refresh()">
            Refresh
          </button>
          <button
            type="button"
            class="px-4 py-2 rounded-xl bg-[#0B1F6B] text-white text-sm font-bold disabled:opacity-60"
            :disabled="!tickets.length"
            @click="downloadCsv"
          >
            Download CSV
          </button>
        </div>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div v-for="tile in tiles" :key="tile.label" class="bg-white rounded-2xl border border-slate-100 p-4">
          <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ tile.label }}</p>
          <p class="text-3xl font-black text-slate-900 tabular-nums">{{ tile.value }}</p>
        </div>
      </div>

      <section class="grid gap-4 sm:grid-cols-2">
        <div v-for="q in qrCodes" :key="q.id" class="bg-white rounded-2xl border border-slate-100 p-5 flex flex-col items-center gap-4 text-center">
          <div class="shrink-0">
            <QrcodeVue :value="q.url" :size="160" :margin="2" level="H" render-as="canvas" foreground="#0B1F6B" background="#ffffff" />
          </div>
          <!-- Full-size copy the downloads are made from, so printed codes are sharp. Never shown. -->
          <div :ref="(el) => setQrBox(q.id, el as HTMLElement | null)" class="fixed -left-[9999px] top-0" aria-hidden="true">
            <QrcodeVue :value="q.url" :size="1040" :margin="2" level="H" render-as="canvas" foreground="#0B1F6B" background="#ffffff" />
          </div>
          <div>
            <h2 class="text-sm font-bold text-slate-700">{{ q.title }}</h2>
            <p class="text-xs text-slate-500">{{ q.note }}</p>
            <p class="font-mono text-xs break-all mt-1">{{ q.url }}</p>
          </div>
          <div class="flex flex-wrap justify-center gap-2">
            <button type="button" class="px-4 py-2 rounded-xl bg-[#0B1F6B] text-white text-sm font-bold" @click="downloadPoster(q)">
              Download QR picture
            </button>
            <button
              v-if="q.id === 'public'"
              type="button"
              class="px-4 py-2 rounded-xl bg-[#0B1F6B] text-white text-sm font-bold disabled:opacity-60"
              :disabled="pdfBusy"
              @click="downloadPosterPdf(q)"
            >
              {{ pdfBusy ? 'Making PDF…' : 'Download poster (PDF)' }}
            </button>
            <button type="button" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-sm font-bold" @click="copyLink(q)">
              {{ copied === q.id ? 'Copied' : 'Copy link' }}
            </button>
          </div>
        </div>
      </section>

      <div class="flex flex-wrap gap-2">
        <input
          v-model="search"
          type="search"
          placeholder="Search by number, name, phone or company"
          class="flex-1 min-w-[16rem] px-4 py-3 rounded-xl border border-slate-200 bg-white"
        >
        <button
          type="button"
          class="px-4 py-3 rounded-xl border-2 text-sm font-bold transition"
          :class="onlyDuplicates ? 'border-amber-500 bg-amber-50 text-amber-800' : 'border-slate-200 bg-white text-slate-700'"
          :aria-pressed="onlyDuplicates"
          @click="onlyDuplicates = !onlyDuplicates"
        >
          Possible duplicates only
        </button>
      </div>

      <p v-if="error" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl px-4 py-3">Could not load tickets.</p>
      <p v-if="deleteError" class="text-sm text-red-600 bg-red-50 border border-red-100 rounded-xl px-4 py-3">{{ deleteError }}</p>

      <div class="bg-white rounded-2xl border border-slate-100 overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="text-left text-xs uppercase tracking-wider text-slate-500 border-b border-slate-100">
            <tr>
              <th class="px-4 py-3">No.</th>
              <th class="px-4 py-3">Name</th>
              <th class="px-4 py-3">With</th>
              <th class="px-4 py-3">Phone</th>
              <th class="px-4 py-3">Registered</th>
              <th class="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            <tr v-if="pending && !tickets.length"><td colspan="6" class="px-4 py-6 text-center text-slate-400">Loading…</td></tr>
            <tr v-else-if="!shown.length">
              <td colspan="6" class="px-4 py-6 text-center text-slate-400">
                {{ tickets.length ? 'Nobody matches that search.' : 'No tickets yet.' }}
              </td>
            </tr>
            <tr v-for="t in shown" :key="t.id" class="border-b border-slate-50 last:border-0">
              <td class="px-4 py-3 font-black tabular-nums text-[#0B1F6B]">{{ raffleTicketLabel(t.number) }}</td>
              <td class="px-4 py-3">
                <p class="font-semibold text-slate-900">{{ t.fullName }}</p>
                <p v-if="duplicates.get(t.id)" class="text-xs font-bold text-amber-700">
                  Similar name: {{ duplicates.get(t.id)!.map(raffleTicketLabel).join(', ') }}
                </p>
              </td>
              <td class="px-4 py-3 text-slate-700">{{ t.company || RAFFLE_ROLES[t.role] }}</td>
              <td class="px-4 py-3 whitespace-nowrap">{{ t.phone }}</td>
              <td class="px-4 py-3 whitespace-nowrap text-slate-500">{{ formatDate(t.createdAt) }}</td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <template v-if="confirming === t.id">
                  <button type="button" class="text-xs font-bold text-red-600 mr-3" :disabled="deleting" @click="remove(t.id)">
                    {{ deleting ? 'Deleting…' : 'Delete' }}
                  </button>
                  <button type="button" class="text-xs font-bold text-slate-500" @click="confirming = null">Cancel</button>
                </template>
                <button v-else type="button" class="text-xs font-bold text-slate-400 hover:text-red-600" @click="confirming = t.id">
                  Delete
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import QrcodeVue from 'qrcode.vue'
import { PARTY } from '#shared/party'
import { RAFFLE_MAX, RAFFLE_ROLES, raffleLikelyDuplicates, raffleTicketLabel, type RaffleAdminRow } from '#shared/partyRaffle'

definePageMeta({ middleware: 'admin' })
useHead({ title: 'Party raffle | Novel Solar Admin' })

const { $apiFetch } = useNuxtApp()
const { data, pending, error, refresh } = await useFetch<{ tickets: RaffleAdminRow[] }>('/api/admin/raffle', {
  headers: useRequestHeaders(['cookie']),
})

const tickets = computed(() => data.value?.tickets ?? [])
const search = ref('')
const onlyDuplicates = ref(false)
// Names that look like the same person, for a human to check before the draw.
const duplicates = computed(() => raffleLikelyDuplicates(tickets.value))
const shown = computed(() => {
  const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean)
  return tickets.value.filter((t) => {
    if (onlyDuplicates.value && !duplicates.value.has(t.id)) return false
    const hay = `${t.number} ${raffleTicketLabel(t.number)} ${t.fullName} ${t.phone} ${t.company ?? ''} ${RAFFLE_ROLES[t.role]}`.toLowerCase()
    return words.every((w) => hay.includes(w))
  })
})

const tiles = computed(() => [
  { label: 'Tickets given', value: tickets.value.length },
  { label: 'Left', value: RAFFLE_MAX - tickets.value.length },
  { label: 'Staff and guests', value: tickets.value.filter((t) => t.role !== 'partner').length },
  { label: 'Partners', value: tickets.value.filter((t) => t.role === 'partner').length },
  { label: 'Possible duplicates', value: duplicates.value.size },
])

const formatDate = (iso: string) =>
  new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })

const confirming = ref<string | null>(null)
const deleting = ref(false)
const deleteError = ref<string | null>(null)
async function remove(id: string) {
  deleting.value = true
  deleteError.value = null
  try {
    await $apiFetch('/api/admin/raffle/delete', { method: 'POST', body: { id } })
    confirming.value = null
    await refresh()
  } catch (err) {
    deleteError.value = (err as { data?: { statusMessage?: string } })?.data?.statusMessage || 'Could not delete the ticket.'
  } finally {
    deleting.value = false
  }
}

// Two ways in to the same form: the public address on novelsolar.com (it redirects here), and this
// host's own address, which keeps working if that redirect is ever changed.
interface RaffleQr {
  id: string
  title: string
  note: string
  url: string
  file: string
}
const qrCodes = computed<RaffleQr[]>(() => [
  {
    id: 'public',
    title: 'novelsolar.com/raffledraw',
    note: 'For the poster. Shorter and easier to type if the code will not scan.',
    url: 'https://novelsolar.com/raffledraw',
    file: 'raffle-qr-novelsolar-raffledraw.png',
  },
  {
    id: 'direct',
    title: 'Direct link to the form',
    note: 'Goes straight to the form on this site.',
    url: import.meta.client ? `${window.location.origin}/raffle` : ' ',
    file: 'raffle-qr-direct.png',
  },
])

const qrBoxes = new Map<string, HTMLElement>()
function setQrBox(id: string, el: HTMLElement | null) {
  if (el) qrBoxes.set(id, el)
  else qrBoxes.delete(id)
}

const copied = ref<string | null>(null)
async function copyLink(q: RaffleQr) {
  try {
    await navigator.clipboard.writeText(q.url)
    copied.value = q.id
    setTimeout(() => (copied.value = null), 2000)
  } catch {
    copied.value = null
  }
}

/** A large PNG with a quiet white border, ready to drop on a poster. */
function downloadPoster(q: RaffleQr) {
  const source = qrBoxes.get(q.id)?.querySelector('canvas')
  if (!source) return
  const out = document.createElement('canvas')
  out.width = out.height = 1200
  const ctx = out.getContext('2d')!
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, 1200, 1200)
  // The hidden code is drawn 1040 wide, so it goes in at its own size: no resampling, sharp edges.
  ctx.drawImage(source, 80, 80)
  const a = document.createElement('a')
  a.href = out.toDataURL('image/png')
  a.download = q.file
  a.click()
}

/** A4 poster: heading, the QR code, and the address written out for anyone who cannot scan. */
const pdfBusy = ref(false)
async function downloadPosterPdf(q: RaffleQr) {
  const source = qrBoxes.get(q.id)?.querySelector('canvas')
  if (!source) return
  pdfBusy.value = true
  try {
    const logo = await new Promise<{ dataUrl: string; width: number; height: number } | null>((resolve) => {
      const img = new Image()
      img.onload = () => {
        const c = document.createElement('canvas')
        c.width = img.naturalWidth
        c.height = img.naturalHeight
        c.getContext('2d')!.drawImage(img, 0, 0)
        resolve({ dataUrl: c.toDataURL('image/png'), width: c.width, height: c.height })
      }
      img.onerror = () => resolve(null)
      img.src = '/images/logo.png'
    })
    const blob = await buildRafflePosterPdf({
      qr: source.toDataURL('image/png'),
      logo,
      url: q.url,
      eventName: PARTY.name,
      eventDate: PARTY.partyDate,
    })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = 'raffle-poster.pdf'
    a.click()
    setTimeout(() => URL.revokeObjectURL(url), 10000)
  } finally {
    pdfBusy.value = false
  }
}

// Names and companies are typed by the public: a leading = + - @ would run as a
// formula when the file is opened in Excel, so such cells get a leading quote.
const safeCell = (value: unknown) => {
  const text = String(value)
  return `"${(/^[=+\-@\t\r]/.test(text) ? `'${text}` : text).replace(/"/g, '""')}"`
}

function downloadCsv() {
  const header = ['Number', 'Name', 'Phone', 'Role', 'Company', 'Registered']
  const rows = tickets.value.map((t) => [t.number, t.fullName, t.phone, RAFFLE_ROLES[t.role], t.company ?? '', t.createdAt])
  const csv = [header, ...rows].map((row) => row.map(safeCell).join(',')).join('\r\n')
  const url = URL.createObjectURL(new Blob([String.fromCharCode(0xFEFF) + csv], { type: 'text/csv' }))
  const a = document.createElement('a')
  a.href = url
  a.download = 'party-raffle-tickets.csv'
  a.click()
  URL.revokeObjectURL(url)
}
</script>
