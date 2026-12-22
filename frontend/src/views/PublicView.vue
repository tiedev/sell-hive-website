<script setup lang="ts">
import AppIcon from '../components/AppIcon.vue'
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { errorDialog, infoDialog } from '../dialogs'
import { homeOf, session, setRole } from '../session'
import type { IconName } from '../icons'
import type { RegisterInput, RegisterResult } from '../types'

const router = useRouter()

// notices of the admin below the title (page "Einstellungen"), shown when switched on and not empty
const notices = computed(() => [
  { show: session.config.noticeError, html: session.config.noticeErrorText, box: 'alert-danger', icon: 'error' },
  { show: session.config.noticeWarning, html: session.config.noticeWarningText, box: 'alert-warning', icon: 'warning' },
  { show: session.config.noticeSuccess, html: session.config.noticeSuccessText, box: 'alert-success', icon: 'success' },
  { show: session.config.noticeInfo, html: session.config.noticeInfoText, box: 'alert-info', icon: 'info' },
].filter((notice) => notice.show && notice.html !== '') as { html: string; box: string; icon: IconName }[])

// --- login -------------------------------------------------------------------------
const login = reactive({ mail: '', password: '', remember: false })
const loginFailed = ref(false)
const loginRemindVisible = ref(false)
const rememberTitle = 'Nur auf eigenen Geräten: Du bleibst in diesem Browser angemeldet, bis Du Dich abmeldest oder '
  + 'die gespeicherte Anmeldung abläuft.'

async function doLogin(): Promise<void> {
  try {
    const result = await api.login(login.mail, login.password, login.remember)
    if (result.login) {
      const role = result.admin ? 'admin' : 'seller'
      await setRole(role)
      await router.push(homeOf(role))
    } else {
      loginFailed.value = true
      loginRemindVisible.value = result.mail === 'valid'
    }
  } catch {
    loginFailed.value = true
  }
}

// --- password reminder ---------------------------------------------------------------
async function doRemind(mail: string): Promise<void> {
  try {
    const result = await api.remind(mail)
    if (result.mailed) {
      infoDialog('Passwort-Erinnerung',
        'Deine neuen Zugangsdaten wurden erfolgreich versandt. Prüfe bitte Dein Postfach und ggf. den Spam-Ordner.')
    } else {
      infoDialog('Passwort-Erinnerung',
        'Leider gab es ein Problem beim Versand der neuen Zugangsdaten. Die Benutzerkonten aus dem letzten Jahr ' +
        'wurden gelöscht. Du musst Dich also neu registrieren, falls Du dies noch nicht wieder gemacht hast. ' +
        'Ansonsten wende Dich bitte an folgende E-Mail-Adresse: sellhive@tealtoken.de')
    }
  } catch {
    errorDialog()
  }
}

// --- registration -------------------------------------------------------------------------
const emptyRegistration = (): RegisterInput => ({ mail: '', limit: '', contract: false })
const register = reactive(emptyRegistration())
const registerResult = ref<RegisterResult | null>(null)

const registerMessages = computed(() => ({
  mailInvalid: 'E-Mail-Adresse ist nicht gültig.',
  mailExists: 'E-Mail-Adresse ist bereits registriert.',
  // maximum: setting of the admin
  limit: `Wunschkontingent muss zwischen 1 und ${session.config.sellerLimitMaxStep} liegen.`,
}))

/** bootstrap validation class of a registration field after a failed registration */
function registerState(field: keyof RegisterInput): string {
  if (!registerResult.value) {
    return ''
  }
  return registerResult.value[field] ? 'is-invalid' : 'is-valid'
}

async function doRegister(): Promise<void> {
  try {
    const result = await api.register({ ...register })
    if (result.valid) {
      registerResult.value = null
      Object.assign(register, emptyRegistration())
      if (result.mailed) {
        infoDialog('Herzlich willkommen!',
          'Deine Zugangsdaten wurden erfolgreich versandt. Prüfe bitte Dein Postfach und ggf. den Spam-Ordner.')
      } else {
        infoDialog('Herzlich willkommen!',
          'Dein Benutzerkonto wurde erfolgreich angelegt. Leider gab es aber ein Problem beim Versenden der ' +
          'Zugangsdaten. Führe bitte einmal die Passwort-Erinnerung aus, indem Du Dich mit Deiner E-Mail-Adresse ' +
          'und ohne Passwort anmeldest und dann den erscheinenden Button drückst.')
      }
    } else {
      registerResult.value = result
    }
  } catch {
    errorDialog()
  }
}
</script>

<template>
  <div class="row">
    <div class="col-md-8">

      <h2>{{ session.config.startTitle }}</h2>

      <!-- texts of the admin (page "Einstellungen"): HTML cleaned by the backend with a whitelist (HtmlSanitizer) -->
      <!-- icon on the left, the text in its own column next to it -->
      <div v-for="notice in notices" :key="notice.box" class="alert d-flex gap-3 mt-4" :class="notice.box" role="alert">
        <AppIcon :name="notice.icon" :size="32" />
        <div class="rich-text flex-grow-1" v-html="notice.html" />
      </div>
      <div class="rich-text" v-html="session.config.startText" />

    </div>
    <div class="col-md-4">

      <div class="card border-dark mb-3">
        <h4 class="card-header border-dark text-white bg-primary">Login</h4>
        <form class="card-body" novalidate @submit.prevent="doLogin">
          <div class="mb-3">
            <input v-model="login.mail" type="email" class="form-control" :class="{ 'is-invalid': loginFailed }"
                   placeholder="E-Mail" title="E-Mail:" autocomplete="username">
          </div>
          <div class="mb-3">
            <input v-model="login.password" type="password" class="form-control"
                   :class="{ 'is-invalid': loginFailed }" placeholder="Passwort" title="Passwort:"
                   autocomplete="current-password">
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="submit" class="btn btn-primary btn-sm">einloggen</button>
            <button v-if="loginRemindVisible" type="button" class="btn btn-outline-secondary btn-sm"
                    @click="doRemind(login.mail)">Passwort zusenden?</button>
            <div class="form-check ms-auto mb-0" :title="rememberTitle">
              <input id="loginRemember" v-model="login.remember" type="checkbox" class="form-check-input">
              <label class="form-check-label" for="loginRemember">angemeldet bleiben</label>
            </div>
          </div>
        </form>
      </div>

      <div class="card border-dark">
        <h4 class="card-header border-dark text-white bg-success">Registrieren</h4>
        <form v-if="session.config.enableRegistration" class="card-body" novalidate @submit.prevent="doRegister">
          <div class="mb-3">
            <input v-model="register.mail" type="email" class="form-control" :class="registerState('mail')"
                   placeholder="E-Mail" title="E-Mail:" autocomplete="email">
            <span class="invalid-feedback">
              {{ registerResult?.mail === 'exists' ? registerMessages.mailExists : registerMessages.mailInvalid }}
            </span>
          </div>
          <div class="mb-3">
            <input v-model="register.limit" type="text" inputmode="numeric" class="form-control"
                   :class="registerState('limit')" placeholder="Wunschkontingent" title="Wunschkontingent:">
            <span class="invalid-feedback">{{ registerMessages.limit }}</span>
          </div>
          <div class="mb-3 form-check">
            <input id="registerContract" v-model="register.contract" type="checkbox" class="form-check-input"
                   :class="registerState('contract')">
            <label class="form-check-label" for="registerContract">
              <a href="data/Flohmarkt-Datenblatt_und_Beleg.pdf" target="_blank">Vertrag</a> gelesen und akzeptiert
            </label>
          </div>
          <button type="submit" class="btn btn-success btn-sm me-1">anmelden</button>
          <button v-if="registerResult?.mail === 'exists'" type="button" class="btn btn-outline-secondary btn-sm"
                  @click="doRemind(register.mail)">Passwort zusenden?</button>
        </form>
        <div v-else class="card-body">
          Für dieses Jahr sind leider keine weiteren Anmeldungen mehr möglich. Sorry.
        </div>
      </div>

    </div>
  </div>
</template>
