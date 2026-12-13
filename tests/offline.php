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
);
foreach ($files as $to => $from) {
  @mkdir(dirname($root . '/' . $to), 0777, true);
  copy($from, $root . '/' . $to);
}
require_once $root . '/plugins/alexavoix/core/class/alexavoix.class.php';
register_shutdown_function(function () use ($root) {
  exec('rm -rf ' . escapeshellarg($root));
});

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
  if ($d['type'] == 'action' && $d['logicalId'] != 'refresh') check($d['logicalId'] . ' has a daemon action', isset($d['action']));
}
check('every command has an open source icon', count(array_filter($defs, function ($d) { return preg_match('/^fa[rs] fa-[a-z-]+$/', $d['icon']); })) == count($defs));
$plain = array_column(alexavoixDefs::commandsFor(array()), 'logicalId');
$full = array_column(alexavoixDefs::commandsFor(array('music' => 1, 'alarms' => 1, 'reminders' => 1)), 'logicalId');
check('an Echo without player gets no music commands', !in_array('play', $plain) && in_array('speak', $plain) && in_array('routine', $plain));
check('an Echo with every capability gets every command', count($full) == count($defs));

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
  array('serial' => 'S1', 'name' => 'Salon', 'family' => 'ECHO', 'type' => 'A3S5', 'online' => true, 'music' => true, 'alarms' => true, 'reminders' => true),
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
check('fewer commands for a basic Echo', $countCmds($cuisine) == count($plain) && !is_object($cuisine->getCmd('action', 'play')));
check('slider linked to its state', $salon->getCmd('action', 'volume')->getValue() == $salon->getCmd('info', 'volumeinfo')->getId());
check('online state', $salon->getCmd('info', 'onLine')->value === 1 && $cuisine->getCmd('info', 'onLine')->value === 0);
check('radio list', $salon->getCmd('action', 'radio')->getConfiguration('listValue') === alexavoixDefs::RADIOS);
check('icon', $salon->getCmd('action', 'play')->getDisplay('icon') === '<i class="fas fa-play"></i>');
check('message placeholders', $salon->getCmd('action', 'speak')->getDisplay('title_placeholder') == 'Volume 0-100 (facultatif)');
$salon->setName('Echo du salon');
$salon->save();
alexavoix::handleEvent(array('event' => 'devices', 'devices' => $devices));
check('second sync creates nothing and keeps the user name', count(eqLogic::byType('alexavoix')) == 2 && $salon->getName() == 'Echo du salon');
check('commands not duplicated', count(cmd::$all) == count($defs) + count($plain));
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
check('refresh syncs devices, volumes and routines', array_column(array_slice($calls, -3), 1) == array('/devices', '/volumes', '/routines'));
check('volumes stored', $cuisine->getCmd('info', 'volumeinfo')->value === 55);
check('routines stored', $cuisine->getCmd('action', 'routine')->getConfiguration('listValue') === 'r2|Départ');

config::save('daemon_state', 'login', 'alexavoix');
$n = count($calls);
alexavoix::cron30();
check('cron30 does nothing while not connected', count($calls) == $n);
config::save('daemon_state', 'ok', 'alexavoix');
alexavoix::cron30();
check('cron30 refreshes the volumes once connected', end($calls)[1] == '/volumes');

alexavoix::$transport = function () { throw new Exception('Session Amazon non connectée (login)'); };
check('daemon errors reach the scenario', throws(function () use ($salon) { $salon->getCmd('action', 'speak')->execute(array('message' => 'x')); }) == 'Session Amazon non connectée (login)');

echo "\n" . ($fails ? "$fails test(s) FAILED\n" : "All tests passed\n");
exit($fails ? 1 : 0);
