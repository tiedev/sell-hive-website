<script setup lang="ts">
import AppIcon from './AppIcon.vue'
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { homeOf, session, setRole } from '../session'

// while the website is offline only the admin can log in (to switch it online again on the page "Einstellungen")
const router = useRouter()
const loginVisible = ref(false)
const login = reactive({ mail: '', password: '', remember: false })
const message = ref('')

async function doLogin(): Promise<void> {
  message.value = ''
  try {
    const result = await api.login(login.mail, login.password, login.remember)
    if (result.login && result.admin) {
      await setRole('admin')
      await router.push(homeOf('admin'))
    } else if (result.login) {
      // a seller: not while offline
      await api.logout()
      message.value = 'Solange die Seite offline ist, kann sich nur die Administration anmelden.'
    } else {
      message.value = 'Anmeldung fehlgeschlagen.'
    }
  } catch {
    message.value = 'Anmeldung fehlgeschlagen.'
  }
}
</script>

<template>
  <h2>Bremer Spiele-Tage – Flohmarkt</h2>
  <div class="alert alert-warning mt-4" role="alert">
    <h4 class="alert-heading">Offline<AppIcon name="warning" :size="32" class="float-end" /></h4>
    <p class="mb-0">Die Anwendung ist aktuell leider offline.</p>
  </div>

  <template v-if="session.role === 'guest'">
    <button v-if="!loginVisible" type="button" class="btn btn-link btn-sm px-0" @click="loginVisible = true">
      Anmeldung für die Administration
    </button>
    <form v-else class="card card-body" style="max-width: 24rem" novalidate @submit.prevent="doLogin">
      <h5 class="card-title">Anmeldung für die Administration</h5>
      <div class="mb-3">
        <input v-model="login.mail" type="text" class="form-control" placeholder="Login" title="Login:"
               autocomplete="username">
      </div>
      <div class="mb-3">
        <input v-model="login.password" type="password" class="form-control" placeholder="Passwort"
               title="Passwort:" autocomplete="current-password">
      </div>
      <div class="form-check mb-3">
        <input id="offlineRemember" v-model="login.remember" type="checkbox" class="form-check-input">
        <label class="form-check-label" for="offlineRemember">angemeldet bleiben</label>
      </div>
      <p v-if="message" class="text-danger small">{{ message }}</p>
      <button type="submit" class="btn btn-primary">einloggen</button>
    </form>
  </template>
</template>
