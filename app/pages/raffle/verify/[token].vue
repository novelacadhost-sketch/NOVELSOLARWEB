<template>
  <div class="min-h-screen bg-slate-50 flex items-center justify-center px-4 py-10">
    <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-xl shadow-blue-900/5 p-8 text-center">
      <img src="/images/logo.png" alt="Novel Solar" width="325" height="92" class="h-12 w-auto mx-auto mb-6" >
      <p v-if="pending" class="text-slate-400 py-10">Checking ticket…</p>

      <template v-else-if="ticket">
        <div class="w-14 h-14 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
          <span class="material-symbols-outlined text-3xl" aria-hidden="true">verified</span>
        </div>
        <p class="text-sm font-bold text-emerald-600">Valid raffle ticket</p>
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-slate-400 mt-4">Number</p>
        <p class="text-7xl font-black text-[#0B1F6B] tabular-nums leading-none mt-1">{{ raffleTicketLabel(ticket.number) }}</p>
        <dl class="mt-6 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm text-left bg-slate-50 rounded-2xl p-5">
          <dt class="text-slate-500">Name</dt>
          <dd class="font-semibold text-slate-900">{{ ticket.fullName }}</dd>
          <dt class="text-slate-500">With</dt>
          <dd class="font-semibold text-slate-900">{{ ticket.company || RAFFLE_ROLES[ticket.role] }}</dd>
          <dt class="text-slate-500">Phone</dt>
          <dd class="font-semibold text-slate-900">{{ ticket.phoneHint }}</dd>
          <dt class="text-slate-500">Registered</dt>
          <dd class="font-semibold text-slate-900">{{ registered }}</dd>
        </dl>
      </template>

      <template v-else>
        <div class="w-14 h-14 rounded-full bg-red-50 text-red-600 flex items-center justify-center mx-auto mb-3">
          <span class="material-symbols-outlined text-3xl" aria-hidden="true">block</span>
        </div>
        <h1 class="text-xl font-black text-slate-900 mb-1">Ticket not found</h1>
        <p class="text-sm text-slate-500">This code is not a valid raffle ticket.</p>
      </template>
    </div>
  </div>
</template>

<script setup lang="ts">
import { PARTY } from '#shared/party'
import { RAFFLE_ROLES, raffleTicketLabel, type RaffleTicket } from '#shared/partyRaffle'

/** What a raffle ticket's QR code opens: the ticket's basic details, for checking a winner. */
definePageMeta({ layout: false })
useHead({ title: `${PARTY.name}: raffle ticket`, meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

const route = useRoute()
const { data, pending } = await useFetch<{ ticket: Omit<RaffleTicket, 'token'> }>(
  () => `/api/raffle/verify/${encodeURIComponent(String(route.params.token))}`,
  { headers: useRequestHeaders(['cookie']) },
)
const ticket = computed(() => data.value?.ticket ?? null)
const registered = computed(() =>
  ticket.value
    ? new Date(ticket.value.createdAt).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '',
)
</script>
