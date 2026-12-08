<template>
  <main class="min-h-screen flex items-center justify-center bg-slate-50 px-6 py-16">
    <div class="w-full max-w-md text-center">
      <img src="/images/logo.png" alt="Novel Solar" class="mx-auto mb-8 h-12 w-auto" >

      <h1 class="text-xl font-semibold text-slate-900">Novel Solar operations</h1>
      <p class="mt-3 text-sm leading-relaxed text-slate-600">
        This is the internal console and API. The shop is on our main website.
      </p>

      <div class="mt-8 flex flex-col gap-3">
        <NuxtLink
          to="/admin"
          class="rounded-lg bg-[#002888] px-5 py-3 text-sm font-medium text-white transition hover:bg-[#001e66]"
        >
          Admin console
        </NuxtLink>
        <a
          href="https://novelsolar.com"
          class="rounded-lg border border-slate-300 px-5 py-3 text-sm font-medium text-slate-700 transition hover:bg-white"
        >
          Visit the shop
        </a>
      </div>
    </div>
  </main>
</template>

<script setup lang="ts">
/**
 * The storefront that used to live here was retired in December 2026 -
 * novelsolar.com (WordPress) is the shop now, and this deployment keeps the
 * API and the admin console.
 *
 * It is not a redirect to /admin, because this address is the one every
 * transactional email already links to: a customer who opens their receipt
 * should land somewhere that makes sense, not on a login wall.
 */
definePageMeta({ layout: false })

useHead({
  title: 'Novel Solar operations',
  meta: [{ name: 'robots', content: 'noindex, nofollow' }],
})
</script>
