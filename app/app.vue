<template>
  <ErrorBoundary>
    <!-- A page waits for its data before it shows, so without this a click looks ignored. -->
    <NuxtLoadingIndicator color="#002888" :height="3" />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
    <ToastContainer />
  </ErrorBoundary>
</template>

<script setup lang="ts">
/**
 * The Novel Home Essentials storefront used to be chosen here by hostname.
 * Both storefronts were retired in December 2026 - Novel Solar sells through
 * novelsolar.com (WordPress) and Home Essentials is being rebuilt elsewhere -
 * so this deployment serves the API, the admin console and a few staff pages.
 */
const siteUrl = useRuntimeConfig().public.baseUrl.replace(/\/$/, '')

// One canonical address per page: the production domain, no query string, so
// the vercel.app alias and any tracking parameters do not split ranking.
const route = useRoute()
useHead({
  link: [
    {
      rel: 'canonical',
      href: computed(() => `${siteUrl}${route.path === '/' ? '/' : route.path.replace(/\/$/, '')}`),
    },
  ],
})

useSeoMeta({
  titleTemplate: (titleChunk) => {
    if (!titleChunk) return 'Novel Solar'
    // A title that already names the company is used as is.
    if (/novel\s?solar/i.test(titleChunk)) return titleChunk
    return `${titleChunk} | Novel Solar`
  },
  ogType: 'website',
  ogSiteName: 'Novel Solar',
  ogImage: `${siteUrl}/images/fallback-post.png`,
  twitterCard: 'summary_large_image',
})
</script>

<style>
body {
  background-color: #f8f6f6;
}
</style>
