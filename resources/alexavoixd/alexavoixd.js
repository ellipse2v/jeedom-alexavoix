'use strict';

// alexavoix daemon: keeps the Amazon session (alexa-remote2) and runs the voice commands sent by Jeedom.
//
// Jeedom -> daemon: HTTP on 127.0.0.1:<port>, JSON body, header "X-Apikey".
//   GET  /status     state of the Amazon session
//   GET  /devices    speaking devices (reloaded from Amazon)
//   GET  /volumes    { serial: volume }
//   GET  /routines   [{id, name}] routines of the Alexa app
//   GET  /sounds     [{id, name}] Amazon sound library
//   GET  /lists      [{id, name, type, items: [{id, name, version}]}] Alexa lists; POST /lists/add, /lists/remove {list, text}
//   GET  /smarthome  devices connected to Alexa (plugs, lights, sensors...)
//   POST /smarthome/state  {ids: [applianceId]} -> {applianceId: {power, brightness, ...}}
//   POST /smarthome/action {id, action, value?}
//   POST /action     {serial, action, text?, volume?, value?, when?}, see ACTIONS
// daemon -> Jeedom: POST JSON to <callback>?apikey=..., events "state", "devices", "volume", "player",
//   "notifications", "routines", "sounds", "lists", "status" (do not disturb, Bluetooth), "activity" (last dialogue).
// While connected, the player of each music device is read every minute and the alarms, reminders and timers every
// 5 minutes; only changes are posted.
//
// Login: without a valid cookie, alexa-remote2 opens its login proxy on <proxyip>:<proxyport>; the user signs in
// to Amazon through it once, the session (refresh token) is saved to <datadir>/cookie.json and renewed by the library.

const fs = require('fs');
const path = require('path');
const http = require('http');
const lib = require('./lib');

const ANNOUNCE_TITLE = 'Jeedom';
const LOCALE = 'fr-FR';
const RETRY_DELAY = 10 * 60 * 1000;
const PLAYER_POLL = 60 * 1000;
const NOTIFICATIONS_POLL = 5 * 60 * 1000;
// Players: every minute only the Echo that play (or just got a media command), all of them every 15 minutes.
const PLAYER_SWEEP = 15;
const LISTS_POLL = 15 * 60 * 1000;
// Jeedom waits 30 s for an answer; Amazon can hold a request much longer (rate limit: the library retries after 30-60 s).
const ACTION_TIMEOUT = 20 * 1000;

function createLogger(level) {
    const order = { debug: 0, info: 1, warning: 2, error: 3, none: 4 };
    const min = order[level] !== undefined ? order[level] : 1;
    const out = (lvl, msg) => {
        if (order[lvl] >= min) console.log(`[${new Date().toISOString()}][${lvl.toUpperCase()}] ${msg}`);
    };
    return {
        debug: (m) => out('debug', m),
        info: (m) => out('info', m),
        warning: (m) => out('warning', m),
        error: (m) => out('error', m),
    };
}

// The daemon logic, with its dependencies injected so the tests can run it against a fake Alexa library.
function createDaemon({ alexa, options, notify, store, log, setTimer = setTimeout, setRepeat = setInterval, now = () => new Date() }) {
    const state = { state: 'starting', message: '', loginUrl: '' };

    function setState(name, message = '', loginUrl = '') {
        if (state.state === name && state.message === message) return;
        state.state = name;
        state.message = message;
        state.loginUrl = loginUrl;
        log.info(`State: ${name}${message ? ' (' + message + ')' : ''}`);
        notify({ event: 'state', state: name, message, loginUrl });
    }

    function devices() {
        return lib.speakingDevices(alexa.serialNumbers);
    }

    function start() {
        const saved = store.load();
        const initOptions = Object.assign({}, options.alexa, {
            cookie: saved || undefined,
            formerRegistrationData: saved || undefined,
            logger: (m) => (/rate exceeded|Too many requests/i.test(m) ? log.warning('Amazon limite les demandes (trop de commandes d’affilée), nouvel essai dans 30 à 60 s')
                : log.debug(lib.redact(m))),
        });
        alexa.on('cookie', () => {
            if (alexa.cookieData) {
                store.save(alexa.cookieData);
                log.info('Amazon session saved');
            }
        });
        let retry = null;
        // Called again by the library after a login through the proxy and after each timed cookie refresh.
        const onInit = (err) => {
            if (err) {
                const msg = err.message || String(err);
                const m = /Please open (http:\/\/\S+)/.exec(msg);
                if (m) {
                    setState('login', 'Connexion Amazon requise', m[1]);
                    return;
                }
                setState('error', msg);
                if (!retry) {
                    retry = setTimer(() => {
                        retry = null;
                        log.info('Retrying the Amazon session');
                        alexa.init(initOptions, onInit);
                    }, RETRY_DELAY);
                }
                return;
            }
            setState('ok');
            notify({ event: 'devices', devices: devices() });
            startPolling();
        };
        alexa.init(initOptions, onInit);
    }

    function requireDevice(serial) {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        const dev = serial && alexa.find(serial);
        if (!dev) throw httpError(404, 'Appareil inconnu : ' + serial);
        return dev;
    }

    // Promise around a callback method of the Amazon library.
    function call(method, ...args) {
        return new Promise((resolve, reject) => {
            alexa[method](...args, (err, res) => (err ? reject(err) : resolve(res)));
        });
    }

    // Sends one node, or several in sequence, to a device.
    function sendNodes(serial, nodes) {
        const startNode = nodes.length === 1 ? nodes[0] : {
            '@type': 'com.amazon.alexa.behaviors.model.SerialNode',
            name: null,
            nodesToExecute: nodes,
        };
        return call('sendSequenceCommand', serial, { sequence: { '@type': 'com.amazon.alexa.behaviors.model.Sequence', startNode } });
    }

    function volumeNodes(serial, volume) {
        const v = lib.parseVolume(volume);
        return v === null ? [] : [alexa.createSequenceNode('volume', v, serial)];
    }

    // Echo devices behind a serial: the members of a speaker group, or the device itself.
    function targets(serial) {
        const d = devices().find((x) => x.serial === serial);
        return d && d.group && d.members.length ? d.members : [serial];
    }

    // One node running build(member) (a list of nodes, in sequence) on every member at the same time.
    function onMembers(serial, build) {
        const branches = targets(serial).map((m) => {
            const nodes = build(m);
            return nodes.length === 1 ? nodes[0] : { '@type': 'com.amazon.alexa.behaviors.model.SerialNode', name: null, nodesToExecute: nodes };
        });
        return branches.length === 1 ? branches[0] : { '@type': 'com.amazon.alexa.behaviors.model.ParallelNode', name: null, nodesToExecute: branches };
    }

    function requireText(text) {
        const clean = lib.cleanText(text);
        if (clean === '') throw httpError(400, 'Message vide');
        return clean;
    }

    // Runs build(member) after the optional volume on the device or on every member of a group, and reports the
    // new volume to Jeedom.
    async function withVolume(serial, volume, build) {
        await sendNodes(targets(serial)[0], [onMembers(serial, (m) => volumeNodes(m, volume).concat(build(m)))]);
        const v = lib.parseVolume(volume);
        if (v !== null) notify({ event: 'volume', serial, volume: v });
    }

    function announcementNode(text, target) {
        return lib.localizeAnnouncement(alexa.createSequenceNode('announcement', text, target), LOCALE, ANNOUNCE_TITLE);
    }

    // Plays a search phrase on a music service ("Joue ... sur Amazon Music"), in French.
    async function playSearch(serial, providerId, phrase) {
        const dev = requireDevice(serial);
        const operationPayload = {
            deviceType: dev.deviceType,
            deviceSerialNumber: dev.serialNumber,
            locale: LOCALE,
            customerId: dev.deviceOwnerCustomerId,
            musicProviderId: providerId,
            searchPhrase: phrase,
        };
        const validate = { type: 'Alexa.Music.PlaySearchPhrase', operationPayload: JSON.stringify(operationPayload) };
        const res = await new Promise((resolve, reject) => {
            alexa.httpsGet('/api/behaviors/operation/validate', (err, r) => (err ? reject(err) : resolve(r)),
                { method: 'POST', data: JSON.stringify(validate) });
        });
        if (!res || res.result !== 'VALID') throw httpError(400, 'Recherche refusée par Amazon : ' + phrase);
        const startNode = { '@type': 'com.amazon.alexa.behaviors.model.OpaquePayloadOperationNode', type: validate.type, operationPayload: res.operationPayload };
        await call('sendSequenceCommand', serial, { '@type': 'com.amazon.alexa.behaviors.model.Sequence', startNode });
    }

    let routines = [];
    async function loadRoutines() {
        routines = await call('getAutomationRoutines');
        const list = lib.routineList(routines);
        notify({ event: 'routines', routines: list });
        return list;
    }

    async function createNotification(serial, type, label, whenText) {
        const when = lib.parseWhen(whenText, now());
        if (!when) throw httpError(400, 'Heure invalide : « ' + (whenText || '') + ' » (HH:MM, AAAA-MM-JJ HH:MM ou +minutes)');
        const n = alexa.createNotificationObject(serial, type, label, when);
        if (!n) throw httpError(404, 'Appareil inconnu : ' + serial);
        await call('createNotification', n);
        setTimer(() => pollNotifications().catch(() => {}), 3000);
        return { when: lib.formatLocal(when) };
    }

    // Actions of POST /action. Each takes the request body; the device is already checked.
    const ACTIONS = {
        speak: (b) => {
            const parts = lib.splitSpeech(b.text);
            if (parts.length === 0) throw httpError(400, 'Message vide');
            return withVolume(b.serial, b.volume, (m) => parts.map((p) => alexa.createSequenceNode('speak', p, m)));
        },
        announce: async (b) => {
            const text = requireText(b.text);
            const members = targets(b.serial);
            const v = lib.parseVolume(b.volume);
            const nodes = v === null ? [] : [onMembers(b.serial, (m) => volumeNodes(m, v))];
            await sendNodes(members[0], nodes.concat([announcementNode(text, members.length > 1 ? members : members[0])]));
            if (v !== null) notify({ event: 'volume', serial: b.serial, volume: v });
        },
        ssml: (b) => {
            const text = String(b.text || '').trim();
            const ssml = text.startsWith('<speak>') ? text : '<speak>' + text + '</speak>';
            return withVolume(b.serial, b.volume, (m) => [alexa.createSequenceNode('ssml', ssml, m)]);
        },
        textCommand: (b) => withVolume(b.serial, b.volume, (m) => [alexa.createSequenceNode('textCommand', requireText(b.text), m)]),
        sound: (b) => {
            const id = String(b.value || '').trim();
            if (id === '') throw httpError(400, 'Aucun son choisi');
            return withVolume(b.serial, b.volume, (m) => [alexa.createSequenceNode('sound', id, m)]);
        },
        announceAll: (b) => {
            const all = devices().filter((d) => !d.group).map((d) => d.serial);
            return sendNodes(b.serial, [announcementNode(requireText(b.text), all)]);
        },
        push: (b) => sendNodes(b.serial, [alexa.createSequenceNode('notification', { title: ANNOUNCE_TITLE, text: requireText(b.text) }, b.serial)]),
        volume: (b) => {
            const v = lib.parseVolume(b.volume);
            if (v === null) throw httpError(400, 'Volume invalide : ' + b.volume);
            return withVolume(b.serial, v, () => []);
        },
        play: (b) => media(b.serial, 'play'),
        pause: (b) => media(b.serial, 'pause'),
        next: (b) => media(b.serial, 'next'),
        previous: (b) => media(b.serial, 'previous'),
        forward: (b) => media(b.serial, 'forward'),
        rewind: (b) => media(b.serial, 'rewind'),
        repeat: (b) => media(b.serial, 'repeat', b.value === 'on' || b.value === true),
        shuffle: (b) => media(b.serial, 'shuffle', b.value === 'on' || b.value === true),
        radio: async (b) => {
            const id = String(b.value || '').trim();
            if (!/^[sp]\d+$/.test(id)) throw httpError(400, 'Identifiant TuneIn invalide : ' + id + ' (ex. s6566)');
            await call('setTunein', b.serial, id, id.startsWith('p') ? 'program' : 'station');
            refreshPlayerSoon(b.serial);
        },
        music: async (b) => {
            await playSearch(b.serial, b.value || 'AMAZON_MUSIC', requireText(b.text));
            refreshPlayerSoon(b.serial);
        },
        routine: async (b) => {
            if (routines.length === 0) await loadRoutines();
            const r = routines.find((x) => x.automationId === b.value);
            if (!r) throw httpError(404, 'Routine inconnue : ' + b.value + ' (synchronisez les appareils)');
            await call('executeAutomationRoutine', targets(b.serial)[0], r);
        },
        reminder: (b) => createNotification(b.serial, 'Reminder', requireText(b.text), b.when),
        alarm: (b) => createNotification(b.serial, 'Alarm', null, b.when),
        deleteAlarms: async (b) => {
            const res = await call('getNotifications', false);
            const type = b.value === 'Reminder' ? 'Reminder' : 'Alarm';
            const list = ((res && res.notifications) || []).filter((n) => n.deviceSerialNumber === b.serial && n.type === type);
            for (const n of list) await call('deleteNotification', n);
            setTimer(() => pollNotifications().catch(() => {}), 3000);
            return { deleted: list.length };
        },
        dnd: async (b) => {
            await call('setDoNotDisturb', b.serial, b.value === 'on' || b.value === true);
            setTimer(() => pollStatus().catch(() => {}), 2000);
        },
        btConnect: async (b) => {
            const address = String(b.value || '').trim();
            if (address === '') throw httpError(400, 'Aucun appareil Bluetooth choisi');
            await call('connectBluetooth', b.serial, address);
            setTimer(() => pollStatus().catch(() => {}), 5000);
        },
        btDisconnect: async (b) => {
            const bt = lib.bluetoothBySerial(await call('getBluetooth', false))[b.serial];
            const connected = bt && bt.paired.find((d) => d.name === bt.connected);
            if (!connected) return { disconnected: 0 };
            await call('disconnectBluetooth', b.serial, connected.id);
            setTimer(() => pollStatus().catch(() => {}), 3000);
            return { disconnected: 1 };
        },
    };

    async function media(serial, command, value) {
        await call('sendCommand', serial, command, value);
        refreshPlayerSoon(serial);
    }

    async function action(body) {
        const fn = ACTIONS[body && body.action];
        if (!fn) throw httpError(400, 'Action inconnue : ' + (body && body.action));
        requireDevice(body.serial);
        return (await answerWithin(queued(body, () => fn(body)), body.action)) || {};
    }

    // Repeated clicks: Amazon throttles an account that sends several sequences at once. The actions of an Echo
    // run one after the other, and an action identical to one still pending is not sent again.
    const pendingActions = new Map();
    const deviceQueues = new Map();
    function queued(body, run) {
        const key = JSON.stringify(body);
        if (pendingActions.has(key)) {
            log.info(body.action + ': same command already pending, not sent again');
            return pendingActions.get(key);
        }
        const previous = deviceQueues.get(body.serial) || Promise.resolve();
        const p = previous.catch(() => {}).then(run);
        const tail = p.catch(() => {});
        pendingActions.set(key, p);
        deviceQueues.set(body.serial, tail);
        tail.then(() => {
            pendingActions.delete(key);
            if (deviceQueues.get(body.serial) === tail) deviceQueues.delete(body.serial);
        });
        return p;
    }

    // Answers Jeedom before its own timeout; the request to Amazon goes on and its late error is logged.
    function answerWithin(promise, what) {
        return new Promise((resolve, reject) => {
            let done = false;
            const timer = setTimer(() => {
                if (done) return;
                done = true;
                reject(httpError(504, 'Amazon ne répond pas (trop de demandes d’affilée ?) : ' + what + ' sera peut-être exécuté en retard'));
            }, ACTION_TIMEOUT);
            promise.then((r) => {
                if (done) return log.info(what + ': done late');
                done = true;
                clearTimeout(timer);
                resolve(r);
            }, (e) => {
                if (done) return log.warning(what + ' (late): ' + e.message);
                done = true;
                clearTimeout(timer);
                reject(e);
            });
        });
    }

    function reloadDevices() {
        if (state.state !== 'ok') return Promise.reject(httpError(503, 'Session Amazon non connectée (' + state.state + ')'));
        return new Promise((resolve) => {
            alexa.initDeviceState(() => {
                const all = Object.values(alexa.serialNumbers || {});
                const list = devices();
                log.info('Amazon devices: ' + all.length + ', speakers kept: ' + list.length
                    + ' (' + all.map((d) => (d.accountName || d.serialNumber) + ' [' + (d.deviceFamily || '?') + ']').join(', ') + ')');
                resolve(list);
            });
        });
    }

    async function volumes() {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        return lib.volumesBySerial(await call('getAllDeviceVolumes'));
    }

    // --- Polling: only changes are posted to Jeedom
    const lastPlayer = {};
    let lastNotifications = '';

    const playerState = {};
    const activeUntil = {};
    function playerActive(serial) {
        return ['PLAYING', 'BUFFERING'].includes(playerState[serial]) || (activeUntil[serial] || 0) > now().getTime();
    }

    async function pollPlayer(serial) {
        const p = lib.parsePlayer(await call('getPlayerInfo', serial));
        playerState[serial] = p.state;
        const json = JSON.stringify(p);
        if (lastPlayer[serial] !== json) {
            lastPlayer[serial] = json;
            notify({ event: 'player', serial, player: p });
        }
    }

    function refreshPlayerSoon(serial) {
        activeUntil[serial] = now().getTime() + 5 * 60 * 1000;
        setTimer(() => pollPlayer(serial).catch((e) => log.debug('Player ' + serial + ': ' + e.message)), 2500);
    }

    async function pollNotifications() {
        const list = devices().filter((d) => d.alarms || d.reminders).map((d) => d.serial);
        if (list.length === 0) return;
        const next = lib.nextNotifications(await call('getNotifications', false), list, now());
        const json = JSON.stringify(next);
        if (json !== lastNotifications) {
            lastNotifications = json;
            notify({ event: 'notifications', devices: next });
        }
    }

    let lastStatus = '';
    async function pollStatus() {
        const list = devices().filter((d) => !d.group);
        const dnd = lib.dndBySerial(await call('getDoNotDisturb'));
        const bt = list.some((d) => d.bluetooth) ? lib.bluetoothBySerial(await call('getBluetooth', false)) : {};
        const status = {};
        for (const d of list) {
            status[d.serial] = { dndinfo: dnd[d.serial] !== undefined ? dnd[d.serial] : 0 };
            if (d.bluetooth) {
                status[d.serial].bluetoothDevice = bt[d.serial] ? bt[d.serial].connected : '';
                status[d.serial].paired = bt[d.serial] ? bt[d.serial].paired : [];
            }
        }
        const json = JSON.stringify(status);
        if (json !== lastStatus) {
            lastStatus = json;
            notify({ event: 'status', devices: status });
        }
    }

    let sounds = [];
    async function loadSounds() {
        sounds = lib.soundList(await call('getRoutineSoundList'));
        notify({ event: 'sounds', sounds });
        return sounds;
    }

    // --- Alexa lists (shopping, to-do...)
    let lists = [];
    let lastLists = '';
    async function loadLists() {
        const raw = await call('getListsV2');
        const items = {};
        for (const l of Array.isArray(raw) ? raw : []) {
            if (l && l.listId && !l.archived) items[l.listId] = await call('getListItemsV2', l.listId, {});
        }
        lists = lib.alexaLists(raw, items);
        const json = JSON.stringify(lists);
        if (json !== lastLists) {
            lastLists = json;
            notify({ event: 'lists', lists });
        }
        return lists;
    }

    function listById(id) {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        const l = lists.find((x) => x.id === id);
        if (!l) throw httpError(404, 'Liste inconnue : ' + id);
        return l;
    }

    async function listAdd(body) {
        const l = listById(body && body.list);
        const text = lib.cleanText(body.text);
        if (text === '') throw httpError(400, 'Article vide');
        await call('addListItem', l.id, { value: text });
        return loadLists();
    }

    async function listRemove(body) {
        const l = listById(body && body.list);
        const item = lib.findListItem(l, body.text);
        if (!item) throw httpError(404, '« ' + body.text + ' » n’est pas dans la liste ' + l.name);
        await call('deleteListItem', l.id, item.id, { version: item.version });
        return loadLists();
    }

    let listsTimer = null;
    function reloadListsSoon() {
        if (listsTimer) return;
        listsTimer = setTimer(() => {
            listsTimer = null;
            loadLists().catch((e) => log.debug('Lists: ' + e.message));
        }, 3000);
    }

    // Real time events of Amazon (push connection): last dialogue, volume and player changes.
    let pushStarted = false;
    function startPush() {
        if (pushStarted || !options.activity) return;
        pushStarted = true;
        alexa.on('ws-device-activity', (a) => {
            const act = lib.parseActivity(a);
            if (act) notify(Object.assign({ event: 'activity' }, act));
        });
        alexa.on('ws-volume-change', (e) => {
            if (e && e.deviceSerialNumber && typeof e.volume === 'number') notify({ event: 'volume', serial: e.deviceSerialNumber, volume: e.volume });
        });
        for (const ev of ['ws-audio-player-state-change', 'ws-media-change']) {
            alexa.on(ev, (e) => { if (e && e.deviceSerialNumber) refreshPlayerSoon(e.deviceSerialNumber); });
        }
        alexa.on('ws-todo-change', () => reloadListsSoon());
        alexa.on('ws-connect', () => log.info('Real time connection to Amazon open'));
        alexa.on('ws-disconnect', (retries, msg) => log.info('Real time connection to Amazon closed: ' + (msg || '')));
        try {
            alexa.initPushConnection();
        } catch (e) {
            log.warning('Real time connection: ' + e.message);
        }
    }

    // --- Smart home devices connected to Alexa
    async function smarthomeList() {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        return lib.smarthomeDevices(await call('getSmarthomeDevicesV2'));
    }

    async function smarthomeState(body) {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        const ids = (body && Array.isArray(body.ids) ? body.ids : []).filter((x) => typeof x === 'string' && x);
        if (ids.length === 0) return {};
        return lib.smarthomeStates(await call('querySmarthomeDevices', ids, 'APPLIANCE'));
    }

    async function smarthomeAction(body) {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        const params = lib.smarthomeParameters(body && body.action, body && body.value);
        if (!body || !body.id || !params) throw httpError(400, 'Action invalide : ' + (body && body.action) + ' ' + (body && body.value !== undefined ? body.value : ''));
        const res = await call('executeSmarthomeDeviceAction', body.id, params);
        const err = res && Array.isArray(res.errors) && res.errors[0];
        if (err) throw httpError(502, 'Amazon : ' + (err.code || 'erreur') + (err.message ? ' (' + err.message + ')' : ''));
        return {};
    }

    let polling = false;
    function startPolling() {
        if (polling) return;
        polling = true;
        let tick = 0;
        const players = () => {
            if (state.state !== 'ok') return;
            const sweep = tick++ % PLAYER_SWEEP === 0;
            for (const d of devices().filter((x) => x.music && x.online && (sweep || playerActive(x.serial)))) {
                pollPlayer(d.serial).catch((e) => log.debug('Player ' + d.serial + ': ' + e.message));
            }
        };
        const notifications = () => {
            if (state.state !== 'ok') return;
            pollNotifications().catch((e) => log.debug('Notifications: ' + e.message));
            pollStatus().catch((e) => log.debug('Status: ' + e.message));
        };
        setRepeat(players, PLAYER_POLL);
        setRepeat(() => { if (state.state === 'ok') loadLists().catch((e) => log.debug('Lists: ' + e.message)); }, LISTS_POLL);
        loadLists().catch((e) => log.warning('Lists: ' + e.message));
        setRepeat(notifications, NOTIFICATIONS_POLL);
        players();
        notifications();
        loadRoutines().catch((e) => log.warning('Routines: ' + e.message));
        loadSounds().catch((e) => log.warning('Sounds: ' + e.message));
        startPush();
    }

    async function handle(method, url, body) {
        const route = method + ' ' + url.split('?')[0];
        switch (route) {
            case 'GET /status': return Object.assign({}, state);
            case 'GET /devices': return reloadDevices();
            case 'GET /volumes': return volumes();
            case 'GET /routines':
                if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
                return loadRoutines();
            case 'GET /sounds':
                if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
                return loadSounds();
            case 'GET /smarthome': return smarthomeList();
            case 'POST /smarthome/state': return smarthomeState(body);
            case 'POST /smarthome/action': return smarthomeAction(body);
            case 'POST /action': return action(body);
            case 'GET /lists':
                if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
                return loadLists();
            case 'POST /lists/add': return answerWithin(listAdd(body), 'listAdd');
            case 'POST /lists/remove': return answerWithin(listRemove(body), 'listRemove');
            default: throw httpError(404, 'Route inconnue : ' + route);
        }
    }

    return { start, handle, state };
}

function httpError(code, message) {
    const e = new Error(message);
    e.statusCode = code;
    return e;
}

function createServer(daemon, apikey, log) {
    return http.createServer((req, res) => {
        const reply = (code, data) => {
            res.writeHead(code, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify(data));
        };
        if (req.headers['x-apikey'] !== apikey) return reply(401, { error: 'Clé API invalide' });
        let raw = '';
        req.on('data', (c) => { raw += c; if (raw.length > 100000) req.destroy(); });
        req.on('end', async () => {
            let body = {};
            try {
                body = raw ? JSON.parse(raw) : {};
            } catch (e) {
                return reply(400, { error: 'JSON invalide' });
            }
            try {
                reply(200, { result: await daemon.handle(req.method, req.url, body) });
            } catch (e) {
                log.error(`${req.method} ${req.url}: ${e.message}`);
                reply(e.statusCode || 500, { error: e.message });
            }
        });
    });
}

function fileStore(file, log) {
    return {
        load() {
            try {
                return JSON.parse(fs.readFileSync(file, 'utf8'));
            } catch (e) {
                if (e.code !== 'ENOENT') log.warning(`Unreadable session file ${file}: ${e.message}`);
                return null;
            }
        },
        save(data) {
            fs.mkdirSync(path.dirname(file), { recursive: true });
            fs.writeFileSync(file + '.tmp', JSON.stringify(data), { mode: 0o600 });
            fs.renameSync(file + '.tmp', file);
        },
    };
}

function main() {
    const args = lib.parseArgs(process.argv.slice(2));
    const log = createLogger(args.loglevel || 'info');
    for (const k of ['apikey', 'callback', 'datadir', 'proxyip']) {
        if (!args[k]) {
            log.error(`Missing argument --${k}`);
            process.exit(1);
        }
    }
    const port = Number(args.port || 55066);
    const amazon = args.amazon || 'amazon.fr';
    if (args.pid) fs.writeFileSync(args.pid, String(process.pid));

    const notify = (data) => {
        const url = args.callback + (args.callback.includes('?') ? '&' : '?') + 'apikey=' + encodeURIComponent(args.apikey);
        fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) })
            .then((r) => { if (!r.ok) log.warning(`Jeedom callback answered ${r.status}`); })
            .catch((e) => log.warning(`Jeedom callback failed: ${e.message}`));
    };

    const AlexaRemote = require('alexa-remote2');
    const alexa = new AlexaRemote();
    const daemon = createDaemon({
        alexa,
        notify,
        log,
        store: fileStore(path.join(args.datadir, 'cookie.json'), log),
        options: {
            activity: args.activity !== '0',
            alexa: {
                amazonPage: amazon,
                alexaServiceHost: args.servicehost || 'alexa.' + amazon,
                acceptLanguage: 'fr-FR',
                proxyOnly: true,
                proxyOwnIp: args.proxyip,
                proxyPort: Number(args.proxyport || 3457),
                proxyListenBind: '0.0.0.0',
                proxyLogLevel: 'warn',
                deviceAppName: 'Jeedom alexavoix',
                formerDataStorePath: path.join(args.datadir, 'formerDataStore.json'),
                bluetooth: false,
                useWsMqtt: false,
                usePushConnection: false, // started by the daemon once connected (startPush)
                autoQueryActivityOnTrigger: args.activity !== '0',
            },
        },
    });

    const server = createServer(daemon, args.apikey, log);
    server.listen(port, '127.0.0.1', () => log.info(`alexavoix daemon listening on 127.0.0.1:${port}`));
    daemon.start();

    const stop = () => {
        log.info('Stopping');
        try { alexa.stop(); } catch (e) { /* already stopped */ }
        server.close();
        if (args.pid) fs.rmSync(args.pid, { force: true });
        process.exit(0);
    };
    process.on('SIGTERM', stop);
    process.on('SIGINT', stop);
}

if (require.main === module) main();

module.exports = { createDaemon, createServer, fileStore };
