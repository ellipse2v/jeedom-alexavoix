'use strict';

// Pure helpers of the alexavoix daemon: no network, no Amazon library, so they can be tested with node:test.

const SPEAK_MAX = 250; // Alexa.Speak refuses longer texts

function parseArgs(argv) {
    const args = {};
    for (let i = 0; i < argv.length; i++) {
        const m = /^--([a-z]+)(?:=(.*))?$/.exec(argv[i]);
        if (!m) continue;
        if (m[2] !== undefined) {
            args[m[1]] = m[2];
        } else if (i + 1 < argv.length && !argv[i + 1].startsWith('--')) {
            args[m[1]] = argv[++i];
        } else {
            args[m[1]] = '1';
        }
    }
    return args;
}

// Plain text for the speech engines: no HTML tags, no line breaks, single spaces.
function cleanText(text) {
    return String(text === undefined || text === null ? '' : text)
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

// Cuts a text into parts of at most `max` characters, at sentence ends, then commas, then spaces.
function splitSpeech(text, max = SPEAK_MAX) {
    const clean = cleanText(text);
    if (clean === '') return [];
    const parts = [];
    let rest = clean;
    while (rest.length > max) {
        const head = rest.slice(0, max + 1);
        let cut = -1;
        // [pattern, characters of the match kept in the first part]
        for (const [re, keep] of [[/[.!?;:](?=\s)/g, 1], [/,(?=\s)/g, 1], [/\s/g, 0]]) {
            let m;
            while ((m = re.exec(head)) !== null) {
                if (m.index + keep <= max) cut = m.index + keep;
            }
            if (cut > 0) break;
        }
        if (cut <= 0) cut = max;
        parts.push(rest.slice(0, cut).trim());
        rest = rest.slice(cut).trim();
    }
    if (rest !== '') parts.push(rest);
    return parts;
}

// Volume 0..100 from a number or a string such as "40" or "40%"; null when absent or invalid.
function parseVolume(value) {
    if (value === undefined || value === null) return null;
    const m = /^\s*(\d{1,3})\s*%?\s*$/.exec(String(value));
    if (!m) return null;
    const v = Number(m[1]);
    return v >= 0 && v <= 100 ? v : null;
}

// Devices that can speak (Echo, Echo Dot, Echo Show, Echo Studio...) and speaker groups (multiroom, family WHA,
// spoken through their members), sorted by name.
// music / alarms / reminders: the device supports the music player, alarms and timers, reminders.
const SPEAKER_CAPS = ['TTS', 'FAR_FIELD_WAKE_WORD', 'MICROPHONE', 'VOLUME_SETTING'];

function speakingDevices(serialNumbers) {
    const all = serialNumbers || {};
    // Echo devices rarely declare 'TTS': any wake word, microphone or volume capability counts. The Alexa app on
    // phones (VOX) and groups (WHA) are not speakers themselves.
    const speaks = (d) => d && d.serialNumber && Array.isArray(d.capabilities)
        && !['VOX', 'WHA'].includes(d.deviceFamily)
        && SPEAKER_CAPS.some((c) => d.capabilities.includes(c));
    return Object.values(all)
        .filter((d) => speaks(d) || (d && d.serialNumber && d.deviceFamily === 'WHA' && Array.isArray(d.clusterMembers)
            && d.clusterMembers.some((m) => speaks(all[m]))))
        .map((d) => {
            const caps = Array.isArray(d.capabilities) ? d.capabilities : [];
            const group = d.deviceFamily === 'WHA';
            return {
                serial: d.serialNumber,
                name: d.accountName || d.serialNumber,
                family: d.deviceFamily || '',
                type: d.deviceType || '',
                online: d.online !== false,
                group,
                members: group ? d.clusterMembers.filter((m) => speaks(all[m])) : [],
                music: caps.includes('AUDIO_PLAYER'),
                alarms: !group && caps.includes('TIMERS_AND_ALARMS'),
                reminders: !group && caps.includes('REMINDERS'),
                bluetooth: !group && caps.includes('PAIR_BT_SINK'),
            };
        })
        .sort((a, b) => a.name.localeCompare(b.name));
}

// Last dialogue of a device from a 'ws-device-activity' event; null for a wake word alone or an empty one.
function parseActivity(a) {
    if (!a || !a.deviceSerialNumber || (a.data && a.data.utteranceType === 'WAKE_WORD_ONLY')) return null;
    const summary = cleanText(a.description && a.description.summary);
    if (summary === '') return null;
    return { serial: a.deviceSerialNumber, summary, response: cleanText(a.alexaResponse) };
}

// Amazon sound library: [{id, name}] from getRoutineSoundList.
function soundList(answer) {
    return (Array.isArray(answer) ? answer : [])
        .filter((s) => s && s.id && s.availability !== 'UNAVAILABLE')
        .map((s) => ({ id: s.id, name: s.displayName || s.id }))
        .sort((a, b) => a.name.localeCompare(b.name));
}

// Alexa lists (shopping, to-do, own lists) from getListsV2 and the items of each list (getListItemsV2):
// [{id, name, type, items: [{id, name, version}]}]; only the items still to do.
const LIST_NAMES = { SHOPPING_ITEM: 'Courses', SHOPPING_LIST: 'Courses', TASK: 'Tâches', TO_DO_LIST: 'Tâches' };
function alexaLists(lists, itemsById) {
    return (Array.isArray(lists) ? lists : [])
        .filter((l) => l && l.listId && !l.archived)
        .map((l) => ({
            id: l.listId,
            name: l.listName || LIST_NAMES[l.listType] || l.listType || 'Liste',
            type: l.listType || 'CUSTOM',
            items: (Array.isArray(itemsById[l.listId]) ? itemsById[l.listId] : [])
                .filter((i) => i && i.itemId && i.itemName && i.itemStatus !== 'COMPLETE')
                .map((i) => ({ id: i.itemId, name: i.itemName, version: i.version })),
        }));
}

// Item of a list by its name, case and accents ignored.
function findListItem(list, name) {
    const norm = (t) => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();
    const wanted = norm(name);
    return (list && list.items || []).find((i) => norm(i.name) === wanted) || null;
}

// Do not disturb by serial (1/0) from getDoNotDisturb.
function dndBySerial(answer) {
    const result = {};
    for (const s of (answer && Array.isArray(answer.doNotDisturbDeviceStatusList)) ? answer.doNotDisturbDeviceStatusList : []) {
        if (s && s.deviceSerialNumber) result[s.deviceSerialNumber] = s.enabled ? 1 : 0;
    }
    return result;
}

// Bluetooth by serial: {connected: name of the connected device or '', paired: [{id: address, name}]}.
function bluetoothBySerial(answer) {
    const result = {};
    for (const b of (answer && Array.isArray(answer.bluetoothStates)) ? answer.bluetoothStates : []) {
        if (!b || !b.deviceSerialNumber) continue;
        const paired = (Array.isArray(b.pairedDeviceList) ? b.pairedDeviceList : []).filter((d) => d && d.address);
        const connected = paired.find((d) => d.connected);
        result[b.deviceSerialNumber] = {
            connected: connected ? (connected.friendlyName || connected.address) : '',
            paired: paired.map((d) => ({ id: d.address, name: d.friendlyName || d.address })),
        };
    }
    return result;
}

// Smart home devices connected to Alexa (plugs, lights, thermostats, sensors...), without the Echo devices themselves.
// id = entityId (used to send actions), applianceId (used to read states).
function smarthomeDevices(items) {
    return (Array.isArray(items) ? items : [])
        .map((e) => {
            const a = (e && e.legacyAppliance) || {};
            return {
                id: a.entityId || (e && e.id) || '',
                applianceId: a.applianceId || '',
                name: (e && e.friendlyName) || a.friendlyName || '',
                category: (e && e.displayCategories && e.displayCategories.primary && e.displayCategories.primary.value) || (a.applianceTypes || [])[0] || '',
                manufacturer: a.manufacturerName || '',
                actions: Array.isArray(a.actions) ? a.actions.filter((x) => typeof x === 'string') : [],
                isEcho: (Array.isArray(a.alexaDeviceIdentifierList) && a.alexaDeviceIdentifierList.length > 0)
                    || (a.applianceTypes || []).includes('ALEXA_VOICE_ENABLED'),
            };
        })
        .filter((d) => d.id && d.applianceId && d.name && !d.isEcho)
        .map(({ isEcho, ...d }) => d)
        .sort((a, b) => a.name.localeCompare(b.name));
}

// States of smart home devices from querySmarthomeDevices, by applianceId: {power, brightness, percentage,
// temperature, targetSetpoint, detection, reachable, range} (only the values the device reports).
function smarthomeStates(answer) {
    const result = {};
    for (const st of (answer && Array.isArray(answer.deviceStates)) ? answer.deviceStates : []) {
        const id = st && st.entity && st.entity.entityId;
        if (!id) continue;
        const values = {};
        for (const raw of Array.isArray(st.capabilityStates) ? st.capabilityStates : []) {
            let c;
            try { c = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) { continue; }
            if (!c || !c.namespace) continue;
            const v = c.value !== null && typeof c.value === 'object' && 'value' in c.value ? c.value.value : c.value;
            switch (c.namespace + '.' + c.name) {
                case 'Alexa.PowerController.powerState': values.power = v === 'ON' ? 1 : 0; break;
                case 'Alexa.BrightnessController.brightness': values.brightness = Number(v); break;
                case 'Alexa.PercentageController.percentage': values.percentage = Number(v); break;
                case 'Alexa.TemperatureSensor.temperature': values.temperature = Number(v); break;
                case 'Alexa.ThermostatController.targetSetpoint': values.targetSetpoint = Number(v); break;
                case 'Alexa.ContactSensor.detectionState':
                case 'Alexa.MotionSensor.detectionState': values.detection = v === 'DETECTED' ? 1 : 0; break;
                case 'Alexa.EndpointHealth.connectivity': values.reachable = v === 'OK' ? 1 : 0; break;
                case 'Alexa.LockController.lockState': values.lock = v === 'LOCKED' ? 1 : 0; break;
                case 'Alexa.RangeController.rangeValue': if (values.range === undefined) values.range = Number(v); break;
                default: break;
            }
        }
        result[id] = values;
    }
    return result;
}

// Parameters of a smart home action; null when the value is invalid.
function smarthomeParameters(action, value) {
    const n = Number(value);
    switch (action) {
        case 'turnOn':
        case 'turnOff':
            return { action };
        case 'setBrightness':
        case 'setPercentage':
            if (!Number.isFinite(n) || n < 0 || n > 100) return null;
            return { action, [action === 'setBrightness' ? 'brightness' : 'percentage']: String(Math.round(n)) };
        case 'setLockState':
            return value === 'LOCKED' || value === 'UNLOCKED' ? { action, lockState: value } : null;
        case 'setTargetTemperature':
            if (!Number.isFinite(n) || n < 4 || n > 35) return null;
            return { action, 'targetTemperature.value': n.toFixed(1), 'targetTemperature.scale': 'celsius' };
        default:
            return null;
    }
}

// Player state from the answer of getPlayerInfo, with the info names of the plugin Alexa-API.
function parsePlayer(answer) {
    const p = (answer && answer.playerInfo) || {};
    const info = p.infoText || {};
    const transport = p.transport || {};
    const on = (v) => (v === 'SELECTED' || v === 'ENABLED' || v === true ? 1 : 0);
    const state = p.state || 'IDLE';
    return {
        state: state === 'PLAYING' ? 'PLAYING' : state === 'PAUSED' ? 'PAUSED' : 'STOPPED',
        title: info.title || '',
        subText1: info.subText1 || '',
        subText2: info.subText2 || '',
        url: (p.mainArt && p.mainArt.url) || '',
        providerName: (p.provider && (p.provider.providerName || p.provider.providerDisplayName)) || '',
        mediaLength: p.progress && p.progress.mediaLength ? Number(p.progress.mediaLength) : 0,
        mediaProgress: p.progress && p.progress.mediaProgress ? Number(p.progress.mediaProgress) : 0,
        repeat: on(transport.repeat),
        shuffle: on(transport.shuffle),
    };
}

const pad = (n) => String(n).padStart(2, '0');
function formatLocal(d) {
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

// Next occurrence (Date, local time of the daemon = time zone of Jeedom) of an Alexa alarm or reminder, or null.
// Recurring patterns: P1D (every day), XXXX-WD (weekdays), XXXX-WE (week-end), XXXX-WXX-1..7 (Monday..Sunday).
function nextOccurrence(n, now) {
    if (!n || n.status !== 'ON') return null;
    if (n.type === 'Timer') {
        return n.remainingTime > 0 ? new Date(now.getTime() + Number(n.remainingTime)) : null;
    }
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(n.originalDate || '');
    const t = /^(\d{2}):(\d{2})/.exec(n.originalTime || '');
    if (!t) return null;
    const first = m ? new Date(+m[1], +m[2] - 1, +m[3], +t[1], +t[2]) : new Date(now.getFullYear(), now.getMonth(), now.getDate(), +t[1], +t[2]);
    const pattern = n.recurringPattern || '';
    if (!pattern) return first > now ? first : null;
    const allowed = (d) => {
        const wd = d.getDay() === 0 ? 7 : d.getDay(); // 1 = Monday
        if (pattern === 'P1D') return true;
        if (pattern === 'XXXX-WD') return wd <= 5;
        if (pattern === 'XXXX-WE') return wd >= 6;
        const w = /^XXXX-WXX-([1-7])$/.exec(pattern);
        return w ? wd === +w[1] : false;
    };
    const d = new Date(Math.max(first.getTime(), new Date(now.getFullYear(), now.getMonth(), now.getDate(), +t[1], +t[2]).getTime()));
    for (let i = 0; i < 8; i++) {
        if (d > now && allowed(d)) return d;
        d.setDate(d.getDate() + 1);
    }
    return null;
}

// Next alarm, musical alarm, reminder (and its label) and timer of each device, from the answer of getNotifications.
// Infos named as in the plugin Alexa-API; '' when there is none.
function nextNotifications(answer, serials, now = new Date()) {
    const result = {};
    for (const s of serials) {
        result[s] = { whennextalarminfo: '', whennextmusicalalarminfo: '', whennextreminderinfo: '', whennextreminderlabelinfo: '', whennexttimerinfo: '' };
    }
    const best = {};
    for (const n of (answer && Array.isArray(answer.notifications)) ? answer.notifications : []) {
        if (!result[n.deviceSerialNumber]) continue;
        const key = { Alarm: 'whennextalarminfo', MusicAlarm: 'whennextmusicalalarminfo', Reminder: 'whennextreminderinfo', Timer: 'whennexttimerinfo' }[n.type];
        if (!key) continue;
        const when = nextOccurrence(n, now);
        if (!when) continue;
        const id = n.deviceSerialNumber + key;
        if (!best[id] || when < best[id]) {
            best[id] = when;
            result[n.deviceSerialNumber][key] = formatLocal(when);
            if (key === 'whennextreminderinfo') result[n.deviceSerialNumber].whennextreminderlabelinfo = n.reminderLabel || '';
        }
    }
    return result;
}

// Date of a reminder or alarm from "HH:MM" (today, or tomorrow when passed), "YYYY-MM-DD HH:MM" or "+N" (minutes).
function parseWhen(text, now = new Date()) {
    const s = String(text === undefined || text === null ? '' : text).trim();
    let m = /^\+\s*(\d{1,4})$/.exec(s);
    if (m) return new Date(now.getTime() + Number(m[1]) * 60000);
    m = /^(\d{1,2})[:hH](\d{2})$/.exec(s);
    if (m && +m[1] < 24 && +m[2] < 60) {
        const d = new Date(now.getFullYear(), now.getMonth(), now.getDate(), +m[1], +m[2]);
        if (d <= now) d.setDate(d.getDate() + 1);
        return d;
    }
    m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{1,2}):(\d{2})$/.exec(s);
    if (m) {
        const d = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]);
        return d > now ? d : null;
    }
    return null;
}

// Routines of the Alexa app: [{id, name}], name = routine name or its voice trigger.
function routineList(answer) {
    return (Array.isArray(answer) ? answer : [])
        .filter((r) => r && r.automationId && r.status !== 'DISABLED')
        .map((r) => {
            const trigger = Array.isArray(r.triggers) && r.triggers[0] && r.triggers[0].payload && r.triggers[0].payload.utterance;
            return { id: r.automationId, name: r.name || trigger || r.automationId };
        })
        .sort((a, b) => a.name.localeCompare(b.name));
}

// Volumes by serial from the answer of getAllDeviceVolumes.
function volumesBySerial(answer) {
    const result = {};
    for (const v of (answer && Array.isArray(answer.volumes)) ? answer.volumes : []) {
        if (v && v.dsn && typeof v.speakerVolume === 'number') result[v.dsn] = v.speakerVolume;
    }
    return result;
}

// The announcement node of alexa-remote2 is German (locale de-DE, title "ioBroker"): make it French.
function localizeAnnouncement(node, locale, title) {
    const content = node && node.operationPayload && node.operationPayload.content;
    if (Array.isArray(content)) {
        for (const c of content) {
            c.locale = locale;
            if (c.display) c.display.title = title;
        }
    }
    return node;
}

// Hides tokens and cookies in the debug messages of the Amazon library (they would let anyone use the account).
function redact(message) {
    return String(message)
        .replace(/("[^"]*(?:token|cookie|csrf|macdms|private_key|password|adp)[^"]*"\s*:\s*)("(?:[^"\\]|\\.)*"|\{[^{}]*\})/gi, '$1"***"')
        .replace(/((?:cookie|csrf|token)[=:]\s*)[^\s;,]{12,}/gi, '$1***');
}

module.exports = {
    SPEAK_MAX,
    redact,
    parseArgs,
    cleanText,
    splitSpeech,
    parseVolume,
    speakingDevices,
    parsePlayer,
    parseActivity,
    soundList,
    alexaLists,
    findListItem,
    dndBySerial,
    bluetoothBySerial,
    smarthomeDevices,
    smarthomeStates,
    smarthomeParameters,
    nextOccurrence,
    nextNotifications,
    parseWhen,
    formatLocal,
    routineList,
    volumesBySerial,
    localizeAnnouncement,
};
