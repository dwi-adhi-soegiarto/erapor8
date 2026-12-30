<script setup>
import navItems from '@/navigation/vertical'

// Components
import Footer from '@/layouts/components/Footer.vue'
import NavbarShortcuts from '@/layouts/components/NavbarShortcuts.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'
import UserProfile from '@/layouts/components/UserProfile.vue'

// @layouts plugin
import { VerticalNavLayout } from '@layouts'

const ability = useAbility()
const usiaOver20Count = ref(0)

const isAdmin = computed(() => ability.can('read', 'Administrator'))

const resolvedNavItems = computed(() => {
  const count = usiaOver20Count.value
  if (!isAdmin.value || count <= 0) return navItems

  return navItems.map(item => {
    if (!Array.isArray(item.children)) return item

    return {
      ...item,
      children: item.children.map(child => {
        if (child.to !== 'monitoring-usia-siswa') return child

        return {
          ...child,
          badgeContent: String(count),
          badgeClass: 'bg-error',
        }
      }),
    }
  })
})

const muatBadgeUsia = async () => {
  if (!isAdmin.value) return
  try {
    const params = new URLSearchParams()
    if ($semester?.semester_id) params.set('semester_id', $semester.semester_id)
    const res = await $api(`/monitoring/usia-siswa/count?${params.toString()}`)
    usiaOver20Count.value = Number(res?.count || 0)
  } catch {
    usiaOver20Count.value = 0
  }
}

const onUsiaCountEvent = e => {
  if (typeof e?.detail?.count === 'number') {
    usiaOver20Count.value = e.detail.count
  } else {
    muatBadgeUsia()
  }
}

onMounted(() => {
  muatBadgeUsia()
  window.addEventListener('usia-siswa-count-updated', onUsiaCountEvent)
})

onBeforeUnmount(() => {
  window.removeEventListener('usia-siswa-count-updated', onUsiaCountEvent)
})
</script>

<template>
  <VerticalNavLayout :nav-items="resolvedNavItems">
    <!-- 👉 navbar -->
    <template #navbar="{ toggleVerticalOverlayNavActive }">
      <div class="d-flex h-100 align-center">
        <IconBtn id="vertical-nav-toggle-btn" class="ms-n3 d-lg-none" @click="toggleVerticalOverlayNavActive(true)">
          <VIcon size="26" icon="tabler-menu-2" />
        </IconBtn>
        <h2 class="app-logo-title d-none d-md-block">{{ $sekolah?.nama }} | {{ $semester?.nama }}</h2>
        <VSpacer />
        <NavbarThemeSwitcher />
        <NavbarShortcuts class="me-1" />
        <UserProfile />
      </div>
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Footer -->
    <template #footer>
      <Footer />
    </template>
  </VerticalNavLayout>
</template>
