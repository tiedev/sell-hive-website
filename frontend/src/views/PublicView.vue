<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { errorDialog, infoDialog } from '../dialogs'
import { homeOf, session, setRole } from '../session'
import type { RegisterInput, RegisterResult } from '../types'

const router = useRouter()

// --- login -------------------------------------------------------------------------
const login = reactive({ mail: '', password: '' })
const loginFailed = ref(false)
const loginRemindVisible = ref(false)

async function doLogin(): Promise<void> {
  try {
    const result = await api.login(login.mail, login.password)
    if (result.login) {
      const role = result.admin ? 'admin' : 'seller'
      setRole(role)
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
const emptyRegistration = (): RegisterInput => ({ mail: '', firstName: '', lastName: '', limit: '', contract: false })
const register = reactive(emptyRegistration())
const registerResult = ref<RegisterResult | null>(null)

const registerMessages = {
  mailInvalid: 'E-Mail-Adresse ist nicht gültig.',
  mailExists: 'E-Mail-Adresse ist bereits registriert.',
  firstName: 'Vorname ist nicht gültig.',
  lastName: 'Nachname ist nicht gültig.',
  limit: 'Wunschkontingent muss zwischen 1 und 50 liegen.',
}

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

      <h2>15. Bremer Spiele-Tage – Flohmarkt</h2>

      <div v-if="session.config.displayTestModeInfo" class="alert alert-warning mt-4" role="alert">
        <h4 class="alert-heading">Testbetrieb<img src="img/icons/error.png" class="float-end" alt=""></h4>
        <p class="mb-0">
          Wir befinden uns aktuell im Testbetrieb, <strong>bis voraussichtlich 15.01.2025</strong>.<br>
          Nach Beendigung des Testbetriebs werden <strong>alle</strong> eingetragenen
          <strong>Daten und Accounts gelöscht</strong>!
        </p>
      </div>

      <p>
        Um Spiele auf dem Flohmarkt der 15. Bremer Spiele-Tage am 08. und 09. März 2025 zum Verkauf anzugeben
        sind folgende Schritte notwendig:
      </p>

      <ol>
        <li>Sich auf dieser Website <strong>registrieren</strong>.</li>
        <li>Alle <strong>Spiele eintragen</strong>.</li>
        <li><strong>Label drucken</strong> und auf die Spiele aufkleben.</li>
        <li>Dokumente zur Abgabe generieren.</li>
        <li><strong>Spiele</strong> am 07. März 2025 zwischen 16 und 18 Uhr <strong>abgeben</strong>.</li>
        <li>Die Bremer Spiele-Tage genießen.</li>
        <li>Erlös und nicht verkaufte Spiele am 09. März 2025 zwischen 18 und 19 Uhr abholen.</li>
      </ol>

      <p>Details:</p>

      <p>
        Die Daten werden nur im Zusammenhang mit dem Verkauf auf dem Flohmarkt der 15. Bremer Spiele-Tage
        genutzt. Alle Eingaben und Konten werden drei Monate nach der Veranstaltung gelöscht. Daher ist jedes
        Jahr eine neue Registrierung erforderlich.
      </p>

      <p>
        Im ersten Schritt musst Du Dich registrieren und dabei ein Wunschkontingent angeben. Es wird ein
        Passwort an die von Dir angegebene Mailadresse gesendet. Melde Dich dann mit der Mailadresse und dem
        Passwort an.
      </p>

      <p>
        Nach der ersten Anmeldung wird für Dich sofort ein Kontingent von 10 Spielen freigegeben. Möchtest Du
        später mehr Spiele abgeben, kannst Du ein neues Wunschkontingent anfragen. Je nach Verfügbarkeit
        erhältst Du eine Freigabe für weitere Spiele.<br>
        Für alle Freigaben gilt: Die Eingabe muss bis zum mitgeteilten Zeitpunkt erfolgen, anschließend sinkt
        die Freigabe auf die bis zu dem vorgegebenen Zeitpunkt eingegebene Anzahl an Spielen. Ein neues
        Kontingent kann dann erneut angefragt werden.
      </p>

      <p v-if="session.config.manyItemsMessage">
        <b>Da es bereits sehr viele Anmeldungen gibt, können wir gewünschte Kontingente leider nicht mehr
          sofort oder nur in kleinen Schritten freigeben. Das absolute Maximum je Person sind 20 Spiele.</b>
      </p>

      <p v-if="session.config.tooMuchItemsMessage">
        <b>Aufgrund der Vielzahl an Anmeldungen können wir leider keine weitere Erhöhung der Kontingente
          vornehmen. Sorry.</b>
      </p>

      <p>
        Dieses Verfahren ist verbindlich für alle Verkäufer*innen. Die richtig gekennzeichneten Spiele und
        weiteren Unterlagen sind am 07. März 2025 (Fr.) zwischen 16 und 18 Uhr in der Bremer VHS (Raum 103)
        abzugeben.<br>
        Am Samstag oder Sonntag ist eine Annahme nur nach Auslastung der Helfer möglich und somit eventuell mit
        Wartezeit verbunden.
      </p>

      <p>Bei Fragen kannst Du Dich an flohmarkt@bremerspieletage.de wenden.</p>

      <p>
        Weitere Informationen zum Flohmarkt und den Bremer Spiele-Tagen findest Du
        <a href="http://www.bremerspieletage.de/index.php/flohmarkt" target="_blank">hier</a>.
      </p>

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
          <button type="submit" class="btn btn-primary btn-sm me-1">einloggen</button>
          <button v-if="loginRemindVisible" type="button" class="btn btn-outline-secondary btn-sm"
                  @click="doRemind(login.mail)">Passwort zusenden?</button>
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
            <input v-model="register.firstName" type="text" class="form-control"
                   :class="registerState('firstName')" placeholder="Vorname" title="Vorname:"
                   autocomplete="given-name">
            <span class="invalid-feedback">{{ registerMessages.firstName }}</span>
          </div>
          <div class="mb-3">
            <input v-model="register.lastName" type="text" class="form-control" :class="registerState('lastName')"
                   placeholder="Nachname" title="Nachname:" autocomplete="family-name">
            <span class="invalid-feedback">{{ registerMessages.lastName }}</span>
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
