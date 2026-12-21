# Cashpoint app

[← Overview](../README.md) · [Backend](../backend/README.md) · [Frontend](../frontend/README.md)

The cash register is an app of its own (`cashpoint/`): a web application that runs in every browser (the website
delivers it at `https://<website>/cashpoint/`, with its address filled in, see
[Production build & deployment](../README.md#production-build--deployment)), as Android app (Capacitor, APK) and as
Windows program (Electron, EXE; see [Packages](#packages)). It talks to the website through the
[cashpoint endpoints](../backend/README.md#cashpoint-connection) of the backend.

## Functions

The app is set up with the address of the website and the secret of its cashpoint (page *Kassen*), downloads all
items and sellers and keeps them on the device (IndexedDB), together with its own sales and acceptances (page
*Verlauf*: sums of cash and card, result of each sale and acceptance).

- **Selling**: scan or type the code of the label (`I211`, the prefix letter is optional), donation per item if the
  item accepts one, then *Bar* (amount to charge and change) or *Karte* (SumUp Solo of the cashpoint, see
  [Card payments with SumUp](../backend/README.md#card-payments-with-sumup-optional); only online). A barcode scanner
  that types like a keyboard works in the code field.
- **Scanning with the camera** (button *Scannen* on the pages *Verkauf* and *Annahme*): the camera reads the barcode
  (Code 39) of the labels, or a QR code with the same text, continuously; each label counts once while it stays in
  front of the camera (beep and vibration). At the acceptance a scanned label opens its seller. The decoder (ZXing as
  WebAssembly, `zxing-wasm`) is part of the app, the same in the browser and on Android, and works offline. The
  camera needs a secure origin: the Android app, `https://` or `localhost` in the browser.
- **Acceptance** (page *Annahme*, when the sellers hand over their items): choose the seller from the list (search
  by name or number); the page lists all items of the seller with the sum of their prices. The open items (not yet
  accepted, not sold) are all selected; items the seller did not bring are deselected, then *Spiele annehmen*
  (`confirm/transfer` of the selected items). Only accepted items cost a listing fee (see
  [Fees](../backend/README.md#fees)). Items without label according to the website are marked.
- **Search** (page *Suche*): all items of the device, searched by seller (number or name), item number or code,
  title, publisher or price, sortable by column, with their status (sales and acceptances queued offline count);
  the seller number shows the name as tooltip. *Aktualisieren* downloads the data again (online only).
- **Online** every sale goes directly to the website (`confirm/sold` with `client_sale_id`); the answer tells which
  items were sold, items not sold are listed and not charged. The data is downloaded again every 3 minutes and when an
  unknown code is scanned.
- **Offline mode**: if the website can not be reached (also during a sale), the app switches to the offline mode by
  itself. Cash sales are then checked with the data on the device (an item sold offline counts as sold) and queued.
  Every 15 seconds the app asks the website; as soon as it answers, the queued sales are sent (with `client_sale_id`
  and `sold_at`) and the app is online again. Items sold meanwhile at another cashpoint are shown as conflict in the
  history. The offline mode can also be switched on by hand (page *Einstellungen*), e.g. on a very slow connection.
- **Card payment**: the app starts the payment, shows "Bitte am Terminal bezahlen" and asks for the status every
  2 seconds until it is decided; it can be cancelled. If the connection breaks during a payment, the app keeps asking
  (the result must not get lost) and does not switch to cash.
- Acceptances use the same online / offline mode: offline they are queued and sent later (with `transfered_at`).
- Switching to another website or cashpoint and deleting the data of the device are refused while sales or
  acceptances are queued.
- The buttons have an icon on the left (self-drawn line icons in `src/icons.ts`, in the style of the website); on a
  narrow screen (below 576 px) only the icon is shown, the text stays as tooltip and for screen readers.

### Setup by QR code

On the page *Kassen* of the website the button with the QR icon of a cashpoint shows a QR code with JSON,
`{"type":"sell-hive-cashpoint","url":"<address of the backend>","secret":"<secret of the cashpoint>"}`, the address of
the backend (directory of the REST API) also shown below the QR code: in production the address of the website; the
dev server of the frontend proxies the API, so compose.yaml gives it `VITE_BACKEND_PUBLIC_URL`
(`http://localhost:8080`, see [frontend](../frontend/README.md#development)). On the page *Einstellungen* of the app,
*QR-Code scannen* (next to *Verbinden*) reads it, fills in address and secret (values already entered are replaced
without asking) and connects at once. The QR code contains the secret: show it only to the cash registers.

## Development

Starting the development environment and the local services are described in the
[overview](../README.md#development).

The cashpoint app is a Vue 3 application in TypeScript like the [frontend](../frontend/README.md), built with Vite;
Capacitor packs the build (`dist/`) into an Android app (`cashpoint/android/`, an Android Studio project), Electron
into a Windows program (`cashpoint/desktop/`).

| File / directory               | Content                                                                         |
|--------------------------------|---------------------------------------------------------------------------------|
| `src/api.ts`, `types.ts`       | calls of the cashpoint endpoints; unreachable website (network, timeout, 502–504) vs. error answers |
| `src/register.ts`              | the cashpoint: connection, online / offline mode, queue of the offline sales and acceptances, sync |
| `src/store.ts`                 | storage on the device (IndexedDB): items, sellers, sales, acceptances            |
| `src/cart.ts`                  | codes, rules of the cart and the acceptance (already sold / accepted), totals    |
| `src/scanner.ts`, `src/components/CodeScanner.vue` | camera scanner of the labels (Code 39, QR)          |
| `src/setupCode.ts`             | QR code of the page *Kassen* for the setup (address and secret as JSON)         |
| `src/icons.ts`, `src/components/IconLabel.vue` | icons of the buttons; icon and text, on a narrow screen only the icon |
| `src/views/`                   | *Annahme*, *Suche*, *Verkauf* (selling, card payment), *Verlauf*, *Einstellungen* |
| `capacitor.config.ts`          | app id (`org.sellhive.cashpoint`) and name of the Android app                    |
| `desktop/main.cjs`             | Windows program: window, scheme `app://` for the web app, camera permission      |

The container `cashpoint` runs the Vite dev server on http://localhost:5174. It has no proxy: the app calls the
website at the address entered in the app, e.g. `http://localhost:8080` (the `app` container), exactly like the
Android app (CORS, see [Cashpoint Connection](../backend/README.md#cashpoint-connection)). For a test with a real
cashpoint, create one on the page *Kassen*.

```
docker compose logs -f cashpoint                                                   # dev server log
docker compose run --rm --no-deps cashpoint npm test                               # unit tests (Vitest)
docker compose run --rm --no-deps cashpoint npm run build                          # type check + build into cashpoint/dist
docker compose run --rm --no-deps cashpoint npx cap sync android                   # copy the build into the Android project
```

The APK and the EXE are built by the run configuration **Package: Cashpoint App** (see [Packages](#packages)). For
debugging on a device, open `cashpoint/android` in Android Studio after `npm run build` and `npx cap sync android`
(both above). The apps load nothing from the internet except the website: all of it is in the APK / EXE.

- the website must be reachable over **HTTPS** from the Android app (Android blocks plain HTTP by default, and the
  WebView of Capacitor runs on `https://localhost`); for a test on a device against the dev environment use a tunnel
  with HTTPS or the browser of the device (http://<computer>:5174 works there, but only with the IP address: the Vite
  dev server refuses other host names); the camera scanner does not work there (no secure origin)
- Capacitor and its Android project are updated together (`npm install @capacitor/core@latest …` and
  `npx cap migrate`), not by Dependabot

## Packages

The run configuration **Package: Cashpoint App** (`scripts/package-cashpoint.ps1`, also without IntelliJ; `-SkipApk` /
`-SkipExe` to build only one) builds both packages in Docker, nothing else needs to be installed:

1. web app (`npm run build`) and `npx cap sync android` (container `cashpoint`)
2. **APK** and **AAB**: Gradle `assembleRelease bundleRelease` (container `cashpoint-android`, JDK and Android SDK,
   `docker/android`); the APK to install directly, the AAB (Android App Bundle) for the Google Play Console
3. **EXE**: the web app copied into `cashpoint/desktop/app`, Electron and electron-builder (container
   `cashpoint-desktop`, image `electronuserland/builder:wine`): a one-click installer for the user (no admin rights),
   with a start menu entry

Result: `cashpoint/release/sell-hive-kasse-<version>.apk`, `.aab` and `.exe` (not versioned), version `1.0.<number of
commits>` (Android needs a higher version code for an update). The first run takes a while (Android SDK, Gradle and
Electron are kept in Docker volumes for the next runs). The packages are distributed by hand (they are not uploaded
by the [deployment](../README.md#production-build--deployment)).

- **signing key of the APK**: created on the first run in `cashpoint/signing/` (`release.jks` and
  `keystore.properties` with alias and password; not versioned). **Keep a backup**: Android installs an update only
  if it is signed with the same key, otherwise the app has to be uninstalled first, which deletes its offline data
- **Google Play**: upload the AAB in the Play Console (new apps only as AAB, not APK). Use *Play App Signing*:
  Google signs the app for the devices, the key in `cashpoint/signing/` is the *upload key* (if it is lost, the
  upload key can be reset in the Play Console). Every upload needs a higher version code: commit before packaging
  (a second package of the same commit has the same version and is refused). For the cash registers of the
  organizer the track *Interner Test* is enough (up to 100 testers by e-mail address, almost no review); a public
  release needs the store listing, a privacy policy URL (the app uses the camera), the data safety form and the
  content rating, for a new personal developer account also a closed test (12 testers, 14 days)
- the EXE is not signed: Windows SmartScreen warns on the first start (*Weitere Informationen › Trotzdem
  ausführen*)
- the Windows program serves the web app from its own secure scheme `app://kasse/` (not `file://`) – the name `kasse`
  stays, the scheme is the origin of the offline data on the PC: offline storage
  and camera work as in the browser; the website must be reachable over HTTPS (or `http://localhost`)
- the build tools in `cashpoint/desktop/package.json` lift some indirect dependencies of electron-builder by npm
  `overrides` (tar, minimatch, semver) because of security advisories; remove them once electron-builder brings
  fixed versions itself
