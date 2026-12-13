# CLAUDE.md — jeedom-alexavoix

Jeedom plugin `alexavoix` (PHP + Node daemon, standard Jeedom plugin layout, Jeedom 4.4+): replaces the obsolete
plugins `alexaapi` and `alexaamazonmusic` (speech, announcements, volume, music player, radio, routines, reminders,
alarms).

- UI text and user docs (`docs/fr_FR`) are French; code, comments and README are English.
- Amazon access goes through the npm package `alexa-remote2` (pinned `~8.2.1`: 9.x needs Node ≥ 22.19).
  Login only through its proxy page; the session file `data/cookie.json` holds tokens: never commit or log it.
- Keep the daemon logic testable: pure helpers in `lib.js`, `createDaemon` takes its dependencies.
  `node --test test/*.test.js` in `resources/alexavoixd`, `php tests/offline.php` at the root.
- Command logicalIds are those of `alexaapi` (`speak`, `announcement`, `volume`, `volumeinfo`, `onLine`, `routine`,
  `whennextalarminfo`...) so users can switch; they are used by scenarios: never rename them. The list is
  `alexavoixDefs::commands()`; a command with `cap` is only created on Echo devices with that capability.
- Never write a local path of the user's PC in a committed file; repo-relative paths only.
