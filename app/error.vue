<template>
  <AppErrorState
    :status-code="statusCode"
    :title="title"
    :message="description"
    :show-retry="statusCode !== 404"
    :show-back="statusCode === 404"
    @retry="handleRetry"
    @back="handleBack"
  />
</template>

<script setup lang="ts">
const props = defineProps({
  error: {
    type: Object as () => { statusCode?: number; message?: string; statusMessage?: string },
    default: () => ({}),
  },
})

const router = useRouter()
const statusCode = computed(() => props.error?.statusCode || 500)
const title = computed(() => {
  if (statusCode.value === 404) return 'Page Not Found'
  if (statusCode.value >= 500) return 'We Hit a Temporary Problem'
  return 'Something Went Wrong'
})

const description = computed(() => {
  if (statusCode.value === 404) {
    return (
      props.error?.statusMessage ||
      props.error?.message ||
      'The page you requested is unavailable.'
    )
  }

  return (
    props.error?.statusMessage ||
    props.error?.message ||
    'A server or application error interrupted this request. Please refresh the page or return home.'
  )
})

const handleRetry = () => {
  window.location.reload()
}

const handleBack = () => {
  if (window.history.length > 1) {
    router.back()
    return
  }

  clearError({ redirect: '/' })
}

useSeoMeta({
  title: title,
  titleTemplate: (titleChunk) => (titleChunk ? `${titleChunk} | Novel Solar` : 'Novel Solar'),
})
</script>
