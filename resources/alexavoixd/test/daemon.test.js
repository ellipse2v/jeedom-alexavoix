'use strict';

const test = require('node:test');
const assert = require('node:assert');
const lib = require('../lib');
const { createDaemon } = require('../alexavoixd');

test('splitSpeech keeps short texts and cleans them', () => {
    assert.deepStrictEqual(lib.splitSpeech('  Bonjour <b>Sylvain</b>\n ça va ? '), ['Bonjour Sylvain ça va ?']);
    assert.deepStrictEqual(lib.splitSpeech(''), []);
    assert.deepStrictEqual(lib.splitSpeech(null), []);
});

test('splitSpeech cuts at sentence ends, then commas, then spaces', () => {
    const a = 'A'.repeat(200) + '. ' + 'B'.repeat(100) + '.';
    assert.deepStrictEqual(lib.splitSpeech(a), ['A'.repeat(200) + '.', 'B'.repeat(100) + '.']);
    const b = 'x'.repeat(240) + ', ' + 'y'.repeat(30);
    assert.deepStrictEqual(lib.splitSpeech(b), ['x'.repeat(240) + ',', 'y'.repeat(30)]);
    const words = Array(100).fill('mot').join(' '); // 399 characters, no punctuation
    const parts = lib.splitSpeech(words);
    assert.strictEqual(parts.length, 2);
    assert.ok(parts.every((p) => p.length <= lib.SPEAK_MAX && !p.startsWith(' ') && !p.endsWith(' ')));
    assert.strictEqual(parts.join(' '), words);
    const long = 'z'.repeat(600);
    assert.deepStrictEqual(lib.splitSpeech(long).map((p) => p.length), [250, 250, 100]);
});

test('parseVolume', () => {
    assert.strictEqual(lib.parseVolume('40'), 40);
    assert.strictEqual(lib.parseVolume(' 7 % '), 7);
    assert.strictEqual(lib.parseVolume(100), 100);
    assert.strictEqual(lib.parseVolume(0), 0);
    assert.strictEqual(lib.parseVolume('101'), null);
    assert.strictEqual(lib.parseVolume('fort'), null);
    assert.strictEqual(lib.parseVolume(''), null);
    assert.strictEqual(lib.parseVolume(undefined), null);
});

test('parseArgs', () => {
    assert.deepStrictEqual(lib.parseArgs(['--port', '1', '--apikey=a=b', '--flag', '--x', 'y']), { port: '1', apikey: 'a=b', flag: '1', x: 'y' });
});

test('speakingDevices keeps TTS devices only, sorted by name', () => {
    const list = lib.speakingDevices({
        S2: { serialNumber: 'S2', accountName: 'Salon', deviceFamily: 'ECHO', deviceType: 'T', capabilities: ['TTS', 'VOLUME_SETTING'], online: true },
        S1: { serialNumber: 'S1', accountName: 'Cuisine', deviceFamily: 'KNIGHT', capabilities: ['TTS'], online: false },
        P: { serialNumber: 'P', accountName: 'Téléphone de Sylvain', deviceFamily: 'VOX', capabilities: [] },
        G: { serialNumber: 'G', accountName: 'Groupe', deviceFamily: 'WHA' },
    });
    assert.deepStrictEqual(list.map((d) => d.serial), ['S1', 'S2']);
    assert.strictEqual(list[0].online, false);
    assert.strictEqual(list[1].family, 'ECHO');
});

test('redact hides tokens and cookies', () => {
    const msg = 'Alexa-Remote: ' + JSON.stringify({ refreshToken: 'Atnr|secret', localCookie: 'x=1; csrf=2', macDms: { device_private_key: 'k' }, deviceSerial: 'abc', amazonPage: 'amazon.fr' });
    const out = lib.redact(msg);
    assert.ok(!/secret|csrf=2|"k"/.test(out), out);
    assert.ok(out.includes('"amazonPage":"amazon.fr"') && out.includes('"deviceSerial":"abc"'));
    assert.strictEqual(lib.redact('cookie=abcdefghijklmnopqrstuvwxyz rest'), 'cookie=*** rest');
});

test('volumesBySerial', () => {
    assert.deepStrictEqual(lib.volumesBySerial({ volumes: [{ dsn: 'A', speakerVolume: 30 }, { dsn: 'B' }] }), { A: 30 });
    assert.deepStrictEqual(lib.volumesBySerial(null), {});
});

// Fake alexa-remote2: records the sequences, lets the test drive the init callback.
function fakeAlexa() {
    const fake = {
        serialNumbers: { S1: { serialNumber: 'S1', accountName: 'Salon', capabilities: ['TTS'] } },
        sent: [],
        handlers: {},
        initCallback: null,
        on(ev, fn) { this.handlers[ev] = fn; },
        init(opts, cb) { this.opts = opts; this.initCallback = cb; },
        find(s) { return this.serialNumbers[s]; },
        createSequenceNode(command, value, serial) {
            if (command === 'announcement') {
                return { type: 'AlexaAnnouncement', operationPayload: { content: [{ locale: 'de-DE', display: { title: 'ioBroker', body: value } }] } };
            }
            return { type: command, value, serial };
        },
        sendSequenceCommand(serial, seq, cb) { this.sent.push({ serial, seq }); cb(null); },
        initDeviceState(cb) { cb(); },
        getAllDeviceVolumes(cb) { cb(null, { volumes: [{ dsn: 'S1', speakerVolume: 25 }] }); },
    };
    return fake;
}

function setup(saved = null) {
    const alexa = fakeAlexa();
    const events = [];
    const stored = [];
    const timers = [];
    const log = { debug() {}, info() {}, warning() {}, error() {} };
    const daemon = createDaemon({
        alexa,
        options: { alexa: { amazonPage: 'amazon.fr' } },
        notify: (e) => events.push(e),
        store: { load: () => saved, save: (d) => stored.push(d) },
        log,
        setTimer: (fn) => timers.push(fn),
    });
    daemon.start();
    return { alexa, daemon, events, stored, timers };
}

test('login through the proxy, then connected', async () => {
    const { alexa, daemon, events, stored } = setup();
    assert.strictEqual(alexa.opts.cookie, undefined);
    await assert.rejects(daemon.handle('POST', '/speak', { serial: 'S1', text: 'x' }), /non connectée/);
    alexa.initCallback(new Error('Please open http://192.168.1.10:3457/ with your browser and login to Amazon.'));
    assert.deepStrictEqual(events.pop(), { event: 'state', state: 'login', message: 'Connexion Amazon requise', loginUrl: 'http://192.168.1.10:3457/' });
    alexa.cookieData = { localCookie: 'c', refreshToken: 'r' };
    alexa.handlers.cookie();
    assert.deepStrictEqual(stored, [{ localCookie: 'c', refreshToken: 'r' }]);
    alexa.initCallback();
    assert.strictEqual(events[events.length - 2].state, 'ok');
    assert.deepStrictEqual(events[events.length - 1], { event: 'devices', devices: [{ serial: 'S1', name: 'Salon', family: '', type: '', online: true }] });
    assert.strictEqual((await daemon.handle('GET', '/status', {})).state, 'ok');
});

test('saved session is reused; other errors are retried', () => {
    const { alexa, events, timers } = setup({ localCookie: 'c' });
    assert.deepStrictEqual(alexa.opts.cookie, { localCookie: 'c' });
    assert.deepStrictEqual(alexa.opts.formerRegistrationData, { localCookie: 'c' });
    alexa.initCallback(new Error('network down'));
    assert.strictEqual(events.pop().state, 'error');
    assert.strictEqual(timers.length, 1);
    alexa.initCallback(new Error('network down'));
    assert.strictEqual(timers.length, 1);
});

test('speak, announce and volume build the right sequences', async () => {
    const { alexa, daemon, events } = setup();
    alexa.initCallback();

    await daemon.handle('POST', '/speak', { serial: 'S1', text: 'Intrusion détectée' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'speak', value: 'Intrusion détectée', serial: 'S1' });

    await daemon.handle('POST', '/speak', { serial: 'S1', text: 'Alerte', volume: '80' });
    const serial = alexa.sent.pop().seq.sequence.startNode;
    assert.strictEqual(serial['@type'], 'com.amazon.alexa.behaviors.model.SerialNode');
    assert.deepStrictEqual(serial.nodesToExecute.map((n) => [n.type, n.value]), [['volume', 80], ['speak', 'Alerte']]);
    assert.deepStrictEqual(events.pop(), { event: 'volume', serial: 'S1', volume: 80 });

    await daemon.handle('POST', '/announce', { serial: 'S1', text: 'Le courrier est arrivé' });
    const ann = alexa.sent.pop().seq.sequence.startNode;
    assert.deepStrictEqual(ann.operationPayload.content[0], { locale: 'fr-FR', display: { title: 'Jeedom', body: 'Le courrier est arrivé' } });

    assert.deepStrictEqual(await daemon.handle('POST', '/volume', { serial: 'S1', volume: 30 }), { volume: 30 });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'volume', value: 30, serial: 'S1' });

    assert.deepStrictEqual(await daemon.handle('GET', '/volumes', {}), { S1: 25 });
    assert.strictEqual((await daemon.handle('GET', '/devices', {})).length, 1);
});

test('errors', async () => {
    const { alexa, daemon } = setup();
    alexa.initCallback();
    await assert.rejects(daemon.handle('POST', '/speak', { serial: 'NOPE', text: 'x' }), (e) => e.statusCode === 404);
    await assert.rejects(daemon.handle('POST', '/speak', { serial: 'S1', text: '  ' }), (e) => e.statusCode === 400);
    await assert.rejects(daemon.handle('POST', '/volume', { serial: 'S1', volume: 'fort' }), (e) => e.statusCode === 400);
    await assert.rejects(daemon.handle('GET', '/nope', {}), (e) => e.statusCode === 404);
});
