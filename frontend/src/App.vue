<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import GlobalDialogs from './components/GlobalDialogs.vue'
import { api } from './api'
import { homeOf, session, setRole } from './session'

const router = useRouter()
const navOpen = ref(false)

const navItems = computed(() => {
  switch (session.role) {
    case 'seller':
      return [
        { to: '/profile', text: 'Meine Daten' },
        { to: '/items', text: 'Spiele' },
        { to: '/labels', text: 'Etiketten' },
        { to: '/handover', text: 'Abgabe' },
        { to: '/settlement', text: 'Abrechnung' },
      ]
    case 'admin':
      return [
        { to: '/sellers', text: 'Verkäufer' },
        { to: '/search', text: 'Suche' },
        { to: '/fees', text: 'Gebühren' },
        { to: '/sales', text: 'Verkaufslog' },
        { to: '/settings', text: 'Einstellungen' },
      ]
    default:
      return []
  }
})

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
        <img src="img/logo/brand.png" width="30" height="30" class="d-inline-block align-top me-2" alt="">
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
          <li class="nav-item">
            <a class="nav-link cursor-pointer" @click="logout">logout</a>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <main class="container">
    <RouterView v-if="session.config.online" />

    <template v-else>
      <h2>Bremer Spiele-Tage – Flohmarkt</h2>
      <div class="alert alert-warning mt-4" role="alert">
        <h4 class="alert-heading">Offline<img src="img/icons/error.png" class="float-end" alt=""></h4>
        <p class="mb-0">Die Anwendung ist aktuell leider offline.</p>
      </div>
    </template>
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
        -
        <a href="http://www.fatcow.com/free-icons" target="_blank">used FatCow Icons</a>
        -
        <a href="https://www.designevo.com/" title="Free Online Logo Maker" target="_blank">used DesignEvo</a>
      </small>
    </p>
  </footer>

  <GlobalDialogs />
</template>
