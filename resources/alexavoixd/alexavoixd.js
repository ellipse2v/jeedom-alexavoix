'use strict';

// alexavoix daemon: keeps the Amazon session (alexa-remote2) and runs the voice commands sent by Jeedom.
//
// Jeedom -> daemon: HTTP on 127.0.0.1:<port>, JSON body, header "X-Apikey".
//   GET  /status                       state of the Amazon session
//   GET  /devices                      speaking devices (reloaded from Amazon)
//   GET  /volumes                      { serial: volume }
//   POST /speak    {serial, text, volume?}
//   POST /announce {serial, text, volume?}
//   POST /volume   {serial, volume}
// daemon -> Jeedom: POST JSON to <callback>?apikey=..., events "state", "devices", "volume".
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
function createDaemon({ alexa, options, notify, store, log, setTimer = setTimeout }) {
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
            logger: (m) => log.debug(lib.redact(m)),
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
        };
        alexa.init(initOptions, onInit);
    }

    function requireDevice(serial) {
        if (state.state !== 'ok') throw httpError(503, 'Session Amazon non connectée (' + state.state + ')');
        const dev = serial && alexa.find(serial);
        if (!dev) throw httpError(404, 'Appareil inconnu : ' + serial);
        return dev;
    }

    // Sends one node, or several in sequence, to a device.
    function sendNodes(serial, nodes) {
        const startNode = nodes.length === 1 ? nodes[0] : {
            '@type': 'com.amazon.alexa.behaviors.model.SerialNode',
            name: null,
            nodesToExecute: nodes,
        };
        const sequence = { sequence: { '@type': 'com.amazon.alexa.behaviors.model.Sequence', startNode } };
        return new Promise((resolve, reject) => {
            alexa.sendSequenceCommand(serial, sequence, (err) => (err ? reject(err) : resolve()));
        });
    }

    function volumeNodes(serial, volume) {
        const v = lib.parseVolume(volume);
        return v === null ? [] : [alexa.createSequenceNode('volume', v, serial)];
    }

    async function speak({ serial, text, volume }) {
        requireDevice(serial);
        const parts = lib.splitSpeech(text);
        if (parts.length === 0) throw httpError(400, 'Message vide');
        const nodes = volumeNodes(serial, volume).concat(parts.map((p) => alexa.createSequenceNode('speak', p, serial)));
        await sendNodes(serial, nodes);
        if (lib.parseVolume(volume) !== null) notify({ event: 'volume', serial, volume: lib.parseVolume(volume) });
        return { parts: parts.length };
    }

    async function announce({ serial, text, volume }) {
        requireDevice(serial);
        const clean = lib.cleanText(text);
        if (clean === '') throw httpError(400, 'Message vide');
        const node = lib.localizeAnnouncement(alexa.createSequenceNode('announcement', clean, serial), LOCALE, ANNOUNCE_TITLE);
        await sendNodes(serial, volumeNodes(serial, volume).concat([node]));
        if (lib.parseVolume(volume) !== null) notify({ event: 'volume', serial, volume: lib.parseVolume(volume) });
        return {};
    }

    async function setVolume({ serial, volume }) {
        requireDevice(serial);
        const v = lib.parseVolume(volume);
        if (v === null) throw httpError(400, 'Volume invalide : ' + volume);
        await sendNodes(serial, volumeNodes(serial, v));
        notify({ event: 'volume', serial, volume: v });
        return { volume: v };
    }

    function reloadDevices() {
        if (state.state !== 'ok') return Promise.reject(httpError(503, 'Session Amazon non connectée (' + state.state + ')'));
        return new Promise((resolve) => {
            alexa.initDeviceState(() => resolve(devices()));
        });
    }

    function volumes() {
        if (state.state !== 'ok') return Promise.reject(httpError(503, 'Session Amazon non connectée (' + state.state + ')'));
        return new Promise((resolve, reject) => {
            alexa.getAllDeviceVolumes((err, res) => (err ? reject(err) : resolve(lib.volumesBySerial(res))));
        });
    }

    async function handle(method, url, body) {
        const route = method + ' ' + url.split('?')[0];
        switch (route) {
            case 'GET /status': return Object.assign({}, state);
            case 'GET /devices': return reloadDevices();
            case 'GET /volumes': return volumes();
            case 'POST /speak': return speak(body);
            case 'POST /announce': return announce(body);
            case 'POST /volume': return setVolume(body);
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
                usePushConnection: false,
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
