<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppIcon from './components/AppIcon.vue'
import GlobalDialogs from './components/GlobalDialogs.vue'
import OfflineNotice from './components/OfflineNotice.vue'
import { api } from './api'
import { errorDialog } from './dialogs'
import { homeOf, session, setRole } from './session'

const router = useRouter()
const navOpen = ref(false)

const navItems = computed(() => {
  switch (session.role) {
    case 'seller':
      return [
        { to: '/checklist', text: 'Checkliste' },
        { to: '/profile', text: 'Daten' },
        { to: '/items', text: 'Spiele' },
        { to: '/labels', text: 'Etiketten' },
        { to: '/handover', text: 'Abgabe' },
        { to: '/settlement', text: 'Abrechnung' },
      ]
    case 'admin':
      return [
        { to: '/sellers', text: 'Verkäufer' },
        { to: '/search', text: 'Spiele' },
        { to: '/fees', text: 'Gebühren' },
        { to: '/sales', text: 'Verkaufslog' },
        { to: '/cashpoints', text: 'Kassen' },
        { to: '/settings', text: 'Einstellungen' },
      ]
    default:
      return []
  }
})

/** the admin logged in as a seller: back to the administration */
async function backToAdmin(): Promise<void> {
  navOpen.value = false
  try {
    await api.backToAdmin()
    await setRole('admin')
    await router.push(homeOf('admin'))
  } catch {
    errorDialog()
  }
}

async function logout(): Promise<void> {
  navOpen.value = false
  try {
    await api.logout()
  } finally {
    setRole('guest')
    await router.push(homeOf('guest'))
  }
}
</script>

<template>
  <nav class="navbar navbar-expand-md navbar-dark bg-dark fixed-top">
    <div class="container-fluid">
      <RouterLink class="navbar-brand" :to="homeOf(session.role)">
        <AppIcon name="hive" :size="30" class="me-2" />
        sellhive.tealtoken.de
      </RouterLink>

      <button class="navbar-toggler" type="button" aria-controls="navbar" :aria-expanded="navOpen"
              aria-label="Navigation umschalten" @click="navOpen = !navOpen">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div id="navbar" class="collapse navbar-collapse" :class="{ show: navOpen }">
        <ul class="navbar-nav me-auto">
          <li v-for="item in navItems" :key="item.to" class="nav-item">
            <RouterLink class="nav-link" active-class="active" :to="item.to" @click="navOpen = false">
              {{ item.text }}
            </RouterLink>
          </li>
        </ul>
        <ul v-if="session.role !== 'guest'" class="navbar-nav">
          <li v-if="session.adminAsSeller" class="nav-item">
            <a class="nav-link cursor-pointer" title="Zurück in den Administrationsbereich" @click="backToAdmin">Admin</a>
          </li>
          <li class="nav-item">
            <a class="nav-link cursor-pointer" @click="logout">logout</a>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <!-- space between the content and the footer -->
  <main class="container pb-4">
    <!-- offline: only a notice and the login for the admin, who can still use all pages (also logged in as a seller) -->
    <RouterView v-if="session.config.online || session.role === 'admin' || session.adminAsSeller" />
    <OfflineNotice v-else />
  </main>

  <hr>
  <footer class="container">
    <p class="text-center">
      <small>
        <a href="https://www.netcup.de/">hosted by netcup.de</a>
        -
        <a href="https://getbootstrap.com/" target="_blank">used Bootstrap</a>
        -
        <a href="https://vuejs.org/" target="_blank">used Vue.js</a>
      </small>
    </p>
  </footer>

  <GlobalDialogs />
</template>
