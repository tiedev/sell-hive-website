// Windows program of the cashpoint app: the same web app (built from cashpoint/, copied into app/) in Electron.
// It is served from the secure scheme app:// (not file://): IndexedDB, localStorage and the camera work as in the
// browser over https, and the website sees the calls with CORS like those of the Android app.
const { app, BrowserWindow, net, protocol, session, shell } = require('electron')
const path = require('node:path')
const { pathToFileURL } = require('node:url')

const ROOT = path.join(__dirname, 'app')
const START = 'app://kasse/index.html'

protocol.registerSchemesAsPrivileged([
  { scheme: 'app', privileges: { standard: true, secure: true, supportFetchAPI: true, corsEnabled: true, stream: true } },
])

// one window: a second start brings the running one to the front
if (!app.requestSingleInstanceLock()) {
  app.quit()
}

let window = null

function serveApp(request) {
  const { pathname } = new URL(request.url)
  const file = path.normalize(path.join(ROOT, decodeURIComponent(pathname)))
  if (file !== ROOT && !file.startsWith(ROOT + path.sep)) {
    return new Response('forbidden', { status: 403 })
  }
  return net.fetch(pathToFileURL(file === ROOT ? path.join(ROOT, 'index.html') : file).toString())
}

function createWindow() {
  window = new BrowserWindow({
    width: 1200,
    height: 850,
    minWidth: 360,
    minHeight: 500,
    autoHideMenuBar: true,
    title: 'Sell-Hive Kasse',
    webPreferences: { contextIsolation: true, sandbox: true, nodeIntegration: false },
  })
  // links to other pages open in the browser, not in the program
  window.webContents.setWindowOpenHandler(({ url }) => {
    if (/^https?:/.test(url)) {
      shell.openExternal(url)
    }
    return { action: 'deny' }
  })
  window.webContents.on('will-navigate', (event, url) => {
    if (!url.startsWith('app://kasse/')) {
      event.preventDefault()
    }
  })
  window.loadURL(START)
}

app.on('second-instance', () => {
  if (window) {
    if (window.isMinimized()) {
      window.restore()
    }
    window.focus()
  }
})

app.whenReady().then(() => {
  protocol.handle('app', serveApp)
  // camera for scanning the labels; nothing else (no notifications, location, ...)
  const allowed = (permission) => permission === 'media'
  session.defaultSession.setPermissionRequestHandler((_contents, permission, callback) => callback(allowed(permission)))
  session.defaultSession.setPermissionCheckHandler((_contents, permission) => allowed(permission))
  createWindow()
})

app.on('window-all-closed', () => app.quit())
