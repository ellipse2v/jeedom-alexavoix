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
check('the two commands of the old plugin keep their names', in_array('Faire parler Alexa', array_column($defs, 'name')) && in_array('Lancer une annonce', array_column($defs, 'name')));
foreach ($defs as $d) {
  if (isset($d['value'])) check($d['logicalId'] . ' value refers to an earlier info', array_search($d['value'], $ids) < array_search($d['logicalId'], $ids));
}

// --- Request bodies
check('speak body', alexavoixDefs::actionBody('speak', 'S1', array('message' => ' Bonjour ', 'title' => '')) == array('/speak', array('serial' => 'S1', 'text' => 'Bonjour')));
check('speak with volume in title', alexavoixDefs::actionBody('speak', 'S1', array('message' => 'A', 'title' => '60 %')) == array('/speak', array('serial' => 'S1', 'text' => 'A', 'volume' => 60)));
check('title that is not a volume is ignored', alexavoixDefs::actionBody('announcement', 'S1', array('message' => 'A', 'title' => 'Alarme')) == array('/announce', array('serial' => 'S1', 'text' => 'A')));
check('volume above 100 in title is ignored', !isset(alexavoixDefs::actionBody('speak', 'S1', array('message' => 'A', 'title' => '150'))[1]['volume']));
check('empty message refused', throws(function () { alexavoixDefs::actionBody('speak', 'S1', array('message' => '  ')); }) === 'Message vide');
check('slider', alexavoixDefs::actionBody('volume', 'S1', array('slider' => '42.6')) == array('/volume', array('serial' => 'S1', 'volume' => 43)));
check('slider out of range refused', throws(function () { alexavoixDefs::actionBody('volume', 'S1', array('slider' => 120)); }) !== false);
check('refresh has no body', alexavoixDefs::actionBody('refresh', 'S1', array()) === null);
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
  array('serial' => 'S1', 'name' => 'Salon', 'family' => 'ECHO', 'type' => 'A3S5', 'online' => true),
  array('serial' => 'S2', 'name' => 'Cuisine', 'family' => 'KNIGHT', 'type' => 'A4', 'online' => false),
);
alexavoix::handleEvent(array('event' => 'devices', 'devices' => $devices));
$eqs = eqLogic::byType('alexavoix');
check('two equipments created', count($eqs) == 2);
$salon = eqLogic::byLogicalId('S1', 'alexavoix');
check('name clash resolved', $salon->getName() == 'Salon (alexavoix)');
check('device configuration stored', $salon->getConfiguration('family') == 'ECHO' && $salon->getConfiguration('device_name') == 'Salon');
check('all commands created', count(array_filter(cmd::$all, function ($c) use ($salon) { return $c->getEqLogic_id() == $salon->getId(); })) == count($defs));
check('slider linked to its state', $salon->getCmd('action', 'volume')->getValue() == $salon->getCmd('info', 'volume_state')->getId());
check('online state', $salon->getCmd('info', 'online')->value === 1 && eqLogic::byLogicalId('S2', 'alexavoix')->getCmd('info', 'online')->value === 0);
check('message placeholders', $salon->getCmd('action', 'speak')->getDisplay('title_placeholder') == 'Volume 0-100 (facultatif)');
$salon->setName('Echo du salon');
$salon->save();
alexavoix::handleEvent(array('event' => 'devices', 'devices' => $devices));
check('second sync creates nothing and keeps the user name', count(eqLogic::byType('alexavoix')) == 2 && $salon->getName() == 'Echo du salon');
check('commands not duplicated', count(cmd::$all) == 2 * count($defs));
alexavoix::handleEvent(array('event' => 'volume', 'serial' => 'S1', 'volume' => 35));
check('volume event updates the state', $salon->getCmd('info', 'volume_state')->value === 35);
alexavoix::handleEvent(array('event' => 'volume', 'serial' => 'UNKNOWN', 'volume' => 35));
alexavoix::handleEvent(null);
check('unknown device and empty events ignored', true);

// --- Commands through the fake daemon
$calls = array();
alexavoix::$transport = function ($method, $path, $body) use (&$calls, $devices) {
  $calls[] = array($method, $path, $body);
  if ($path == '/devices') return $devices;
  if ($path == '/volumes') return array('S1' => 20, 'S2' => 55);
  return array();
};
$salon->getCmd('action', 'speak')->execute(array('title' => '70', 'message' => 'Intrusion détectée'));
check('speak sent', end($calls) == array('POST', '/speak', array('serial' => 'S1', 'text' => 'Intrusion détectée', 'volume' => 70)));
$salon->getCmd('action', 'announcement')->execute(array('message' => 'Le courrier est arrivé'));
check('announcement sent', end($calls) == array('POST', '/announce', array('serial' => 'S1', 'text' => 'Le courrier est arrivé')));
$salon->getCmd('action', 'volume')->execute(array('slider' => 30));
check('volume sent', end($calls) == array('POST', '/volume', array('serial' => 'S1', 'volume' => 30)));
$salon->getCmd('action', 'refresh')->execute(array());
check('refresh syncs devices and volumes', $calls[count($calls) - 2][1] == '/devices' && end($calls)[1] == '/volumes');
check('volumes stored', eqLogic::byLogicalId('S2', 'alexavoix')->getCmd('info', 'volume_state')->value === 55);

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
