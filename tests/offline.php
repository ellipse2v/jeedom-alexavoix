<?php
/* Offline tests of the PHP side: command definitions, daemon request bodies, daemon events, equipment creation.
 * Jeedom is replaced by tests/stub/core.inc.php and the daemon by a fake transport.
 * Run: php tests/offline.php   (no network, no Jeedom) */

// The class includes ../../../../core/php/core.inc.php: lay out a fake Jeedom tree in a temporary folder.
$root = sys_get_temp_dir() . '/alexavoix-test-' . getmypid();
// (files are copied: __DIR__ would resolve a symbolic link back to the repository)
$files = array(
  'core/php/core.inc.php' => __DIR__ . '/stub/core.inc.php',
  'plugins/alexavoix/core/class/alexavoix.class.php' => __DIR__ . '/../core/class/alexavoix.class.php',
  'plugins/alexavoix/core/php/alexavoixDefs.php' => __DIR__ . '/../core/php/alexavoixDefs.php',
  'plugins/alexavoix/core/php/alexavoixWidget.php' => __DIR__ . '/../core/php/alexavoixWidget.php',
);
foreach ($files as $to => $from) {
  @mkdir(dirname($root . '/' . $to), 0777, true);
  copy($from, $root . '/' . $to);
}
require_once $root . '/plugins/alexavoix/core/class/alexavoix.class.php';
register_shutdown_function(function () use ($root) {
  exec('rm -rf ' . escapeshellarg($root));
});

// Jeedom interactions: one interaction known
class interactQuery {
  public static function recognize($q) { return $q === 'quelle température au salon' ? new stdClass() : null; }
  public static function tryToReply($q) { return array('reply' => 'Il fait 21 degrés'); }
}

$fails = 0;
function check($label, $ok) {
  global $fails;
  echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
  if (!$ok) $fails++;
}
function throws($fn) {
  try { $fn(); } catch (Exception $e) { return $e->getMessage(); }
  return false;
}

// --- Definitions
$defs = alexavoixDefs::commands();
$ids = array_column($defs, 'logicalId');
check('logicalIds are unique', count($ids) == count(array_unique($ids)));
foreach (array('speak' => 'Faire parler Alexa', 'announcement' => 'Lancer une annonce', 'routine' => 'Lancer une routine', 'radio' => 'Ecouter une radio', 'reminder' => 'Envoyer un rappel', 'volume' => 'Volume') as $id => $name) {
  check("Alexa-API command $id kept with its name", alexavoixDefs::command($id)['name'] === $name);
}
foreach ($defs as $d) {
  if (isset($d['link'])) check($d['logicalId'] . ' link refers to an earlier info', array_search($d['link'], $ids) < array_search($d['logicalId'], $ids));
  if ($d['type'] == 'action' && !in_array($d['logicalId'], array('refresh', 'mute', 'unmute'))) check($d['logicalId'] . ' has a daemon action', isset($d['action']));
}
check('every command has an open source icon', count(array_filter($defs, function ($d) { return preg_match('/^fa[rs] fa-[a-z-]+$/', $d['icon']); })) == count($defs));
$plain = array_column(alexavoixDefs::commandsFor(array()), 'logicalId');
$full = array_column(alexavoixDefs::commandsFor(array('music' => 1, 'alarms' => 1, 'reminders' => 1)), 'logicalId');
check('an Echo without player gets no music commands', !in_array('play', $plain) && in_array('speak', $plain) && in_array('routine', $plain));
$fullCaps = array('music' => 1, 'alarms' => 1, 'reminders' => 1, 'bluetooth' => 1);
$full = array_column(alexavoixDefs::commandsFor($fullCaps), 'logicalId');
check('an Echo with every capability gets every command', count($full) == count($defs));
$groupCmds = array_column(alexavoixDefs::commandsFor(array('music' => 1, 'group' => 1)), 'logicalId');
check('a speaker group has speech and music but no dialogue nor do not disturb', in_array('speak', $groupCmds) && in_array('play', $groupCmds) && !in_array('interactioninfo', $groupCmds) && !in_array('dndon', $groupCmds));
check('sound select', alexavoixDefs::actionBody('sound', 'S1', array('select' => 'amzn1.sound.lion')) == array('serial' => 'S1', 'action' => 'sound', 'value' => 'amzn1.sound.lion'));
check('do not disturb on', alexavoixDefs::actionBody('dndon', 'S1', array()) == array('serial' => 'S1', 'action' => 'dnd', 'value' => 'on'));
check('bluetooth connect', alexavoixDefs::actionBody('btconnect', 'S1', array('select' => 'AA:BB')) == array('serial' => 'S1', 'action' => 'btConnect', 'value' => 'AA:BB'));
$sh = array_column(alexavoixDefs::smarthomeCommands(array('turnOn', 'turnOff', 'setBrightness')), 'logicalId');
check('smart home commands from the actions', $sh == array('turnOn', 'turnOff', 'setBrightness', 'refresh'));
check('smart home body', alexavoixDefs::smarthomeBody('setBrightness', 'e1', array('slider' => '40')) == array('id' => 'e1', 'action' => 'setBrightness', 'value' => 40.0));
check('smart home refresh has no body', alexavoixDefs::smarthomeBody('refresh', 'e1', array()) === null);

// --- Request bodies
check('speak body', alexavoixDefs::actionBody('speak', 'S1', array('message' => ' Bonjour ', 'title' => '')) == array('serial' => 'S1', 'action' => 'speak', 'text' => 'Bonjour'));
check('speak with volume in title', alexavoixDefs::actionBody('speak', 'S1', array('message' => 'A', 'title' => '60 %'))['volume'] === 60);
check('title that is not a volume is ignored', !isset(alexavoixDefs::actionBody('announcement', 'S1', array('message' => 'A', 'title' => 'Alarme'))['volume']));
check('volume above 100 in title is ignored', !isset(alexavoixDefs::actionBody('speak', 'S1', array('message' => 'A', 'title' => '150'))['volume']));
check('empty message refused', throws(function () { alexavoixDefs::actionBody('speak', 'S1', array('message' => '  ')); }) === 'Message vide');
check('slider', alexavoixDefs::actionBody('volume', 'S1', array('slider' => '42.6')) == array('serial' => 'S1', 'action' => 'volume', 'volume' => 43));
check('slider out of range refused', throws(function () { alexavoixDefs::actionBody('volume', 'S1', array('slider' => 120)); }) !== false);
check('radio select', alexavoixDefs::actionBody('radio', 'S1', array('select' => 's6566')) == array('serial' => 'S1', 'action' => 'radio', 'value' => 's6566'));
check('playlist on Amazon Music by default', alexavoixDefs::actionBody('playList', 'S1', array('message' => 'Rock', 'title' => '')) == array('serial' => 'S1', 'action' => 'music', 'text' => 'Rock', 'value' => 'AMAZON_MUSIC'));
check('playlist on another service', alexavoixDefs::actionBody('playMusicTrack', 'S1', array('message' => 'Rock', 'title' => 'spotify'))['value'] === 'SPOTIFY');
check('reminder', alexavoixDefs::actionBody('reminder', 'S1', array('message' => 'Poubelles', 'title' => '19:30')) == array('serial' => 'S1', 'action' => 'reminder', 'when' => '19:30', 'text' => 'Poubelles'));
check('alarm needs an hour', throws(function () { alexavoixDefs::actionBody('alarm', 'S1', array('title' => '')); }) !== false);
check('alarm', alexavoixDefs::actionBody('alarm', 'S1', array('title' => '+10', 'message' => '')) == array('serial' => 'S1', 'action' => 'alarm', 'when' => '+10'));
check('repeat on', alexavoixDefs::actionBody('repeaton', 'S1', array()) == array('serial' => 'S1', 'action' => 'repeat', 'value' => 'on'));
check('play', alexavoixDefs::actionBody('play', 'S1', array()) == array('serial' => 'S1', 'action' => 'play'));
check('refresh and infos have no body', alexavoixDefs::actionBody('refresh', 'S1', array()) === null && alexavoixDefs::actionBody('title', 'S1', array()) === null);
check('listValue', alexavoixDefs::listValue(array(array('id' => 'a', 'name' => 'Bonne nuit'), array('id' => 'b', 'name' => 'Pop|Rock; 80'))) === 'a|Bonne nuit;b|Pop/Rock, 80');
check('amazon domain', alexavoixDefs::amazonDomain('amazon.de') == 'amazon.de' && alexavoixDefs::amazonDomain('evil.example') == 'amazon.fr');
check('state labels', alexavoixDefs::stateLabel('ok') == 'Connecté à Amazon' && alexavoixDefs::stateLabel('stopped') == 'Démon arrêté');

// --- Daemon events
alexavoix::handleEvent(array('event' => 'state', 'state' => 'login', 'message' => 'Connexion Amazon requise', 'loginUrl' => 'http://192.168.1.20:3457/'));
check('login state saved', config::byKey('daemon_state', 'alexavoix') == 'login' && config::byKey('login_url', 'alexavoix') == 'http://192.168.1.20:3457/');
check('login message shown', isset(message::$messages['alexavoixLogin']));
alexavoix::handleEvent(array('event' => 'state', 'state' => 'ok', 'message' => '', 'loginUrl' => ''));
check('login message removed once connected', !isset(message::$messages['alexavoixLogin']));

// An equipment of another plugin already has the name "Salon"
$other = new eqLogic();
$other->setEqType_name('alexaapi');
$other->setName('Salon');
$other->save();

$devices = array(
  array('serial' => 'S1', 'name' => 'Salon', 'family' => 'ECHO', 'type' => 'A3S5', 'online' => true, 'music' => true, 'alarms' => true, 'reminders' => true, 'bluetooth' => true),
  array('serial' => 'S2', 'name' => 'Cuisine', 'family' => 'KNIGHT', 'type' => 'A4', 'online' => false, 'music' => false, 'alarms' => false, 'reminders' => false),
);
alexavoix::handleEvent(array('event' => 'devices', 'devices' => $devices));
$eqs = eqLogic::byType('alexavoix');
check('two equipments created', count($eqs) == 2);
$salon = eqLogic::byLogicalId('S1', 'alexavoix');
check('name clash resolved', $salon->getName() == 'Salon (alexavoix)');
check('device configuration stored', $salon->getConfiguration('family') == 'ECHO' && $salon->getConfiguration('device_name') == 'Salon');
$cuisine = eqLogic::byLogicalId('S2', 'alexavoix');
$countCmds = function ($eq) { return count(array_filter(cmd::$all, function ($c) use ($eq) { return $c->getEqLogic_id() == $eq->getId(); })); };
check('all commands created for a full Echo', $countCmds($salon) == count($defs));
alexavoix::handleEvent(array('event' => 'devices', 'devices' => array(array('serial' => 'G', 'name' => 'Partout', 'family' => 'WHA', 'online' => true, 'group' => true, 'members' => array('S1', 'S2'), 'music' => true))));
$groupEq = eqLogic::byLogicalId('G', 'alexavoix');
check('speaker group equipment', $groupEq->getConfiguration('group') == 1 && $groupEq->getConfiguration('members') == 'S1,S2' && $countCmds($groupEq) == count($groupCmds));
check('fewer commands for a basic Echo', $countCmds($cuisine) == count($plain) && !is_object($cuisine->getCmd('action', 'play')));
$cmdsBefore = count(cmd::$all);
check('slider linked to its state', $salon->getCmd('action', 'volume')->getValue() == $salon->getCmd('info', 'volumeinfo')->getId());
check('online state', $salon->getCmd('info', 'onLine')->value === 1 && $cuisine->getCmd('info', 'onLine')->value === 0);
check('radio list', $salon->getCmd('action', 'radio')->getConfiguration('listValue') === alexavoixDefs::RADIOS);
check('icon', $salon->getCmd('action', 'play')->getDisplay('icon') === '<i class="fas fa-play"></i>');
check('message placeholders', $salon->getCmd('action', 'speak')->getDisplay('title_placeholder') == 'Volume 0-100 (facultatif)');
$salon->setName('Echo du salon');
$salon->save();
alexavoix::handleEvent(array('event' => 'devices', 'devices' => $devices));
check('second sync creates nothing and keeps the user name', count(eqLogic::byType('alexavoix')) == 3 && $salon->getName() == 'Echo du salon');
check('commands not duplicated', count(cmd::$all) == $cmdsBefore);
alexavoix::handleEvent(array('event' => 'volume', 'serial' => 'S1', 'volume' => 35));
check('volume event updates the state', $salon->getCmd('info', 'volumeinfo')->value === 35);
alexavoix::handleEvent(array('event' => 'player', 'serial' => 'S1', 'player' => array('state' => 'PLAYING', 'title' => 'Get Lucky', 'subText1' => 'Daft Punk', 'repeat' => 1, 'unknownInfo' => 'x')));
check('player event updates the infos', $salon->getCmd('info', 'state')->value === 'PLAYING' && $salon->getCmd('info', 'subText1')->value === 'Daft Punk' && $salon->getCmd('info', 'repeat')->value === 1);
alexavoix::handleEvent(array('event' => 'player', 'serial' => 'S2', 'player' => array('state' => 'PLAYING')));
check('player info ignored on an Echo without player', !is_object($cuisine->getCmd('info', 'state')));
alexavoix::handleEvent(array('event' => 'notifications', 'devices' => array('S1' => array('whennextalarminfo' => '2026-12-14 07:00', 'whennextreminderlabelinfo' => 'Poubelles'))));
check('notifications event', $salon->getCmd('info', 'whennextalarminfo')->value === '2026-12-14 07:00' && $salon->getCmd('info', 'whennextreminderlabelinfo')->value === 'Poubelles');
alexavoix::handleEvent(array('event' => 'routines', 'routines' => array(array('id' => 'r1', 'name' => 'Bonne nuit'))));
check('routines event fills the select of every Echo', $salon->getCmd('action', 'routine')->getConfiguration('listValue') === 'r1|Bonne nuit' && $cuisine->getCmd('action', 'routine')->getConfiguration('listValue') === 'r1|Bonne nuit');
alexavoix::handleEvent(array('event' => 'sounds', 'sounds' => array(array('id' => 'amzn1.sound.lion', 'name' => 'Lion'))));
check('sounds event fills the sound select', $salon->getCmd('action', 'sound')->getConfiguration('listValue') === 'amzn1.sound.lion|Lion');
alexavoix::handleEvent(array('event' => 'status', 'devices' => array('S1' => array('dndinfo' => 1, 'bluetoothDevice' => 'Casque', 'paired' => array(array('id' => 'AA:BB', 'name' => 'Casque'))), 'S2' => array('dndinfo' => 0))));
check('status event: do not disturb and Bluetooth', $salon->getCmd('info', 'dndinfo')->value === 1 && $salon->getCmd('info', 'bluetoothDevice')->value === 'Casque' && $salon->getCmd('action', 'btconnect')->getConfiguration('listValue') === 'AA:BB|Casque');
alexavoix::handleEvent(array('event' => 'activity', 'serial' => 'S1', 'summary' => 'quelle température au salon', 'response' => 'Désolé'));
check('activity event fills the last dialogue', $salon->getCmd('info', 'interactioninfo')->value === 'quelle température au salon' && $salon->getCmd('info', 'alexaresponse')->value === 'Désolé');
alexavoix::handleEvent(array('event' => 'volume', 'serial' => 'UNKNOWN', 'volume' => 35));
alexavoix::handleEvent(null);
check('unknown device and empty events ignored', true);

// --- Commands through the fake daemon
$calls = array();
alexavoix::$transport = function ($method, $path, $body) use (&$calls, $devices) {
  $calls[] = array($method, $path, $body);
  if ($path == '/devices') return $devices;
  if ($path == '/volumes') return array('S1' => 20, 'S2' => 55);
  if ($path == '/routines') return array(array('id' => 'r2', 'name' => 'Départ'));
  return array();
};
$salon->getCmd('action', 'speak')->execute(array('title' => '70', 'message' => 'Intrusion détectée'));
check('speak sent', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'speak', 'text' => 'Intrusion détectée', 'volume' => 70)));
$salon->getCmd('action', 'announcement')->execute(array('message' => 'Le courrier est arrivé'));
check('announcement sent', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'announce', 'text' => 'Le courrier est arrivé')));
$salon->getCmd('action', 'routine')->execute(array('select' => 'r1'));
check('routine sent', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'routine', 'value' => 'r1')));
$salon->getCmd('action', 'volume')->execute(array('slider' => 30));
check('volume sent', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'volume', 'volume' => 30)));
$salon->getCmd('action', 'refresh')->execute(array());
check('refresh syncs devices, volumes, routines, sounds and lists', array_column(array_slice($calls, -5), 1) == array('/devices', '/volumes', '/routines', '/sounds', '/lists'));
// Mute keeps the volume to put it back.
$salon->checkAndUpdateCmd('volumeinfo', 35);
$salon->getCmd('action', 'mute')->execute(array());
check('mute sets the volume to 0', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'volume', 'volume' => 0)) && $salon->getCmd('info', 'volumeinfo')->value === 0);
$salon->getCmd('action', 'unmute')->execute(array());
check('unmute puts the volume back', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'volume', 'volume' => 35)));
// Alexa lists.
$listsData = array(array('id' => 'L1', 'name' => 'Courses', 'type' => 'SHOPPING_LIST', 'items' => array(array('id' => 'i1', 'name' => 'Lait'), array('id' => 'i2', 'name' => 'Œufs'))),
  array('id' => 'L2', 'name' => 'Bricolage', 'type' => 'CUSTOM', 'items' => array()));
alexavoix::handleEvent(array('event' => 'lists', 'lists' => $listsData));
$leq = eqLogic::byLogicalId('lists', 'alexavoix');
check('lists equipment created', is_object($leq) && $leq->isLists() && $leq->getName() == 'Listes Alexa');
check('list items and count', $leq->getCmd('info', 'items_courses')->value === 'Lait, Œufs' && $leq->getCmd('info', 'count_courses')->value === 2);
$k2 = alexavoixDefs::listKey($listsData[1]);
check('own list gets a hashed key', strlen($k2) == 8 && is_object($leq->getCmd('action', 'add_' . $k2)));
$calls = array();
$before = alexavoix::$transport;
alexavoix::$transport = function ($m, $p, $b) use (&$calls, $listsData) { $calls[] = array($m, $p, $b); return $listsData; };
$leq->getCmd('action', 'add_courses')->execute(array('message' => 'Pain'));
check('add to a list', end($calls) == array('POST', '/lists/add', array('list' => 'L1', 'text' => 'Pain')));
$leq->getCmd('action', 'remove_courses')->execute(array('message' => 'Lait'));
check('remove from a list', end($calls) == array('POST', '/lists/remove', array('list' => 'L1', 'text' => 'Lait')));
check('empty item refused', throws(function () use ($leq) { $leq->getCmd('action', 'add_courses')->execute(array('message' => ' ')); }) == 'Article vide');
alexavoix::$transport = $before;
$lh = alexavoixWidget::listsHtml(array('items_courses' => array('id' => 5, 'value' => 'Lait, Œufs'), 'remove_courses' => array('id' => 6, 'value' => ''), 'add_courses' => array('id' => 7, 'value' => '')), array('courses' => 'Courses'));
check('lists widget: removable items and add field', substr_count($lh, 'data-av-remove="6"') == 2 && strpos($lh, 'data-av-add="7"') !== false);
check('smart home lock commands', in_array('lock', array_column(alexavoixDefs::smarthomeCommands(array('setLockState')), 'logicalId'))
  && alexavoixDefs::smarthomeBody('unlock', 'e1', array()) == array('id' => 'e1', 'action' => 'setLockState', 'value' => 'UNLOCKED'));
check('volumes stored', $cuisine->getCmd('info', 'volumeinfo')->value === 55);
check('routines stored', $cuisine->getCmd('action', 'routine')->getConfiguration('listValue') === 'r2|Départ');

// Jeedom interactions answered on the Echo, only when one matches
config::save('interactions', 1, 'alexavoix');
alexavoix::handleEvent(array('event' => 'activity', 'serial' => 'S1', 'summary' => 'quelle température au salon', 'response' => ''));
check('matching interaction spoken on the Echo', end($calls) == array('POST', '/action', array('serial' => 'S1', 'action' => 'speak', 'text' => 'Il fait 21 degrés')));
$n = count($calls);
alexavoix::handleEvent(array('event' => 'activity', 'serial' => 'S1', 'summary' => 'mets de la musique', 'response' => ''));
check('no interaction, nothing spoken', count($calls) == $n);
config::save('interactions', 0, 'alexavoix');

// Smart home devices connected to Alexa
$shCalls = array();
alexavoix::$transport = function ($method, $path, $body) use (&$shCalls) {
  $shCalls[] = array($method, $path, $body);
  if ($path == '/smarthome') return array(array('id' => 'e1', 'applianceId' => 'SKILL_a1', 'name' => 'Prise NOUS', 'category' => 'SMARTPLUG', 'manufacturer' => 'NOUS', 'actions' => array('turnOn', 'turnOff', 'setBrightness')));
  if ($path == '/smarthome/state') return array('SKILL_a1' => array('power' => 1, 'brightness' => 30, 'unknown' => 5));
  return array();
};
check('import creates one equipment', alexavoix::importSmarthome() === 1 && alexavoix::importSmarthome() === 0);
$plug = eqLogic::byLogicalId('sh_SKILL_a1', 'alexavoix');
check('imported device is disabled until the user enables it', $plug->getIsEnable() === 0 && $plug->isSmarthome());
check('smart home commands created', is_object($plug->getCmd('action', 'turnOn')) && is_object($plug->getCmd('action', 'setBrightness')) && !is_object($plug->getCmd('action', 'speak')));
$plug->getCmd('action', 'turnOff')->execute(array());
check('smart home action sent then state read', $shCalls[count($shCalls) - 2] == array('POST', '/smarthome/action', array('id' => 'e1', 'action' => 'turnOff')) && end($shCalls)[1] == '/smarthome/state');
check('infos created on first value', $plug->getCmd('info', 'power')->value === 1 && $plug->getCmd('info', 'brightness')->value === 30 && !is_object($plug->getCmd('info', 'unknown')));
check('slider linked once its info exists', $plug->getCmd('action', 'setBrightness')->getValue() == $plug->getCmd('info', 'brightness')->getId());
alexavoix::$transport = function ($method, $path, $body) use (&$calls, $devices) {
  $calls[] = array($method, $path, $body);
  if ($path == '/volumes') return array();
  if ($path == '/smarthome/state') return array();
  return array();
};

config::save('daemon_state', 'login', 'alexavoix');
$n = count($calls);
alexavoix::cron30();
check('cron30 does nothing while not connected', count($calls) == $n);
config::save('daemon_state', 'ok', 'alexavoix');
alexavoix::cron30();
check('cron30 refreshes the volumes once connected', end($calls)[1] == '/volumes');

alexavoix::$transport = function () { throw new Exception('Session Amazon non connectée (login)'); };
check('daemon errors reach the scenario', throws(function () use ($salon) { $salon->getCmd('action', 'speak')->execute(array('message' => 'x')); }) == 'Session Amazon non connectée (login)');


// Widget body (pure).
check('widget date today', alexavoixWidget::when('2026-12-14 07:00', '2026-12-14') === '07:00');
check('widget date other day', alexavoixWidget::when('2026-12-15 18:30', '2026-12-14') === 'mar. 15/12 18:30');
check('widget date other text kept', alexavoixWidget::when('dans 5 min', '2026-12-14') === 'dans 5 min');
$wcmds = array('speak' => array('id' => 11, 'value' => ''), 'announcement' => array('id' => 12, 'value' => ''),
  'volume' => array('id' => 13, 'value' => ''), 'volumeinfo' => array('id' => 14, 'value' => 40),
  'interactioninfo' => array('id' => 15, 'value' => '<b>quelle heure'));
$wh = alexavoixWidget::html($wcmds);
check('widget speak and announce buttons', strpos($wh, 'data-av-say="11"') !== false && strpos($wh, 'data-av-say="12"') !== false);
check('widget volume slider', strpos($wh, 'data-av-slider="13"') !== false && strpos($wh, 'value="40"') !== false);
check('widget escapes values', strpos($wh, '&lt;b&gt;quelle heure') !== false && strpos($wh, '<b>quelle') === false);
check('widget without player on a plain Echo', strpos($wh, 'av-player') === false);
check('group widget hides last dialogue', strpos(alexavoixWidget::html($wcmds, true), 'av-last') === false);

$wcmds['radio'] = array('id' => 16, 'value' => '', 'list' => 's1|Europe 1;s2|RTL');
$wcmds['routine'] = array('id' => 17, 'value' => '', 'list' => '');
$wh = alexavoixWidget::html($wcmds);
check('widget drawer lists radios, skips empty lists', strpos($wh, 'data-av-select="16"') !== false && strpos($wh, '<option value="s2">RTL</option>') !== false && strpos($wh, 'data-av-select="17"') === false);
$sh = alexavoixWidget::smarthomeHtml(array('power' => array('id' => 1, 'value' => 1), 'turnOn' => array('id' => 2, 'value' => ''), 'turnOff' => array('id' => 3, 'value' => ''),
  'brightness' => array('id' => 4, 'value' => 70), 'setBrightness' => array('id' => 5, 'value' => '')));
check('smart home card: switch on and brightness slider', strpos($sh, 'av-switch av-on') !== false && strpos($sh, 'data-av-slider="5"') !== false && strpos($sh, 'value="70"') !== false);
check('smart home card without actions has no switch', strpos(alexavoixWidget::smarthomeHtml(array('temperature' => array('id' => 1, 'value' => 19.5))), 'av-switch') === false);

echo "\n" . ($fails ? "$fails test(s) FAILED\n" : "All tests passed\n");
exit($fails ? 1 : 0);
