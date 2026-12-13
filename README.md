# Alexa Voix — Jeedom plugin for Amazon Echo (Alexa-API replacement)

> **FR** — Plugin Jeedom gratuit et open source pour piloter les enceintes Amazon Echo / Alexa : faire parler Alexa,
> annonces, notifications, volume, musique (Amazon Music, Spotify, radios TuneIn), routines, rappels, alarmes,
> groupes multiroom, Ne pas déranger, Bluetooth et appareils connectés à Alexa. Remplace les plugins Alexa-API
> (`alexaapi`) et Alexa - Amazon Music (`alexaamazonmusic`), sans cookie à recopier : connexion unique sur la page
> d'Amazon, session renouvelée automatiquement. Compatible Jeedom 4.4 et Debian 12.
> Documentation : [docs/fr_FR/index.md](docs/fr_FR/index.md).

![Echo widget](docs/images/widget.png)

Jeedom plugin (id `alexavoix`) that replaces the unmaintained plugins Alexa-API (`alexaapi`) and
Alexa - Amazon Music (`alexaamazonmusic`): speech, announcements, voice commands, volume, music player (Amazon Music
and other services, TuneIn radios), routines, reminders and alarms. Commands keep the logicalIds and names of
Alexa-API. It runs on Jeedom 4.4 / Debian 12 with the Node.js version installed by the Jeedom core.

The Amazon session is handled by [alexa-remote2](https://github.com/Apollon77/alexa-remote) (maintained, used by
ioBroker): the user signs in once through the login page opened by the daemon, the refresh token is saved in the
plugin `data/` folder and renewed by the library. No cookie to copy by hand.

The user documentation is in French: [docs/fr_FR/index.md](docs/fr_FR/index.md).

## Layout

| Path | Content |
| --- | --- |
| `resources/alexavoixd/alexavoixd.js` | Node daemon: Amazon session, HTTP API on 127.0.0.1 for Jeedom, events posted back to Jeedom. |
| `resources/alexavoixd/lib.js` | Pure helpers of the daemon (text cleaning and splitting, devices, volumes). |
| `resources/alexavoixd/test/` | Daemon tests with a fake Alexa library (`node --test`). |
| `core/class/alexavoix.class.php` | Daemon start/stop, equipments (one per Echo), commands, events, `cron30` volume refresh. |
| `core/php/alexavoixDefs.php` | Command definitions and request bodies, no Jeedom dependency. |
| `core/php/jeeAlexavoix.php` | Endpoint called by the daemon (API key of the plugin). |
| `core/ajax/alexavoix.ajax.php` | Session state, device sync, forget the Amazon session. |
| `core/php/alexavoixWidget.php`, `core/template/` | Echo widget (speak / announce field, player, volume, next alarms). |
| `desktop/`, `plugin_info/` | Equipment page, configuration page, `info.json`, `packages.json` (npm dependencies), icon. |
| `tests/offline.php` | PHP tests with an in-memory Jeedom stub and a fake daemon. |

## Daemon API

Jeedom calls `http://127.0.0.1:<port>` (default 55066) with the header `X-Apikey` (plugin API key):

| Request | Body | Result |
| --- | --- | --- |
| `GET /status` | | `{state, message, loginUrl}`, state `starting`, `login`, `ok` or `error` |
| `GET /devices` | | speaking devices `[{serial, name, family, type, online}]` |
| `GET /volumes` | | `{serial: volume}` |
| `GET /routines` | | `[{id, name}]` |
| `GET /sounds` | | `[{id, name}]` Amazon sound library |
| `GET /smarthome` | | smart home devices connected to Alexa `[{id, applianceId, name, category, manufacturer, actions}]` |
| `POST /smarthome/state` | `{ids: [applianceId]}` | `{applianceId: {power, brightness, percentage, temperature, targetSetpoint, detection, reachable, range}}` |
| `POST /smarthome/action` | `{id, action, value?}` | `turnOn`, `turnOff`, `setBrightness`, `setPercentage`, `setTargetTemperature` |
| `POST /action` | `{serial, action, text?, volume?, value?, when?}` | actions: `speak`, `announce`, `ssml`, `textCommand`, `announceAll`, `push`, `volume`, `play`, `pause`, `next`, `previous`, `forward`, `rewind`, `repeat`, `shuffle`, `radio`, `music`, `routine`, `reminder`, `alarm`, `deleteAlarms`, `sound`, `dnd`, `btConnect`, `btDisconnect`. On a speaker group (WHA) speech, sounds and volume run on every member |

The daemon posts `{"event": "state" | "devices" | "volume" | "player" | "notifications" | "routines" | "sounds" | "status" | "activity", ...}` to
`core/php/jeeAlexavoix.php`. While connected it reads the player of each music device every minute and the alarms,
reminders, timers, do not disturb and Bluetooth every 5 minutes, and posts only changes. With `--activity 1` it also
opens the Amazon push connection (last dialogue, volume and player changes in real time).

## Tests

```bash
php tests/offline.php
cd resources/alexavoixd && npm install && npm test
```

## Licence

AGPL-3.0, see [LICENSE](LICENSE).

## Icons

- Plugin icon: "speakerphone" from [Tabler Icons](https://tabler.io/icons) (MIT licence, © Paweł Kuna), white on a
  blue disc.
- Command and page icons: [Font Awesome Free 5](https://fontawesome.com/license/free) (icons CC BY 4.0), shipped with
  Jeedom. No brand icon is used.
