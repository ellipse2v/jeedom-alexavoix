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

test('speakingDevices keeps speakers only, sorted by name', () => {
    const list = lib.speakingDevices({
        S2: { serialNumber: 'S2', accountName: 'Salon', deviceFamily: 'ECHO', deviceType: 'T', capabilities: ['TTS', 'VOLUME_SETTING'], online: true },
        S1: { serialNumber: 'S1', accountName: 'Cuisine', deviceFamily: 'KNIGHT', capabilities: ['TTS'], online: false },
        P: { serialNumber: 'P', accountName: 'Téléphone de Sylvain', deviceFamily: 'VOX', capabilities: [] },
        G: { serialNumber: 'G', accountName: 'Groupe', deviceFamily: 'WHA' },
        // Real Echo lists rarely contain 'TTS'.
        E: { serialNumber: 'E', accountName: 'Bureau', deviceFamily: 'ECHO', capabilities: ['MICROPHONE', 'FAR_FIELD_WAKE_WORD', 'VOLUME_SETTING', 'AUDIO_PLAYER'] },
        A: { serialNumber: 'A', accountName: 'Appli', deviceFamily: 'VOX', capabilities: ['MICROPHONE', 'VOLUME_SETTING'] },
        L: { serialNumber: 'L', accountName: 'Lampe', deviceFamily: 'UNKNOWN', capabilities: ['CHANGE_NAME'] },
    });
    assert.deepStrictEqual(list.map((d) => d.serial), ['E', 'S1', 'S2']);
    assert.strictEqual(list[0].music, true);
    assert.strictEqual(list[1].online, false);
    assert.strictEqual(list[2].family, 'ECHO');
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
        serialNumbers: {
            S1: { serialNumber: 'S1', accountName: 'Salon', capabilities: ['TTS', 'AUDIO_PLAYER', 'TIMERS_AND_ALARMS', 'REMINDERS', 'PAIR_BT_SINK'] },
            S2: { serialNumber: 'S2', accountName: 'Cuisine', capabilities: ['TTS'] },
        },
        on(ev, fn) { this.handlers[ev] = fn; },
        initPushConnection() { this.pushStarted = true; },
        getDoNotDisturb(cb) { cb(null, { doNotDisturbDeviceStatusList: [{ deviceSerialNumber: 'S1', enabled: true }] }); },
        getBluetooth(cached, cb) { cb(null, { bluetoothStates: [{ deviceSerialNumber: 'S1', pairedDeviceList: [{ address: 'AA:BB', friendlyName: 'Casque', connected: true }, { address: 'CC:DD', friendlyName: 'Enceinte' }] }] }); },
        getRoutineSoundList(cb) { cb(null, [{ id: 'amzn1.sound.lion', displayName: 'Lion', availability: 'AVAILABLE' }]); },
        setDoNotDisturb(serial, on, cb) { this.commands.push([serial, 'dnd', on]); cb(null); },
        connectBluetooth(serial, address, cb) { this.commands.push([serial, 'btconnect', address]); cb(null); },
        disconnectBluetooth(serial, address, cb) { this.commands.push([serial, 'btdisconnect', address]); cb(null); },
        getSmarthomeDevicesV2(cb) { cb(null, [
            { friendlyName: 'Prise NOUS', displayCategories: { primary: { value: 'SMARTPLUG' } }, legacyAppliance: { entityId: 'e1', applianceId: 'SKILL_a1', actions: ['turnOn', 'turnOff'], manufacturerName: 'NOUS' } },
            { friendlyName: 'Echo Salon', legacyAppliance: { entityId: 'e2', applianceId: 'AAA_echo', alexaDeviceIdentifierList: [{ dmsDeviceSerialNumber: 'S1' }] } },
        ]); },
        querySmarthomeDevices(ids, type, cb) { this.queried = ids; cb(null, { deviceStates: [{ entity: { entityId: 'SKILL_a1' }, capabilityStates: ['{"namespace":"Alexa.PowerController","name":"powerState","value":"ON"}'] }] }); },
        executeSmarthomeDeviceAction(id, params, cb) { this.commands.push([id, 'sh', params]); cb(null, { controlResponses: [{ code: 'SUCCESS' }], errors: [] }); },
        sent: [],
        commands: [],
        notifications: [],
        deleted: [],
        validated: [],
        handlers: {},
        initCallback: null,
        init(opts, cb) { this.opts = opts; this.initCallback = cb; },
        find(s) { return this.serialNumbers[s]; },
        createSequenceNode(command, value, serial) {
            if (command === 'announcement') {
                return { type: 'AlexaAnnouncement', operationPayload: { content: [{ locale: 'de-DE', display: { title: 'ioBroker', body: value } }] } };
            }
            return { type: command, value, serial };
        },
        sendSequenceCommand(serial, seq, cb) { this.sent.push({ serial, seq }); cb(null); },
        sendCommand(serial, command, value, cb) { this.commands.push([serial, command, value]); cb(null); },
        setTunein(serial, id, type, cb) { this.commands.push([serial, 'tunein', id, type]); cb(null); },
        player: { playerInfo: { state: 'IDLE' } },
        getPlayerInfo(serial, cb) { cb(null, this.player); },
        getAutomationRoutines(cb) { cb(null, [{ automationId: 'amzn1.r.1', name: 'Bonne nuit', sequence: {} }]); },
        executeAutomationRoutine(serial, r, cb) { this.sent.push({ serial, seq: r }); cb(null); },
        createNotificationObject(serial, type, label, when) { return { serial, type, label, when }; },
        createNotification(n, cb) { this.notifications.push(n); cb(null); },
        getNotifications(cached, cb) { cb(null, { notifications: [{ deviceSerialNumber: 'S1', type: 'Alarm', status: 'ON', originalDate: '2026-12-14', originalTime: '07:00:00.000' }, { deviceSerialNumber: 'S1', type: 'Reminder', status: 'ON', originalDate: '2026-12-13', originalTime: '18:00:00.000', reminderLabel: 'Sortir les poubelles' }] }); },
        deleteNotification(n, cb) { this.deleted.push(n); cb(null); },
        httpsGet(path, cb, opts) { this.validated.push(JSON.parse(opts.data)); cb(null, { result: 'VALID', operationPayload: '{"ok":1}' }); },
        initDeviceState(cb) { cb(); },
        lists: [{ listId: 'L1', listType: 'SHOPPING_LIST', listName: null }, { listId: 'L2', listType: 'CUSTOM', listName: 'Bricolage' }, { listId: 'L3', listType: 'TO_DO_LIST', archived: true }],
        listItems: { L1: [{ itemId: 'i1', itemName: 'Lait', itemStatus: 'ACTIVE', version: 2 }, { itemId: 'i2', itemName: 'Pain', itemStatus: 'COMPLETE', version: 1 }], L2: [] },
        getListsV2(cb) { cb(null, this.lists); },
        getListItemsV2(id, opts, cb) { cb(null, this.listItems[id]); },
        addListItem(id, opts, cb) { this.listItems[id].push({ itemId: 'n' + this.listItems[id].length, itemName: opts.value, itemStatus: 'ACTIVE', version: 1 }); cb(null); },
        deleteListItem(id, itemId, opts, cb) { this.commands.push(['listDelete', id, itemId, opts.version]); this.listItems[id] = this.listItems[id].filter((i) => i.itemId !== itemId); cb(null); },
        getAllDeviceVolumes(cb) { cb(null, { volumes: [{ dsn: 'S1', speakerVolume: 25 }] }); },
    };
    return fake;
}

function setup(saved = null) {
    const alexa = fakeAlexa();
    const events = [];
    const stored = [];
    const timers = [];
    const repeats = [];
    const log = { debug() {}, info() {}, warning() {}, error() {} };
    const daemon = createDaemon({
        alexa,
        options: { activity: true, alexa: { amazonPage: 'amazon.fr' } },
        notify: (e) => events.push(e),
        store: { load: () => saved, save: (d) => stored.push(d) },
        log,
        setTimer: (fn) => timers.push(fn),
        setRepeat: (fn, ms) => repeats.push([fn, ms]),
        now: () => new Date(2026, 11, 13, 14, 0),
    });
    daemon.start();
    return { alexa, daemon, events, stored, timers, repeats };
}

test('login through the proxy, then connected', async () => {
    const { alexa, daemon, events, stored } = setup();
    assert.strictEqual(alexa.opts.cookie, undefined);
    await assert.rejects(daemon.handle('POST', '/action', { serial: 'S1', action: 'speak', text: 'x' }), /non connectée/);
    alexa.initCallback(new Error('Please open http://192.168.1.10:3457/ with your browser and login to Amazon.'));
    assert.deepStrictEqual(events.pop(), { event: 'state', state: 'login', message: 'Connexion Amazon requise', loginUrl: 'http://192.168.1.10:3457/' });
    alexa.cookieData = { localCookie: 'c', refreshToken: 'r' };
    alexa.handlers.cookie();
    assert.deepStrictEqual(stored, [{ localCookie: 'c', refreshToken: 'r' }]);
    alexa.initCallback();
    assert.ok(events.some((e) => e.event === 'state' && e.state === 'ok'));
    const dev = events.find((e) => e.event === 'devices');
    assert.deepStrictEqual(dev.devices.map((d) => [d.serial, d.music, d.alarms]), [['S2', false, false], ['S1', true, true]]);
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

const act = (daemon, body) => daemon.handle('POST', '/action', body);

test('speak, announce and volume build the right sequences', async () => {
    const { alexa, daemon, events } = setup();
    alexa.initCallback();

    await act(daemon, { serial: 'S1', action: 'speak', text: 'Intrusion détectée' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'speak', value: 'Intrusion détectée', serial: 'S1' });

    await act(daemon, { serial: 'S1', action: 'speak', text: 'Alerte', volume: '80' });
    const serial = alexa.sent.pop().seq.sequence.startNode;
    assert.strictEqual(serial['@type'], 'com.amazon.alexa.behaviors.model.SerialNode');
    assert.deepStrictEqual(serial.nodesToExecute.map((n) => [n.type, n.value]), [['volume', 80], ['speak', 'Alerte']]);
    assert.deepStrictEqual(events.pop(), { event: 'volume', serial: 'S1', volume: 80 });

    await act(daemon, { serial: 'S1', action: 'announce', text: 'Le courrier est arrivé' });
    const ann = alexa.sent.pop().seq.sequence.startNode;
    assert.deepStrictEqual(ann.operationPayload.content[0], { locale: 'fr-FR', display: { title: 'Jeedom', body: 'Le courrier est arrivé' } });

    await act(daemon, { serial: 'S1', action: 'volume', volume: 30 });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'volume', value: 30, serial: 'S1' });

    await act(daemon, { serial: 'S1', action: 'ssml', text: 'Bonjour <break time="1s"/> toi' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode.value, '<speak>Bonjour <break time="1s"/> toi</speak>');
    await act(daemon, { serial: 'S1', action: 'textCommand', text: 'Quelle heure est-il' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'textCommand', value: 'Quelle heure est-il', serial: 'S1' });
    await act(daemon, { serial: 'S1', action: 'push', text: 'Porte ouverte' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode.value, { title: 'Jeedom', text: 'Porte ouverte' });

    alexa.createSequenceNode = (command, value, target) => ({ type: command, operationPayload: { content: [{ display: {} }] }, target });
    await act(daemon, { serial: 'S1', action: 'announceAll', text: 'A table' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode.target, ['S2', 'S1']);

    assert.deepStrictEqual(await daemon.handle('GET', '/volumes', {}), { S1: 25 });
    assert.strictEqual((await daemon.handle('GET', '/devices', {})).length, 2);
});

test('music, radio and routines', async () => {
    const { alexa, daemon, events, timers } = setup();
    alexa.initCallback();
    await act(daemon, { serial: 'S1', action: 'pause' });
    await act(daemon, { serial: 'S1', action: 'repeat', value: 'on' });
    await act(daemon, { serial: 'S1', action: 'radio', value: 's6566' });
    assert.deepStrictEqual(alexa.commands, [['S1', 'pause', undefined], ['S1', 'repeat', true], ['S1', 'tunein', 's6566', 'station']]);
    await assert.rejects(act(daemon, { serial: 'S1', action: 'radio', value: 'Europe 1' }), (e) => e.statusCode === 400);

    await act(daemon, { serial: 'S1', action: 'music', text: 'Daft Punk' });
    const v = alexa.validated.pop();
    assert.strictEqual(v.type, 'Alexa.Music.PlaySearchPhrase');
    assert.deepStrictEqual(JSON.parse(v.operationPayload).searchPhrase, 'Daft Punk');
    assert.strictEqual(JSON.parse(v.operationPayload).locale, 'fr-FR');
    assert.deepStrictEqual(alexa.sent.pop().seq.startNode.operationPayload, '{"ok":1}');

    // player refreshed after a media command, posted once
    alexa.player = { playerInfo: { state: 'PLAYING', infoText: { title: 'Titre', subText1: 'Artiste' } } };
    events.length = 0;
    timers.forEach((f) => f());
    await new Promise((r) => setImmediate(r));
    const players = events.filter((e) => e.event === 'player');
    assert.strictEqual(players.length, 1);
    assert.deepStrictEqual([players[0].player.state, players[0].player.title, players[0].player.subText1], ['PLAYING', 'Titre', 'Artiste']);

    assert.deepStrictEqual(await daemon.handle('GET', '/routines', {}), [{ id: 'amzn1.r.1', name: 'Bonne nuit' }]);
    await act(daemon, { serial: 'S1', action: 'routine', value: 'amzn1.r.1' });
    assert.strictEqual(alexa.sent.pop().seq.automationId, 'amzn1.r.1');
    await assert.rejects(act(daemon, { serial: 'S1', action: 'routine', value: 'nope' }), (e) => e.statusCode === 404);
});

test('reminders, alarms and next notifications', async () => {
    const { alexa, daemon, events, repeats } = setup();
    alexa.initCallback();
    assert.deepStrictEqual(repeats.map((r) => r[1]), [60000, 900000, 300000]);
    await new Promise((r) => setImmediate(r));
    const n = events.find((e) => e.event === 'notifications');
    assert.deepStrictEqual(n.devices.S1, {
        whennextalarminfo: '2026-12-14 07:00', whennextmusicalalarminfo: '', whennextreminderinfo: '2026-12-13 18:00',
        whennextreminderlabelinfo: 'Sortir les poubelles', whennexttimerinfo: '',
    });
    assert.ok(!('S2' in n.devices), 'S2 has no alarms');
    events.length = 0;
    repeats[1][0]();
    await new Promise((r) => setImmediate(r));
    assert.ok(!events.some((e) => e.event === 'notifications'), 'unchanged notifications are not posted again');

    assert.deepStrictEqual(await act(daemon, { serial: 'S1', action: 'reminder', text: 'Appeler maman', when: '18:30' }), { when: '2026-12-13 18:30' });
    assert.deepStrictEqual(alexa.notifications.pop(), { serial: 'S1', type: 'Reminder', label: 'Appeler maman', when: new Date(2026, 11, 13, 18, 30) });
    await act(daemon, { serial: 'S1', action: 'alarm', when: '+15' });
    assert.strictEqual(alexa.notifications.pop().type, 'Alarm');
    await assert.rejects(act(daemon, { serial: 'S1', action: 'alarm', when: 'demain' }), /Heure invalide/);
    assert.deepStrictEqual(await act(daemon, { serial: 'S1', action: 'deleteAlarms' }), { deleted: 1 });
});

test('speaker groups speak through their members', async () => {
    const { alexa, daemon, events } = setup();
    alexa.serialNumbers.G = { serialNumber: 'G', accountName: 'Partout', deviceFamily: 'WHA', clusterMembers: ['S1', 'S2', 'X'], capabilities: ['AUDIO_PLAYER'] };
    alexa.initCallback();
    const g = events.find((e) => e.event === 'devices').devices.find((d) => d.serial === 'G');
    assert.deepStrictEqual([g.group, g.members, g.alarms, g.music], [true, ['S1', 'S2'], false, true]);

    await act(daemon, { serial: 'G', action: 'speak', text: 'Bonjour', volume: 50 });
    const p = alexa.sent.pop();
    assert.strictEqual(p.serial, 'S1');
    const par = p.seq.sequence.startNode;
    assert.strictEqual(par['@type'], 'com.amazon.alexa.behaviors.model.ParallelNode');
    assert.deepStrictEqual(par.nodesToExecute.map((n) => n.nodesToExecute.map((x) => [x.type, x.serial])), [[['volume', 'S1'], ['speak', 'S1']], [['volume', 'S2'], ['speak', 'S2']]]);

    alexa.createSequenceNode = (command, value, target) => ({ type: command, operationPayload: { content: [{ display: {} }] }, target });
    await act(daemon, { serial: 'G', action: 'announce', text: 'A table' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode.target, ['S1', 'S2']);
    await act(daemon, { serial: 'S1', action: 'announceAll', text: 'x' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode.target, ['S2', 'S1'], 'groups are not targets of a general announcement');
});

test('sounds, do not disturb, Bluetooth and last dialogue', async () => {
    const { alexa, daemon, events } = setup();
    alexa.initCallback();
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(events.find((e) => e.event === 'sounds').sounds, [{ id: 'amzn1.sound.lion', name: 'Lion' }]);
    assert.deepStrictEqual(events.find((e) => e.event === 'status').devices, {
        S1: { dndinfo: 1, bluetoothDevice: 'Casque', paired: [{ id: 'AA:BB', name: 'Casque' }, { id: 'CC:DD', name: 'Enceinte' }] },
        S2: { dndinfo: 0 },
    });
    await act(daemon, { serial: 'S1', action: 'sound', value: 'amzn1.sound.lion' });
    assert.deepStrictEqual(alexa.sent.pop().seq.sequence.startNode, { type: 'sound', value: 'amzn1.sound.lion', serial: 'S1' });
    await act(daemon, { serial: 'S1', action: 'dnd', value: 'on' });
    await act(daemon, { serial: 'S1', action: 'btConnect', value: 'CC:DD' });
    assert.deepStrictEqual(await act(daemon, { serial: 'S1', action: 'btDisconnect' }), { disconnected: 1 });
    assert.deepStrictEqual(alexa.commands.slice(-3), [['S1', 'dnd', true], ['S1', 'btconnect', 'CC:DD'], ['S1', 'btdisconnect', 'AA:BB']]);

    assert.ok(alexa.pushStarted);
    events.length = 0;
    alexa.handlers['ws-device-activity']({ deviceSerialNumber: 'S1', description: { summary: 'allume la lumière' }, alexaResponse: 'D\'accord', data: { utteranceType: 'GENERAL' } });
    alexa.handlers['ws-device-activity']({ deviceSerialNumber: 'S1', description: { summary: 'alexa' }, data: { utteranceType: 'WAKE_WORD_ONLY' } });
    alexa.handlers['ws-volume-change']({ deviceSerialNumber: 'S1', volume: 42 });
    assert.deepStrictEqual(events, [
        { event: 'activity', serial: 'S1', summary: 'allume la lumière', response: "D'accord" },
        { event: 'volume', serial: 'S1', volume: 42 },
    ]);
});

test('smart home devices', async () => {
    const { alexa, daemon } = setup();
    alexa.initCallback();
    assert.deepStrictEqual(await daemon.handle('GET', '/smarthome', {}), [{ id: 'e1', applianceId: 'SKILL_a1', name: 'Prise NOUS', category: 'SMARTPLUG', manufacturer: 'NOUS', actions: ['turnOn', 'turnOff'] }]);
    assert.deepStrictEqual(await daemon.handle('POST', '/smarthome/state', { ids: ['SKILL_a1'] }), { SKILL_a1: { power: 1 } });
    await daemon.handle('POST', '/smarthome/action', { id: 'e1', action: 'turnOff' });
    assert.deepStrictEqual(alexa.commands.pop(), ['e1', 'sh', { action: 'turnOff' }]);
    await assert.rejects(daemon.handle('POST', '/smarthome/action', { id: 'e1', action: 'setBrightness', value: 150 }), (e) => e.statusCode === 400);
    alexa.executeSmarthomeDeviceAction = (id, p, cb) => cb(null, { errors: [{ code: 'ENDPOINT_UNREACHABLE' }] });
    await assert.rejects(daemon.handle('POST', '/smarthome/action', { id: 'e1', action: 'turnOn' }), /ENDPOINT_UNREACHABLE/);
});

test('smarthome helpers', () => {
    assert.deepStrictEqual(lib.smarthomeParameters('setBrightness', '42.4'), { action: 'setBrightness', brightness: '42' });
    assert.deepStrictEqual(lib.smarthomeParameters('setTargetTemperature', 19.5), { action: 'setTargetTemperature', 'targetTemperature.value': '19.5', 'targetTemperature.scale': 'celsius' });
    assert.strictEqual(lib.smarthomeParameters('setTargetTemperature', 50), null);
    assert.strictEqual(lib.smarthomeParameters('selfDestruct'), null);
    const st = lib.smarthomeStates({ deviceStates: [{ entity: { entityId: 'a' }, capabilityStates: [
        '{"namespace":"Alexa.TemperatureSensor","name":"temperature","value":{"value":21.5,"scale":"CELSIUS"}}',
        '{"namespace":"Alexa.ContactSensor","name":"detectionState","value":"NOT_DETECTED"}',
        '{"namespace":"Alexa.EndpointHealth","name":"connectivity","value":{"value":"OK"}}',
        'not json',
    ] }] });
    assert.deepStrictEqual(st, { a: { temperature: 21.5, detection: 0, reachable: 1 } });
    assert.strictEqual(lib.parseActivity({ deviceSerialNumber: 'S', description: { summary: '  ' } }), null);
});

test('errors', async () => {
    const { alexa, daemon } = setup();
    alexa.initCallback();
    await assert.rejects(act(daemon, { serial: 'NOPE', action: 'speak', text: 'x' }), (e) => e.statusCode === 404);
    await assert.rejects(act(daemon, { serial: 'S1', action: 'speak', text: '  ' }), (e) => e.statusCode === 400);
    await assert.rejects(act(daemon, { serial: 'S1', action: 'volume', volume: 'fort' }), (e) => e.statusCode === 400);
    await assert.rejects(act(daemon, { serial: 'S1', action: 'dance' }), /Action inconnue/);
    await assert.rejects(daemon.handle('GET', '/nope', {}), (e) => e.statusCode === 404);
});

test('parsePlayer, nextOccurrence, parseWhen, routineList', () => {
    assert.deepStrictEqual(lib.parsePlayer({ playerInfo: { state: 'PAUSED', infoText: { title: 'T', subText1: 'A', subText2: 'B' }, mainArt: { url: 'u' }, provider: { providerName: 'Amazon Music' }, progress: { mediaLength: 200, mediaProgress: 10 }, transport: { repeat: 'SELECTED', shuffle: 'ENABLED' } } }),
        { state: 'PAUSED', title: 'T', subText1: 'A', subText2: 'B', url: 'u', providerName: 'Amazon Music', mediaLength: 200, mediaProgress: 10, repeat: 1, shuffle: 1 });
    assert.strictEqual(lib.parsePlayer(null).state, 'STOPPED');
    const now = new Date(2026, 11, 13, 14, 0); // Sunday
    const at = (p, date = '2026-01-05') => lib.formatLocal(lib.nextOccurrence({ status: 'ON', type: 'Alarm', originalDate: date, originalTime: '07:00:00.000', recurringPattern: p }, now) || new Date(0));
    assert.strictEqual(at('P1D'), '2026-12-14 07:00');
    assert.strictEqual(at('XXXX-WE'), '2026-12-19 07:00');
    assert.strictEqual(at('XXXX-WXX-3'), '2026-12-16 07:00');
    assert.strictEqual(lib.nextOccurrence({ status: 'ON', type: 'Alarm', originalDate: '2026-12-13', originalTime: '07:00:00.000' }, now), null);
    assert.strictEqual(lib.nextOccurrence({ status: 'OFF', type: 'Alarm', originalDate: '2026-12-20', originalTime: '07:00' }, now), null);
    assert.strictEqual(lib.formatLocal(lib.nextOccurrence({ status: 'ON', type: 'Timer', remainingTime: 90000 }, now)), '2026-12-13 14:01');
    assert.strictEqual(lib.formatLocal(lib.parseWhen('7h30', now)), '2026-12-14 07:30');
    assert.strictEqual(lib.formatLocal(lib.parseWhen('2026-12-24 20:00', now)), '2026-12-24 20:00');
    assert.strictEqual(lib.parseWhen('2026-12-01 20:00', now), null);
    assert.strictEqual(lib.parseWhen('25:00', now), null);
    assert.deepStrictEqual(lib.routineList([{ automationId: 'b', name: null, triggers: [{ payload: { utterance: 'bonne nuit' } }] }, { automationId: 'a', name: 'Arrivée', status: 'ENABLED' }, { automationId: 'c', name: 'Off', status: 'DISABLED' }]),
        [{ id: 'a', name: 'Arrivée' }, { id: 'b', name: 'bonne nuit' }]);
});

test('an action Amazon holds too long is answered before Jeedom gives up', async () => {
    const { alexa, daemon, timers } = setup({ localCookie: 'c' });
    alexa.initCallback();
    let late;
    alexa.sendSequenceCommand = (serial, seq, cb) => { late = cb; };
    timers.length = 0;
    const pending = act(daemon, { serial: 'S1', action: 'sound', value: 'amzn1.sound.lion' });
    await new Promise((r) => setImmediate(r));
    timers.forEach((fn) => fn());
    await assert.rejects(pending, (e) => e.statusCode === 504 && /ne répond pas/.test(e.message));
    late(null); // answered later: no crash, no second reply
});

test('repeated clicks: one request to Amazon, actions of an Echo in turn', async () => {
    const { alexa, daemon } = setup({ localCookie: 'c' });
    alexa.initCallback();
    const pending = [];
    alexa.sendSequenceCommand = (serial, seq, cb) => { alexa.sent.push({ serial, seq }); pending.push(cb); };
    const body = { serial: 'S1', action: 'sound', value: 'amzn1.sound.lion' };
    const a = act(daemon, body);
    const b = act(daemon, Object.assign({}, body));
    const c = act(daemon, { serial: 'S1', action: 'speak', text: 'bonjour' });
    await new Promise((r) => setImmediate(r));
    assert.strictEqual(alexa.sent.length, 1, 'same sound sent once, speech waits');
    pending.shift()(null);
    await Promise.all([a, b]);
    await new Promise((r) => setImmediate(r));
    assert.strictEqual(alexa.sent.length, 2, 'speech sent after the sound');
    pending.shift()(null);
    await c;
    const d = act(daemon, body);
    await new Promise((r) => setImmediate(r));
    assert.strictEqual(alexa.sent.length, 3, 'same sound can be played again once done');
    pending.shift()(null);
    await d;
});

test('Alexa lists: read, add, remove by name', async () => {
    const { daemon, alexa, events } = setup({ localCookie: 'c' });
    alexa.initCallback();
    await new Promise((r) => setImmediate(r));
    const ev = events.filter((e) => e.event === 'lists').pop();
    assert.deepStrictEqual(ev.lists, [
        { id: 'L1', name: 'Courses', type: 'SHOPPING_LIST', items: [{ id: 'i1', name: 'Lait', version: 2 }] },
        { id: 'L2', name: 'Bricolage', type: 'CUSTOM', items: [] },
    ]);
    const after = await daemon.handle('POST', '/lists/add', { list: 'L1', text: 'Œufs' });
    assert.deepStrictEqual(after[0].items.map((i) => i.name), ['Lait', 'Œufs']);
    await daemon.handle('POST', '/lists/remove', { list: 'L1', text: 'lait' });
    assert.deepStrictEqual(alexa.commands.pop(), ['listDelete', 'L1', 'i1', 2]);
    await assert.rejects(daemon.handle('POST', '/lists/remove', { list: 'L1', text: 'Beurre' }), (e) => e.statusCode === 404);
    await assert.rejects(daemon.handle('POST', '/lists/add', { list: 'X', text: 'a' }), (e) => e.statusCode === 404);
});

test('players: only the active ones every minute, all of them every 15 minutes', async () => {
    const { alexa, repeats } = setup({ localCookie: 'c' });
    alexa.initCallback();
    const asked = [];
    alexa.getPlayerInfo = (serial, cb) => { asked.push(serial); cb(null, { playerInfo: { state: 'IDLE' } }); };
    const players = repeats.find((r) => r[1] === 60000)[0];
    players();
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(asked, [], 'nothing plays: no request');
    alexa.getPlayerInfo = (serial, cb) => { asked.push(serial); cb(null, { playerInfo: { state: 'PLAYING' } }); };
    for (let i = 0; i < 14; i++) players();
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(asked, ['S1'], 'sweep after 15 minutes');
    players();
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(asked, ['S1', 'S1'], 'playing Echo polled every minute');
});
