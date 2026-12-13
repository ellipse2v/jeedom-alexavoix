# CLAUDE.md — jeedom-alexavoix

Jeedom plugin `alexavoix` (PHP + Node daemon, standard Jeedom plugin layout, Jeedom 4.4+): makes Echo devices
speak (speak, announcement, volume). Replaces the commands used from the obsolete plugin `alexaapi`.

- UI text and user docs (`docs/fr_FR`) are French; code, comments and README are English.
- Amazon access goes through the npm package `alexa-remote2` (pinned `~8.2.1`: 9.x needs Node ≥ 22.19).
  Login only through its proxy page; the session file `data/cookie.json` holds tokens: never commit or log it.
- Keep the daemon logic testable: pure helpers in `lib.js`, `createDaemon` takes its dependencies.
  `node --test test/*.test.js` in `resources/alexavoixd`, `php tests/offline.php` at the root.
- Command logicalIds (`speak`, `announcement`, `volume`, `volume_state`, `online`, `refresh`) are used by
  scenarios: never rename them.
- Never write a local path of the user's PC in a committed file; repo-relative paths only.
