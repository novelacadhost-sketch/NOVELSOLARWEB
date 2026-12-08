<template>
  <div class="min-h-screen flex flex-col bg-[#f8f6f6]">
    <header class="border-b border-slate-200 bg-white">
      <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
        <NuxtLink to="/" class="flex items-center gap-2">
          <img src="/images/logo.png" alt="Novel Solar" class="h-8 w-auto" >
        </NuxtLink>
        <a href="https://novelsolar.com" class="text-sm text-slate-500 transition hover:text-slate-800">
          novelsolar.com
        </a>
      </div>
    </header>

    <!--
      Admin pages had no way back to the dashboard - the only route was logging
      out and in again.
    -->
    <div v-if="showAdminBackBar" class="border-b border-slate-200 bg-white">
      <div class="mx-auto max-w-6xl px-4 py-2">
        <NuxtLink to="/admin" class="inline-flex items-center gap-2 text-sm font-medium text-slate-600 hover:text-slate-900">
          <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
          </svg>
          Back to dashboard
        </NuxtLink>
      </div>
    </div>

    <div class="flex-1">
      <slot />
    </div>

    <footer class="border-t border-slate-200 bg-white">
      <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
        <p>&copy; {{ new Date().getFullYear() }} Novel Solar</p>
        <nav class="flex flex-wrap gap-4">
          <NuxtLink v-for="link in LEGAL_LINKS" :key="link.to" :to="link.to" class="hover:text-slate-800">
            {{ link.label }}
          </NuxtLink>
        </nav>
      </div>
    </footer>
  </div>
</template>

<script setup lang="ts">
import { LEGAL_LINKS } from '~/utils/legal'

/**
 * The shell for everything that is not a storefront.
 *
 * This layout used to carry the whole shop: product menus, search, the cart
 * drawer, the customer account menu and a footer of categories. The storefront
 * was retired in December 2026 - novelsolar.com (WordPress) is the shop - so
 * what is left serves the admin console, the staff forms and the few public
 * pages that are not shopping.
 */

const isBitrixContext = useState('isBitrixContext', () => false)

useHead({
  script: [{ src: 'https://api.bitrix24.com/api/v1/', defer: true }],
})

const route = useRoute()

// Excluded: the dashboard itself, and the auth pages, which are reachable
// while signed out and must not offer a link into the console.
const ADMIN_AUTH_ROUTES = ['/admin/login', '/admin/forgot-password', '/admin/reset-password']
const showAdminBackBar = computed(() => {
  const path = route.path.replace(/\/+$/, '')
  if (!path.startsWith('/admin')) return false
  if (path === '/admin') return false
  return !ADMIN_AUTH_ROUTES.includes(path)
})

const { initBitrixNavigation } = useBitrixNavigation()

onMounted(() => {
  if (window !== window.parent) {
    isBitrixContext.value = true

    // BX24.installFinish() clears Bitrix24's "incomplete installation" error.
    // Do not remove it.
    const checkBX24 = setInterval(() => {
      if (typeof (window as unknown as { BX24?: { init: () => void; installFinish: () => void } }).BX24 !== 'undefined') {
        clearInterval(checkBX24)
        const bx = (window as unknown as { BX24: { init: () => void; installFinish: () => void } }).BX24
        bx.init()
        bx.installFinish()
        initBitrixNavigation()
      }
    }, 100)
    setTimeout(() => clearInterval(checkBX24), 5000)
  }
})
</script>
