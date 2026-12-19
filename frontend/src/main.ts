import { createApp } from 'vue'
import 'bootstrap/dist/css/bootstrap.min.css'
import './style.css'
import App from './App.vue'
import { router } from './router'
import { homeOf, loadSession, session } from './session'
import { setForbiddenHandler } from './api'

// session expired (e.g. logged out in another tab): back to the start page
setForbiddenHandler(() => {
  if (session.role !== 'guest') {
    session.role = 'guest'
    router.push(homeOf('guest'))
  }
})

const app = createApp(App)

loadSession()
  .catch((error) => {
    console.error('loading session failed', error)
    session.config.online = false
    session.loaded = true
  })
  .then(() => {
    app.use(router)
    app.mount('#app')
  })
