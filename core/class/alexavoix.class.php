<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/../php/alexavoixDefs.php';
require_once __DIR__ . '/../php/alexavoixWidget.php';

class alexavoix extends eqLogic {

  const CAPS = array('music', 'alarms', 'reminders', 'bluetooth', 'group');

  // Replaces the HTTP call to the daemon in tests: function ($method, $path, $body) returning the result.
  public static $transport = null;

  /*     * ************************ Daemon ****************************** */

  public static function dataDir() {
    return realpath(__DIR__ . '/../..') . '/data';
  }

  private static function pidFile() {
    return jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';
  }

  public static function daemonPort() {
    return (int) config::byKey('daemon_port', __CLASS__, alexavoixDefs::DAEMON_PORT);
  }

  // Address of Jeedom as seen by the browser used for the Amazon login (the login proxy must be opened with it).
  public static function proxyIp() {
    $ip = trim(config::byKey('proxy_ip', __CLASS__, ''));
    if ($ip === '') {
      $ip = network::getNetworkAccess('internal', 'ip', '', false);
    }
    return $ip;
  }

  public static function deamon_info() {
    $return = array('log' => __CLASS__, 'state' => 'nok', 'launchable' => 'ok');
    $pidFile = self::pidFile();
    if (file_exists($pidFile)) {
      if (@posix_getsid((int) trim(file_get_contents($pidFile)))) {
        $return['state'] = 'ok';
      } else {
        shell_exec(system::getCmdSudo() . 'rm -f ' . escapeshellarg($pidFile) . ' 2>&1 > /dev/null');
      }
    }
    if (self::proxyIp() == '') {
      $return['launchable'] = 'nok';
      $return['launchable_message'] = __('Adresse IP de Jeedom inconnue : renseignez-la dans la configuration du plugin', __FILE__);
    }
    return $return;
  }

  public static function deamon_start() {
    self::deamon_stop();
    $info = self::deamon_info();
    if ($info['launchable'] != 'ok') {
      throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
    }
    $dir = realpath(__DIR__ . '/../../resources/alexavoixd');
    $dataDir = self::dataDir();
    if (!is_dir($dataDir)) {
      mkdir($dataDir, 0770, true);
    }
    $callback = network::getNetworkAccess('internal', 'http:127.0.0.1:port:comp') . '/plugins/alexavoix/core/php/jeeAlexavoix.php';
    $args = array(
      '--apikey' => jeedom::getApiKey(__CLASS__),
      '--callback' => $callback,
      '--port' => self::daemonPort(),
      '--datadir' => $dataDir,
      '--proxyip' => self::proxyIp(),
      '--proxyport' => (int) config::byKey('proxy_port', __CLASS__, alexavoixDefs::PROXY_PORT),
      '--amazon' => alexavoixDefs::amazonDomain(config::byKey('amazon_domain', __CLASS__, 'amazon.fr')),
      '--activity' => config::byKey('activity', __CLASS__, 1) ? 1 : 0,
      '--loglevel' => self::daemonLogLevel(),
      '--pid' => self::pidFile(),
    );
    $cmd = 'cd ' . escapeshellarg($dir) . ' && node alexavoixd.js';
    foreach ($args as $k => $v) {
      $cmd .= ' ' . $k . ' ' . escapeshellarg((string) $v);
    }
    log::add(__CLASS__, 'info', 'Lancement du démon');
    exec($cmd . ' >> ' . log::getPathToLog(__CLASS__ . '_daemon') . ' 2>&1 &');
    for ($i = 0; $i < 30; $i++) {
      sleep(1);
      if (self::deamon_info()['state'] == 'ok') {
        message::removeAll(__CLASS__, 'unableStartDeamon');
        return true;
      }
    }
    log::add(__CLASS__, 'error', __('Impossible de lancer le démon, consultez le log alexavoix_daemon', __FILE__), 'unableStartDeamon');
    return false;
  }

  public static function deamon_stop() {
    $pidFile = self::pidFile();
    if (file_exists($pidFile)) {
      system::kill((int) trim(file_get_contents($pidFile)));
    }
    system::kill('alexavoixd.js');
    sleep(1);
    config::save('daemon_state', '', __CLASS__);
  }

  private static function daemonLogLevel() {
    $level = log::convertLogLevel(log::getLogLevel(__CLASS__));
    return in_array($level, array('debug', 'info', 'warning', 'error'), true) ? $level : 'info';
  }

  // Sends a request to the daemon and returns its "result".
  public static function daemonRequest($method, $path, $body = null) {
    if (self::$transport !== null) {
      return call_user_func(self::$transport, $method, $path, $body);
    }
    $ch = curl_init('http://127.0.0.1:' . self::daemonPort() . $path);
    $headers = array('X-Apikey: ' . jeedom::getApiKey(__CLASS__), 'Content-Type: application/json');
    curl_setopt_array($ch, array(
      CURLOPT_CUSTOMREQUEST => $method,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_CONNECTTIMEOUT => 3,
      CURLOPT_TIMEOUT => 30,
    ));
    if ($body !== null) {
      curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    $errno = curl_errno($ch);
    curl_close($ch);
    if ($raw === false) {
      if ($errno == 28) {
        throw new Exception(__('Le démon alexavoix ne répond pas : Amazon est trop lent ou limite les demandes', __FILE__));
      }
      throw new Exception(__('Démon alexavoix injoignable', __FILE__) . ' : ' . $err);
    }
    $data = json_decode($raw, true);
    if ($code != 200 || !is_array($data) || !array_key_exists('result', $data)) {
      throw new Exception(is_array($data) && isset($data['error']) ? $data['error'] : 'HTTP ' . $code);
    }
    return $data['result'];
  }

  /*     * ************************ Daemon events ********************** */

  // Called by core/php/jeeAlexavoix.php with the events of the daemon.
  public static function handleEvent($data) {
    if (!is_array($data) || !isset($data['event'])) {
      return;
    }
    switch ($data['event']) {
      case 'state':
        $state = (string) $data['state'];
        config::save('daemon_state', $state, __CLASS__);
        config::save('daemon_message', (string) ($data['message'] ?? ''), __CLASS__);
        config::save('login_url', (string) ($data['loginUrl'] ?? ''), __CLASS__);
        if ($state == 'login') {
          message::add(__CLASS__, __('Connexion à Amazon requise : ouvrez la page de configuration du plugin alexavoix', __FILE__), '', 'alexavoixLogin');
        } elseif ($state == 'ok') {
          message::removeAll(__CLASS__, 'alexavoixLogin');
        } elseif ($state == 'error') {
          log::add(__CLASS__, 'error', 'Session Amazon : ' . ($data['message'] ?? ''));
        }
        log::add(__CLASS__, 'info', 'Etat du démon : ' . $state);
        break;
      case 'devices':
        self::updateDevices(isset($data['devices']) && is_array($data['devices']) ? $data['devices'] : array());
        break;
      case 'volume':
        $eq = eqLogic::byLogicalId((string) $data['serial'], __CLASS__);
        if (is_object($eq)) {
          $eq->checkAndUpdateCmd('volumeinfo', (int) $data['volume']);
        }
        break;
      case 'player':
        $eq = eqLogic::byLogicalId((string) $data['serial'], __CLASS__);
        if (is_object($eq) && isset($data['player']) && is_array($data['player'])) {
          $eq->updateInfos($data['player']);
        }
        break;
      case 'notifications':
        foreach (isset($data['devices']) && is_array($data['devices']) ? $data['devices'] : array() as $serial => $infos) {
          $eq = eqLogic::byLogicalId((string) $serial, __CLASS__);
          if (is_object($eq) && is_array($infos)) {
            $eq->updateInfos($infos);
          }
        }
        break;
      case 'routines':
        self::updateRoutines(isset($data['routines']) && is_array($data['routines']) ? $data['routines'] : array());
        break;
      case 'sounds':
        self::updateListValue('sound', alexavoixDefs::listValue(isset($data['sounds']) && is_array($data['sounds']) ? $data['sounds'] : array()));
        break;
      case 'lists':
        self::updateLists(isset($data['lists']) && is_array($data['lists']) ? $data['lists'] : array());
        break;
      case 'status':
        foreach (isset($data['devices']) && is_array($data['devices']) ? $data['devices'] : array() as $serial => $infos) {
          $eq = eqLogic::byLogicalId((string) $serial, __CLASS__);
          if (!is_object($eq) || !is_array($infos)) {
            continue;
          }
          if (isset($infos['paired']) && is_array($infos['paired'])) {
            $eq->setCmdListValue('btconnect', alexavoixDefs::listValue($infos['paired']));
            unset($infos['paired']);
          }
          $eq->updateInfos($infos);
        }
        break;
      case 'activity':
        $eq = eqLogic::byLogicalId((string) $data['serial'], __CLASS__);
        if (is_object($eq)) {
          $eq->updateInfos(array('interactioninfo' => (string) $data['summary'], 'alexaresponse' => (string) ($data['response'] ?? '')));
          if (config::byKey('interactions', __CLASS__, 0)) {
            $eq->replyWithInteraction((string) $data['summary']);
          }
        }
        break;
    }
  }

  // Answers a sentence said to an Echo with the Jeedom interactions, only when an interaction matches it.
  public function replyWithInteraction($sentence) {
    if ($sentence === '' || !class_exists('interactQuery') || !is_object(interactQuery::recognize($sentence))) {
      return;
    }
    $result = interactQuery::tryToReply($sentence);
    $reply = trim(is_array($result) && isset($result['reply']) ? (string) $result['reply'] : '');
    if ($reply === '') {
      return;
    }
    log::add(__CLASS__, 'info', $this->getHumanName() . ' interaction « ' . $sentence . ' » : ' . $reply);
    try {
      self::daemonRequest('POST', '/action', array('serial' => $this->getLogicalId(), 'action' => 'speak', 'text' => $reply));
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', 'Réponse de l\'interaction : ' . $e->getMessage());
    }
  }

  // Sets the choices of a select command of this equipment.
  public function setCmdListValue($logicalId, $list) {
    $cmd = $this->getCmd('action', $logicalId);
    if (is_object($cmd) && $cmd->getConfiguration('listValue') !== $list) {
      $cmd->setConfiguration('listValue', $list);
      $cmd->save();
    }
  }

  // Sets the choices of a select command on every Echo.
  public static function updateListValue($logicalId, $list) {
    foreach (eqLogic::byType(__CLASS__) as $eq) {
      $eq->setCmdListValue($logicalId, $list);
    }
  }

  // Sets the info commands of this equipment that exist (others are ignored).
  public function updateInfos(array $values) {
    foreach ($values as $logicalId => $value) {
      $cmd = $this->getCmd('info', $logicalId);
      if (is_object($cmd)) {
        $this->checkAndUpdateCmd($logicalId, is_bool($value) ? (int) $value : $value);
      }
    }
  }

  // Choices of the "Lancer une routine" command of every Echo.
  public static function updateRoutines(array $routines) {
    self::updateListValue('routine', alexavoixDefs::listValue($routines));
  }

  // Creates an equipment for each new device, updates the others. Returns the number of created equipments.
  public static function updateDevices(array $devices) {
    $created = 0;
    foreach ($devices as $device) {
      if (!isset($device['serial']) || $device['serial'] === '') {
        continue;
      }
      $eq = eqLogic::byLogicalId($device['serial'], __CLASS__);
      if (!is_object($eq)) {
        $eq = new alexavoix();
        $eq->setEqType_name(__CLASS__);
        $eq->setLogicalId($device['serial']);
        $eq->setIsEnable(1);
        $eq->setIsVisible(1);
        $eq->setName($device['name']);
        foreach (alexavoix::CAPS as $cap) {
          $eq->setConfiguration($cap, empty($device[$cap]) ? 0 : 1);
        }
        try {
          $eq->save();
        } catch (Exception $e) {
          // The name is taken in this object (for instance by the equipment of another Alexa plugin)
          $eq->setName($device['name'] . ' (alexavoix)');
          $eq->save();
        }
        $created++;
        log::add(__CLASS__, 'info', 'Nouvel appareil : ' . $device['name'] . ' (' . $device['serial'] . ')');
      }
      $eq->setConfiguration('device_name', $device['name']);
      $eq->setConfiguration('family', $device['family'] ?? '');
      $eq->setConfiguration('type', $device['type'] ?? '');
      foreach (alexavoix::CAPS as $cap) {
        $eq->setConfiguration($cap, empty($device[$cap]) ? 0 : 1);
      }
      $eq->setConfiguration('members', isset($device['members']) && is_array($device['members']) ? implode(',', $device['members']) : '');
      $eq->save();
      $eq->checkAndUpdateCmd('onLine', empty($device['online']) ? 0 : 1);
    }
    return $created;
  }

  public static function syncDevices() {
    $created = self::updateDevices(self::daemonRequest('GET', '/devices'));
    self::refreshVolumes();
    try {
      self::updateRoutines(self::daemonRequest('GET', '/routines'));
      self::updateListValue('sound', alexavoixDefs::listValue(self::daemonRequest('GET', '/sounds')));
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', 'Routines et sons : ' . $e->getMessage());
    }
    try {
      self::updateLists(self::daemonRequest('GET', '/lists'));
    } catch (Exception $e) {
      log::add(__CLASS__, 'warning', 'Listes : ' . $e->getMessage());
    }
    return $created;
  }

  public static function refreshVolumes() {
    $volumes = self::daemonRequest('GET', '/volumes');
    foreach (eqLogic::byType(__CLASS__, true) as $eq) {
      if (isset($volumes[$eq->getLogicalId()])) {
        $eq->checkAndUpdateCmd('volumeinfo', (int) $volumes[$eq->getLogicalId()]);
      }
    }
  }

  public static function cron30() {
    if (config::byKey('daemon_state', __CLASS__) != 'ok') {
      return;
    }
    try {
      self::refreshVolumes();
    } catch (Exception $e) {
      log::add(__CLASS__, 'debug', 'Volumes : ' . $e->getMessage());
    }
  }

  /*     * ************** Alexa lists (shopping, to-do...) ************* */

  public function isLists() {
    return $this->getConfiguration('kind') === 'lists';
  }

  // "Listes Alexa" equipment: one item info, one count and add / remove actions per list, created as lists appear.
  public static function updateLists(array $lists) {
    $eq = eqLogic::byLogicalId('lists', __CLASS__);
    if (!is_object($eq)) {
      if (count($lists) == 0) {
        return;
      }
      $eq = new alexavoix();
      $eq->setEqType_name(__CLASS__);
      $eq->setLogicalId('lists');
      $eq->setIsEnable(1);
      $eq->setIsVisible(1);
      $eq->setName('Listes Alexa');
      $eq->setConfiguration('kind', 'lists');
      try {
        $eq->save();
      } catch (Exception $e) {
        $eq->setName('Listes Alexa (alexavoix)');
        $eq->save();
      }
    }
    foreach ($lists as $list) {
      if (!isset($list['id'], $list['name'])) {
        continue;
      }
      $key = alexavoixDefs::listKey($list);
      foreach (alexavoixDefs::listCommands($list) as $def) {
        $cmd = $eq->getCmd(null, $def['logicalId']);
        if (!is_object($cmd)) {
          $cmd = new alexavoixCmd();
          $cmd->setLogicalId($def['logicalId']);
          $cmd->setEqLogic_id($eq->getId());
          $cmd->setName($def['name']);
          $cmd->setType($def['type']);
          $cmd->setSubType($def['subType']);
          $cmd->setIsVisible($def['isVisible'] ?? 1);
          if (isset($def['icon'])) {
            $cmd->setDisplay('icon', '<i class="' . $def['icon'] . '"></i>');
          }
          foreach ($def['display'] ?? array() as $k => $v) {
            $cmd->setDisplay($k, $v);
          }
        }
        if ($cmd->getConfiguration('listId') !== $list['id']) {
          $cmd->setConfiguration('listId', $list['id']);
          $cmd->save();
        }
      }
      $names = array();
      foreach (isset($list['items']) && is_array($list['items']) ? $list['items'] : array() as $item) {
        $names[] = (string) $item['name'];
      }
      $eq->checkAndUpdateCmd('items_' . $key, implode(', ', $names));
      $eq->checkAndUpdateCmd('count_' . $key, count($names));
    }
  }

  /*     * ************** Smart home devices connected to Alexa ************* */

  public function isSmarthome() {
    return $this->getConfiguration('kind') === 'smarthome';
  }

  // Creates an equipment, disabled, for each smart home device not imported yet. Returns the number created.
  public static function importSmarthome() {
    $created = 0;
    foreach (self::daemonRequest('GET', '/smarthome') as $device) {
      $logicalId = 'sh_' . $device['applianceId'];
      if (is_object(eqLogic::byLogicalId($logicalId, __CLASS__))) {
        continue;
      }
      $eq = new alexavoix();
      $eq->setEqType_name(__CLASS__);
      $eq->setLogicalId($logicalId);
      $eq->setIsEnable(0);
      $eq->setIsVisible(1);
      $eq->setName($device['name']);
      $eq->setConfiguration('kind', 'smarthome');
      $eq->setConfiguration('entityId', $device['id']);
      $eq->setConfiguration('applianceId', $device['applianceId']);
      $eq->setConfiguration('family', $device['category'] ?? '');
      $eq->setConfiguration('manufacturer', $device['manufacturer'] ?? '');
      $eq->setConfiguration('actions', implode(',', $device['actions'] ?? array()));
      try {
        $eq->save();
      } catch (Exception $e) {
        $eq->setName($device['name'] . ' (alexavoix)');
        $eq->save();
      }
      $created++;
    }
    return $created;
  }

  // Reads the states of the given (or all enabled) smart home equipments.
  public static function refreshSmarthome(array $eqs = null) {
    if ($eqs === null) {
      $eqs = array_filter(eqLogic::byType(__CLASS__, true), function ($eq) {
        return $eq->isSmarthome();
      });
    }
    $byAppliance = array();
    foreach ($eqs as $eq) {
      $byAppliance[$eq->getConfiguration('applianceId')] = $eq;
    }
    if (count($byAppliance) == 0) {
      return;
    }
    $states = self::daemonRequest('POST', '/smarthome/state', array('ids' => array_keys($byAppliance)));
    foreach ($states as $applianceId => $values) {
      if (isset($byAppliance[$applianceId]) && is_array($values)) {
        $byAppliance[$applianceId]->updateSmarthomeInfos($values);
      }
    }
  }

  // Sets the infos of a smart home equipment, creating those Amazon reports for the first time.
  public function updateSmarthomeInfos(array $values) {
    foreach ($values as $key => $value) {
      if (!isset(alexavoixDefs::SMARTHOME_INFOS[$key])) {
        continue;
      }
      $cmd = $this->getCmd('info', $key);
      if (!is_object($cmd)) {
        $def = alexavoixDefs::SMARTHOME_INFOS[$key];
        $cmd = new alexavoixCmd();
        $cmd->setLogicalId($key);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setName($def['name']);
        $cmd->setType('info');
        $cmd->setSubType($def['subType']);
        $cmd->setIsVisible(1);
        if (isset($def['unite'])) {
          $cmd->setUnite($def['unite']);
        }
        $cmd->setDisplay('icon', '<i class="' . $def['icon'] . '"></i>');
        $cmd->save();
        $this->linkSmarthomeSliders();
      }
      $this->checkAndUpdateCmd($key, $value);
    }
  }

  // Links each slider to the info it sets, once that info exists.
  private function linkSmarthomeSliders() {
    foreach (alexavoixDefs::smarthomeCommands(explode(',', $this->getConfiguration('actions', ''))) as $def) {
      if (!isset($def['link'])) {
        continue;
      }
      $cmd = $this->getCmd('action', $def['logicalId']);
      $info = $this->getCmd('info', $def['link']);
      if (is_object($cmd) && is_object($info) && $cmd->getValue() != $info->getId()) {
        $cmd->setValue($info->getId());
        $cmd->save();
      }
    }
  }

  public static function cron5() {
    if (config::byKey('daemon_state', __CLASS__) != 'ok') {
      return;
    }
    try {
      self::refreshSmarthome();
    } catch (Exception $e) {
      log::add(__CLASS__, 'debug', 'Appareils connectés : ' . $e->getMessage());
    }
  }

  // Forgets the Amazon session: a new login through the proxy is needed.
  public static function resetLogin() {
    self::deamon_stop();
    foreach (array('cookie.json', 'formerDataStore.json') as $file) {
      $path = self::dataDir() . '/' . $file;
      if (file_exists($path)) {
        unlink($path);
      }
    }
    log::add(__CLASS__, 'info', 'Session Amazon effacée');
    self::deamon_start();
  }

  /*     * ************************ Equipment ************************** */

  // Own widget: Echo card (message, player, volume, more, next alarms) or smart home card (switch, sliders).
  public function toHtml($_version = 'dashboard') {
    if (!$this->getConfiguration('widget', 1)) {
      return parent::toHtml($_version);
    }
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $cmds = array();
    foreach ($this->getCmd() as $cmd) {
      $cmds[$cmd->getLogicalId()] = array(
        'id' => $cmd->getId(),
        'value' => $cmd->getType() == 'info' ? $cmd->execCmd() : '',
        'list' => $cmd->getConfiguration('listValue', ''),
      );
    }
    $smarthome = $this->isSmarthome();
    $online = $this->getCmd('info', $smarthome ? 'reachable' : 'onLine');
    $replace['#online_id#'] = is_object($online) ? $online->getId() : '';
    $replace['#online#'] = is_object($online) && in_array($online->execCmd(), array('0', 0, false), true) ? '0' : '1';
    if ($this->isLists()) {
      $names = array();
      foreach ($this->getCmd('info') as $cmd) {
        if (strpos($cmd->getLogicalId(), 'items_') === 0) {
          $names[substr($cmd->getLogicalId(), 6)] = $cmd->getName();
        }
      }
      $replace['#alexavoix#'] = alexavoixWidget::listsHtml($cmds, $names);
    } else {
      $replace['#alexavoix#'] = $smarthome ? alexavoixWidget::smarthomeHtml($cmds) : alexavoixWidget::html($cmds, (bool) $this->getConfiguration('group', 0));
    }
    return $this->postToHtml($_version, template_replace($replace, getTemplate('core', jeedom::versionAlias($_version), 'alexavoix', 'alexavoix')));
  }

  // Creates the missing commands for the capabilities of the Echo; existing commands keep the user's settings.
  public function postSave() {
    if ($this->isLists()) {
      return;
    }
    if ($this->isSmarthome()) {
      $defs = alexavoixDefs::smarthomeCommands(explode(',', $this->getConfiguration('actions', '')));
    } else {
      $caps = array();
      foreach (self::CAPS as $cap) {
        $caps[$cap] = $this->getConfiguration($cap, 0);
      }
      $defs = alexavoixDefs::commandsFor($caps);
    }
    $order = 0;
    $byLogical = array();
    foreach ($defs as $def) {
      $cmd = $this->getCmd(null, $def['logicalId']);
      if (!is_object($cmd)) {
        $cmd = new alexavoixCmd();
        $cmd->setLogicalId($def['logicalId']);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setName($def['name']);
        $cmd->setType($def['type']);
        $cmd->setSubType($def['subType']);
        $cmd->setOrder($order);
        $cmd->setIsVisible($def['isVisible'] ?? 1);
        if (isset($def['unite'])) {
          $cmd->setUnite($def['unite']);
        }
        if (isset($def['minValue'])) {
          $cmd->setConfiguration('minValue', $def['minValue']);
          $cmd->setConfiguration('maxValue', $def['maxValue']);
        }
        if (isset($def['listValue'])) {
          $cmd->setConfiguration('listValue', $def['listValue']);
        }
        if (isset($def['icon'])) {
          $cmd->setDisplay('icon', '<i class="' . $def['icon'] . '"></i>');
        }
        foreach ($def['display'] ?? array() as $k => $v) {
          $cmd->setDisplay($k, $v);
        }
      }
      if (isset($def['link'])) {
        $info = isset($byLogical[$def['link']]) ? $byLogical[$def['link']] : $this->getCmd('info', $def['link']);
        if (is_object($info)) {
          $cmd->setValue($info->getId());
        }
      }
      $cmd->save();
      $byLogical[$def['logicalId']] = $cmd;
      $order++;
    }
  }
}

class alexavoixCmd extends cmd {

  public function execute($_options = array()) {
    $eq = $this->getEqLogic();
    if ($eq->isSmarthome()) {
      $body = alexavoixDefs::smarthomeBody($this->getLogicalId(), $eq->getConfiguration('entityId'), is_array($_options) ? $_options : array());
      if ($body !== null) {
        log::add('alexavoix', 'debug', $eq->getHumanName() . ' ' . json_encode($body));
        alexavoix::daemonRequest('POST', '/smarthome/action', $body);
        sleep(1);
      }
      alexavoix::refreshSmarthome(array($eq));
      return;
    }
    if ($eq->isLists()) {
      $req = alexavoixDefs::listRequest($this->getLogicalId(), $this->getConfiguration('listId'), is_array($_options) ? $_options : array());
      if ($req !== null) {
        alexavoix::updateLists(alexavoix::daemonRequest('POST', $req[0], $req[1]));
      }
      return;
    }
    if ($this->getLogicalId() == 'refresh') {
      alexavoix::syncDevices();
      return;
    }
    // Mute: volume 0, the previous volume is kept to put the sound back.
    if (in_array($this->getLogicalId(), array('mute', 'unmute'), true)) {
      $info = $eq->getCmd('info', 'volumeinfo');
      $current = is_object($info) ? (int) $info->execCmd() : 0;
      if ($this->getLogicalId() == 'mute') {
        if ($current > 0) {
          $eq->setConfiguration('mute_volume', $current);
          $eq->save(true);
        }
        $volume = 0;
      } else {
        $volume = $current > 0 ? $current : (int) $eq->getConfiguration('mute_volume', 30);
      }
      alexavoix::daemonRequest('POST', '/action', alexavoixDefs::actionBody('volume', $eq->getLogicalId(), array('slider' => $volume)));
      $eq->checkAndUpdateCmd('volumeinfo', $volume);
      return;
    }
    $body = alexavoixDefs::actionBody($this->getLogicalId(), $eq->getLogicalId(), is_array($_options) ? $_options : array());
    if ($body === null) {
      return;
    }
    log::add('alexavoix', 'debug', $eq->getHumanName() . ' ' . json_encode($body, JSON_UNESCAPED_UNICODE));
    alexavoix::daemonRequest('POST', '/action', $body);
  }
}
