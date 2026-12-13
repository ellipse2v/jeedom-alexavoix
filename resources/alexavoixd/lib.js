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
function speakingDevices(serialNumbers) {
    return Object.values(serialNumbers || {})
        .filter((d) => d && d.serialNumber && Array.isArray(d.capabilities) && d.capabilities.includes('TTS'))
        .map((d) => ({
            serial: d.serialNumber,
            name: d.accountName || d.serialNumber,
            family: d.deviceFamily || '',
            type: d.deviceType || '',
            online: d.online !== false,
        }))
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
    volumesBySerial,
    localizeAnnouncement,
};
