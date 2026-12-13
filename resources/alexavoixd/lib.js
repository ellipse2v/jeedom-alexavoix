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

// Devices that can speak (Echo, Echo Dot, Echo Show, Echo Studio...), sorted by name.
// music / alarms / reminders: the device supports the music player, alarms and timers, reminders.
function speakingDevices(serialNumbers) {
    return Object.values(serialNumbers || {})
        .filter((d) => d && d.serialNumber && Array.isArray(d.capabilities) && d.capabilities.includes('TTS'))
        .map((d) => ({
            serial: d.serialNumber,
            name: d.accountName || d.serialNumber,
            family: d.deviceFamily || '',
            type: d.deviceType || '',
            online: d.online !== false,
            music: d.capabilities.includes('AUDIO_PLAYER'),
            alarms: d.capabilities.includes('TIMERS_AND_ALARMS'),
            reminders: d.capabilities.includes('REMINDERS'),
        }))
        .sort((a, b) => a.name.localeCompare(b.name));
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
    nextOccurrence,
    nextNotifications,
    parseWhen,
    formatLocal,
    routineList,
    volumesBySerial,
    localizeAnnouncement,
};
