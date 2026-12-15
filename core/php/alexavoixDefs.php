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

// Definitions and helpers of the alexavoix plugin with no Jeedom dependency (tested by tests/offline.php).
class alexavoixDefs {
  const DAEMON_PORT = 55066;
  const PROXY_PORT = 3457;
  const AMAZON_DOMAINS = array('amazon.fr', 'amazon.de', 'amazon.co.uk', 'amazon.it', 'amazon.es', 'amazon.com', 'amazon.ca');

  const RADIOS = 's6566|Europe 1;s6617|RTL;s2960|Nostalgie';

  // Commands of one Echo equipment, in display order, with the logicalIds of the plugin Alexa-API.
  //   cap:    device capability needed (music, alarms, reminders), none = every Echo
  //   action: daemon action; input: how the Jeedom options become the request (see actionBody)
  //   link:   info shown by an action (slider value); const: fixed value sent with the action
  public static function commands() {
    return array_map(function ($def) {
      $def['icon'] = self::ICONS[$def['logicalId']];
      return $def;
    }, self::definitions());
  }

  private static function definitions() {
    $vol = array('title_placeholder' => 'Volume 0-100 (facultatif)');
    $noTitle = array('title_disable' => 1);
    return array(
      // Voice
      array('logicalId' => 'speak', 'name' => 'Faire parler Alexa', 'type' => 'action', 'subType' => 'message', 'action' => 'speak', 'input' => 'text',
        'display' => $vol + array('message_placeholder' => 'Texte à dire')),
      array('logicalId' => 'announcement', 'name' => 'Lancer une annonce', 'type' => 'action', 'subType' => 'message', 'action' => 'announce', 'input' => 'text',
        'display' => $vol + array('message_placeholder' => 'Texte de l\'annonce')),
      array('logicalId' => 'speakssml', 'name' => 'Faire parler Alexa en SSML', 'type' => 'action', 'subType' => 'message', 'action' => 'ssml', 'input' => 'text',
        'isVisible' => 0, 'display' => $vol + array('message_placeholder' => '<speak>...</speak>')),
      array('logicalId' => 'textCommand', 'name' => 'Parler à Alexa', 'type' => 'action', 'subType' => 'message', 'action' => 'textCommand', 'input' => 'text',
        'display' => $vol + array('message_placeholder' => 'Demande, ex. : quel temps fait-il')),
      array('logicalId' => 'announcementgroup', 'name' => 'Lancer une annonce générale', 'type' => 'action', 'subType' => 'message', 'action' => 'announceAll', 'input' => 'text',
        'isVisible' => 0, 'display' => $noTitle + array('message_placeholder' => 'Annonce sur tous les Echo')),
      array('logicalId' => 'push', 'name' => 'Notification push', 'type' => 'action', 'subType' => 'message', 'action' => 'push', 'input' => 'text',
        'isVisible' => 0, 'display' => $noTitle + array('message_placeholder' => 'Notification sur le téléphone (application Alexa)')),
      array('logicalId' => 'routine', 'name' => 'Lancer une routine', 'type' => 'action', 'subType' => 'select', 'action' => 'routine', 'input' => 'select',
        'listValue' => ''),
      array('logicalId' => 'sound', 'name' => 'Jouer un son', 'type' => 'action', 'subType' => 'select', 'action' => 'sound', 'input' => 'select',
        'listValue' => ''),
      // Last dialogue (real time connection)
      array('logicalId' => 'interactioninfo', 'name' => 'Dernier dialogue avec Alexa', 'type' => 'info', 'subType' => 'string', 'nogroup' => true),
      array('logicalId' => 'alexaresponse', 'name' => 'Dernière réponse d\'Alexa', 'type' => 'info', 'subType' => 'string', 'nogroup' => true, 'isVisible' => 0),
      // Do not disturb and Bluetooth
      array('logicalId' => 'dndinfo', 'name' => 'Ne pas déranger', 'type' => 'info', 'subType' => 'binary', 'nogroup' => true, 'isVisible' => 0),
      array('logicalId' => 'dndon', 'name' => 'Ne pas déranger On', 'type' => 'action', 'subType' => 'other', 'action' => 'dnd', 'const' => 'on', 'nogroup' => true, 'isVisible' => 0),
      array('logicalId' => 'dndoff', 'name' => 'Ne pas déranger Off', 'type' => 'action', 'subType' => 'other', 'action' => 'dnd', 'const' => 'off', 'nogroup' => true, 'isVisible' => 0),
      array('logicalId' => 'bluetoothDevice', 'name' => 'Est connecté en Bluetooth', 'type' => 'info', 'subType' => 'string', 'cap' => 'bluetooth', 'isVisible' => 0),
      array('logicalId' => 'btconnect', 'name' => 'Connecter en Bluetooth', 'type' => 'action', 'subType' => 'select', 'action' => 'btConnect', 'input' => 'select', 'cap' => 'bluetooth',
        'listValue' => '', 'isVisible' => 0),
      array('logicalId' => 'btdisconnect', 'name' => 'Déconnecter le Bluetooth', 'type' => 'action', 'subType' => 'other', 'action' => 'btDisconnect', 'cap' => 'bluetooth', 'isVisible' => 0),
      // Volume
      array('logicalId' => 'volumeinfo', 'name' => 'Volume Info', 'type' => 'info', 'subType' => 'numeric', 'unite' => '%', 'isVisible' => 0),
      array('logicalId' => 'volume', 'name' => 'Volume', 'type' => 'action', 'subType' => 'slider', 'action' => 'volume', 'input' => 'slider',
        'link' => 'volumeinfo', 'minValue' => 0, 'maxValue' => 100),
      array('logicalId' => 'mute', 'name' => 'Couper le son', 'type' => 'action', 'subType' => 'other', 'isVisible' => 0),
      array('logicalId' => 'unmute', 'name' => 'Remettre le son', 'type' => 'action', 'subType' => 'other', 'isVisible' => 0),
      array('logicalId' => 'onLine', 'name' => 'En ligne', 'type' => 'info', 'subType' => 'binary', 'isVisible' => 0),
      // Music player (plugin Alexa - Amazon Music)
      array('logicalId' => 'state', 'name' => 'Etat lecture', 'type' => 'info', 'subType' => 'string', 'cap' => 'music'),
      array('logicalId' => 'title', 'name' => 'Titre', 'type' => 'info', 'subType' => 'string', 'cap' => 'music'),
      array('logicalId' => 'subText1', 'name' => 'Artiste', 'type' => 'info', 'subType' => 'string', 'cap' => 'music'),
      array('logicalId' => 'subText2', 'name' => 'Album', 'type' => 'info', 'subType' => 'string', 'cap' => 'music'),
      array('logicalId' => 'providerName', 'name' => 'Fournisseur de musique', 'type' => 'info', 'subType' => 'string', 'cap' => 'music'),
      array('logicalId' => 'url', 'name' => 'Pochette', 'type' => 'info', 'subType' => 'string', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'mediaLength', 'name' => 'Durée', 'type' => 'info', 'subType' => 'numeric', 'unite' => 's', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'mediaProgress', 'name' => 'Position', 'type' => 'info', 'subType' => 'numeric', 'unite' => 's', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'repeat', 'name' => 'Répétition', 'type' => 'info', 'subType' => 'binary', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'shuffle', 'name' => 'Aléatoire', 'type' => 'info', 'subType' => 'binary', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'previous', 'name' => 'Previous', 'type' => 'action', 'subType' => 'other', 'action' => 'previous', 'cap' => 'music'),
      array('logicalId' => 'pause', 'name' => 'Pause', 'type' => 'action', 'subType' => 'other', 'action' => 'pause', 'cap' => 'music'),
      array('logicalId' => 'play', 'name' => 'Play', 'type' => 'action', 'subType' => 'other', 'action' => 'play', 'cap' => 'music'),
      array('logicalId' => 'next', 'name' => 'Next', 'type' => 'action', 'subType' => 'other', 'action' => 'next', 'cap' => 'music'),
      array('logicalId' => 'rwd', 'name' => 'Rwd', 'type' => 'action', 'subType' => 'other', 'action' => 'rewind', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'fwd', 'name' => 'Fwd', 'type' => 'action', 'subType' => 'other', 'action' => 'forward', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'repeaton', 'name' => 'Repeat On', 'type' => 'action', 'subType' => 'other', 'action' => 'repeat', 'const' => 'on', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'repeatoff', 'name' => 'Repeat Off', 'type' => 'action', 'subType' => 'other', 'action' => 'repeat', 'const' => 'off', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'shuffleon', 'name' => 'Shuffle On', 'type' => 'action', 'subType' => 'other', 'action' => 'shuffle', 'const' => 'on', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'shuffleoff', 'name' => 'Shuffle Off', 'type' => 'action', 'subType' => 'other', 'action' => 'shuffle', 'const' => 'off', 'cap' => 'music', 'isVisible' => 0),
      array('logicalId' => 'playList', 'name' => 'Ecouter une playlist', 'type' => 'action', 'subType' => 'message', 'action' => 'music', 'input' => 'search', 'cap' => 'music',
        'display' => array('title_placeholder' => 'Service : AMAZON_MUSIC (défaut), SPOTIFY, DEEZER...', 'message_placeholder' => 'Nom de la playlist')),
      array('logicalId' => 'playMusicTrack', 'name' => 'Ecouter une piste musicale', 'type' => 'action', 'subType' => 'message', 'action' => 'music', 'input' => 'search', 'cap' => 'music',
        'display' => array('title_placeholder' => 'Service : AMAZON_MUSIC (défaut), SPOTIFY, DEEZER...', 'message_placeholder' => 'Titre, artiste ou album')),
      array('logicalId' => 'radio', 'name' => 'Ecouter une radio', 'type' => 'action', 'subType' => 'select', 'action' => 'radio', 'input' => 'select', 'cap' => 'music',
        'listValue' => self::RADIOS),
      // Alarms, timers and reminders
      array('logicalId' => 'whennextalarminfo', 'name' => 'Prochaine Alarme', 'type' => 'info', 'subType' => 'string', 'cap' => 'alarms'),
      array('logicalId' => 'whennextmusicalalarminfo', 'name' => 'Prochaine Alarme Musicale', 'type' => 'info', 'subType' => 'string', 'cap' => 'alarms', 'isVisible' => 0),
      array('logicalId' => 'whennexttimerinfo', 'name' => 'Prochain Minuteur', 'type' => 'info', 'subType' => 'string', 'cap' => 'alarms'),
      array('logicalId' => 'alarm', 'name' => 'Lancer une alarme', 'type' => 'action', 'subType' => 'message', 'action' => 'alarm', 'input' => 'when', 'cap' => 'alarms',
        'display' => array('title_placeholder' => 'Heure : HH:MM, AAAA-MM-JJ HH:MM ou +minutes', 'message_disable' => 1)),
      array('logicalId' => 'deleteallalarms', 'name' => 'Supprimer les alarmes', 'type' => 'action', 'subType' => 'other', 'action' => 'deleteAlarms', 'const' => 'Alarm', 'cap' => 'alarms', 'isVisible' => 0),
      array('logicalId' => 'whennextreminderinfo', 'name' => 'Prochain Rappel', 'type' => 'info', 'subType' => 'string', 'cap' => 'reminders'),
      array('logicalId' => 'whennextreminderlabelinfo', 'name' => 'Libellé du prochain rappel', 'type' => 'info', 'subType' => 'string', 'cap' => 'reminders'),
      array('logicalId' => 'reminder', 'name' => 'Envoyer un rappel', 'type' => 'action', 'subType' => 'message', 'action' => 'reminder', 'input' => 'when', 'cap' => 'reminders',
        'display' => array('title_placeholder' => 'Heure : HH:MM, AAAA-MM-JJ HH:MM ou +minutes', 'message_placeholder' => 'Texte du rappel')),
      array('logicalId' => 'refresh', 'name' => 'Rafraîchir', 'type' => 'action', 'subType' => 'other'),
    );
  }

  // Font Awesome 5 Free icons (open source, shipped with Jeedom) of the commands.
  const ICONS = array(
    'speak' => 'fas fa-comment-dots', 'announcement' => 'fas fa-bullhorn', 'speakssml' => 'fas fa-code',
    'textCommand' => 'fas fa-microphone', 'announcementgroup' => 'fas fa-broadcast-tower', 'push' => 'fas fa-mobile-alt',
    'routine' => 'fas fa-list-ol', 'volumeinfo' => 'fas fa-volume-up', 'volume' => 'fas fa-volume-up', 'mute' => 'fas fa-volume-mute', 'unmute' => 'fas fa-volume-up', 'onLine' => 'fas fa-wifi',
    'state' => 'fas fa-music', 'title' => 'fas fa-compact-disc', 'subText1' => 'fas fa-user', 'subText2' => 'fas fa-record-vinyl',
    'providerName' => 'fas fa-headphones', 'url' => 'far fa-image', 'mediaLength' => 'fas fa-hourglass-half',
    'mediaProgress' => 'fas fa-hourglass-start', 'repeat' => 'fas fa-redo', 'shuffle' => 'fas fa-random',
    'previous' => 'fas fa-step-backward', 'pause' => 'fas fa-pause', 'play' => 'fas fa-play', 'next' => 'fas fa-step-forward',
    'rwd' => 'fas fa-backward', 'fwd' => 'fas fa-forward', 'repeaton' => 'fas fa-redo', 'repeatoff' => 'fas fa-redo',
    'shuffleon' => 'fas fa-random', 'shuffleoff' => 'fas fa-random', 'playList' => 'fas fa-list', 'playMusicTrack' => 'fas fa-music',
    'radio' => 'fas fa-podcast', 'whennextalarminfo' => 'fas fa-bell', 'whennextmusicalalarminfo' => 'fas fa-bell',
    'whennexttimerinfo' => 'fas fa-stopwatch', 'alarm' => 'fas fa-bell', 'deleteallalarms' => 'fas fa-bell-slash',
    'whennextreminderinfo' => 'fas fa-calendar-check', 'whennextreminderlabelinfo' => 'fas fa-sticky-note',
    'reminder' => 'fas fa-calendar-plus', 'refresh' => 'fas fa-sync',
    'sound' => 'fas fa-drum', 'interactioninfo' => 'fas fa-comments', 'alexaresponse' => 'fas fa-reply',
    'dndinfo' => 'fas fa-moon', 'dndon' => 'fas fa-moon', 'dndoff' => 'far fa-moon',
    'bluetoothDevice' => 'fas fa-headphones-alt', 'btconnect' => 'fas fa-link', 'btdisconnect' => 'fas fa-unlink',
  );

  public static function command($logicalId) {
    foreach (self::commands() as $def) {
      if ($def['logicalId'] === $logicalId) {
        return $def;
      }
    }
    return null;
  }

  // Commands an Echo gets from its capabilities, e.g. array('music' => true, 'alarms' => false, 'group' => false).
  // A speaker group (group = true) has no 'nogroup' command.
  public static function commandsFor(array $caps) {
    return array_values(array_filter(self::commands(), function ($def) use ($caps) {
      if (!empty($caps['group']) && !empty($def['nogroup'])) {
        return false;
      }
      return !isset($def['cap']) || !empty($caps[$def['cap']]);
    }));
  }

  /* ---------------- Smart home devices connected to Alexa ---------------- */

  // Infos of a smart home device, created when Amazon first reports the value (key of the daemon => command).
  const SMARTHOME_INFOS = array(
    'power' => array('name' => 'Etat', 'subType' => 'binary', 'icon' => 'fas fa-power-off'),
    'brightness' => array('name' => 'Luminosité', 'subType' => 'numeric', 'unite' => '%', 'icon' => 'fas fa-sun'),
    'percentage' => array('name' => 'Pourcentage', 'subType' => 'numeric', 'unite' => '%', 'icon' => 'fas fa-percent'),
    'temperature' => array('name' => 'Température', 'subType' => 'numeric', 'unite' => '°C', 'icon' => 'fas fa-thermometer-half'),
    'targetSetpoint' => array('name' => 'Consigne', 'subType' => 'numeric', 'unite' => '°C', 'icon' => 'fas fa-thermometer-three-quarters'),
    'detection' => array('name' => 'Détection', 'subType' => 'binary', 'icon' => 'fas fa-eye'),
    'reachable' => array('name' => 'Joignable', 'subType' => 'binary', 'icon' => 'fas fa-wifi'),
    'range' => array('name' => 'Valeur', 'subType' => 'numeric', 'icon' => 'fas fa-tachometer-alt'),
    'lock' => array('name' => 'Verrouillé', 'subType' => 'binary', 'icon' => 'fas fa-lock'),
  );

  // Action commands of a smart home device from the actions Amazon lists for it.
  public static function smarthomeCommands(array $actions) {
    $defs = array();
    if (in_array('turnOn', $actions)) {
      $defs[] = array('logicalId' => 'turnOn', 'name' => 'Allumer', 'type' => 'action', 'subType' => 'other', 'icon' => 'fas fa-toggle-on');
    }
    if (in_array('turnOff', $actions)) {
      $defs[] = array('logicalId' => 'turnOff', 'name' => 'Eteindre', 'type' => 'action', 'subType' => 'other', 'icon' => 'fas fa-toggle-off');
    }
    if (in_array('setBrightness', $actions)) {
      $defs[] = array('logicalId' => 'setBrightness', 'name' => 'Régler la luminosité', 'type' => 'action', 'subType' => 'slider', 'link' => 'brightness',
        'minValue' => 0, 'maxValue' => 100, 'icon' => 'fas fa-sun');
    }
    if (in_array('setPercentage', $actions)) {
      $defs[] = array('logicalId' => 'setPercentage', 'name' => 'Régler le pourcentage', 'type' => 'action', 'subType' => 'slider', 'link' => 'percentage',
        'minValue' => 0, 'maxValue' => 100, 'icon' => 'fas fa-percent');
    }
    if (in_array('setTargetTemperature', $actions)) {
      $defs[] = array('logicalId' => 'setTargetTemperature', 'name' => 'Régler la consigne', 'type' => 'action', 'subType' => 'slider', 'link' => 'targetSetpoint',
        'minValue' => 5, 'maxValue' => 30, 'icon' => 'fas fa-thermometer-three-quarters');
    }
    if (in_array('setLockState', $actions) || in_array('lockAction', $actions)) {
      $defs[] = array('logicalId' => 'lock', 'name' => 'Verrouiller', 'type' => 'action', 'subType' => 'other', 'icon' => 'fas fa-lock');
      $defs[] = array('logicalId' => 'unlock', 'name' => 'Déverrouiller', 'type' => 'action', 'subType' => 'other', 'icon' => 'fas fa-lock-open');
    }
    $defs[] = array('logicalId' => 'refresh', 'name' => 'Rafraîchir', 'type' => 'action', 'subType' => 'other', 'icon' => 'fas fa-sync');
    return $defs;
  }

  /* ---------------- Alexa lists (shopping, to-do...) ---------------- */

  // Short key of a list in command logicalIds: courses, taches, or a hash for the user's own lists.
  public static function listKey(array $list) {
    $type = isset($list['type']) ? $list['type'] : '';
    if ($type == 'SHOPPING_LIST') {
      return 'courses';
    }
    if ($type == 'TO_DO_LIST') {
      return 'taches';
    }
    return substr(md5((string) $list['id']), 0, 8);
  }

  // Commands of a list on the "Listes Alexa" equipment.
  public static function listCommands(array $list) {
    $k = self::listKey($list);
    $n = (string) $list['name'];
    return array(
      array('logicalId' => 'items_' . $k, 'name' => $n, 'type' => 'info', 'subType' => 'string', 'icon' => 'fas fa-list-ul'),
      array('logicalId' => 'count_' . $k, 'name' => 'Nombre ' . $n, 'type' => 'info', 'subType' => 'numeric', 'isVisible' => 0),
      array('logicalId' => 'add_' . $k, 'name' => 'Ajouter à ' . $n, 'type' => 'action', 'subType' => 'message', 'icon' => 'fas fa-plus',
        'display' => array('title_disable' => 1, 'message_placeholder' => 'Article')),
      array('logicalId' => 'remove_' . $k, 'name' => 'Retirer de ' . $n, 'type' => 'action', 'subType' => 'message', 'icon' => 'fas fa-minus',
        'display' => array('title_disable' => 1, 'message_placeholder' => 'Article'), 'isVisible' => 0),
    );
  }

  // Daemon route and body of a list command; null for other commands.
  public static function listRequest($logicalId, $listId, array $options) {
    if (!preg_match('/^(add|remove)_/', $logicalId, $m)) {
      return null;
    }
    $text = isset($options['message']) ? trim((string) $options['message']) : '';
    if ($text === '') {
      throw new Exception('Article vide');
    }
    return array('/lists/' . $m[1], array('list' => $listId, 'text' => $text));
  }

  // Daemon request body (POST /smarthome/action) of a smart home action; null when nothing is sent.
  public static function smarthomeBody($logicalId, $entityId, array $options) {
    if (in_array($logicalId, array('turnOn', 'turnOff'), true)) {
      return array('id' => $entityId, 'action' => $logicalId);
    }
    if (in_array($logicalId, array('lock', 'unlock'), true)) {
      return array('id' => $entityId, 'action' => 'setLockState', 'value' => $logicalId == 'lock' ? 'LOCKED' : 'UNLOCKED');
    }
    if (in_array($logicalId, array('setBrightness', 'setPercentage', 'setTargetTemperature'), true)) {
      $v = isset($options['slider']) ? $options['slider'] : null;
      if (!is_numeric($v)) {
        throw new Exception('Valeur invalide : ' . $v);
      }
      return array('id' => $entityId, 'action' => $logicalId, 'value' => (float) $v);
    }
    return null;
  }

  // Daemon request body (POST /action) of an action command, from the Jeedom options; null when nothing is sent.
  public static function actionBody($logicalId, $serial, array $options) {
    $def = self::command($logicalId);
    if ($def === null || !isset($def['action'])) {
      return null;
    }
    $body = array('serial' => $serial, 'action' => $def['action']);
    $title = isset($options['title']) ? trim((string) $options['title']) : '';
    $text = isset($options['message']) ? trim((string) $options['message']) : '';
    switch (isset($def['input']) ? $def['input'] : '') {
      case 'text':
        if ($text === '') {
          throw new Exception('Message vide');
        }
        $body['text'] = $text;
        if (preg_match('/^(\d{1,3})\s*%?$/', $title, $m) && (int) $m[1] <= 100) {
          $body['volume'] = (int) $m[1];
        }
        break;
      case 'search':
        if ($text === '') {
          throw new Exception('Message vide');
        }
        $body['text'] = $text;
        $body['value'] = preg_match('/^[A-Z_]{3,}$/', strtoupper($title)) ? strtoupper($title) : 'AMAZON_MUSIC';
        break;
      case 'when':
        if ($title === '') {
          throw new Exception('Heure manquante (champ titre) : HH:MM, AAAA-MM-JJ HH:MM ou +minutes');
        }
        $body['when'] = $title;
        if ($def['action'] == 'reminder') {
          if ($text === '') {
            throw new Exception('Message vide');
          }
          $body['text'] = $text;
        }
        break;
      case 'select':
        $value = isset($options['select']) ? trim((string) $options['select']) : '';
        if ($value === '') {
          throw new Exception('Aucun choix');
        }
        $body['value'] = $value;
        break;
      case 'slider':
        $v = isset($options['slider']) ? $options['slider'] : null;
        if (!is_numeric($v) || $v < 0 || $v > 100) {
          throw new Exception('Volume invalide : ' . $v);
        }
        $body['volume'] = (int) round($v);
        break;
    }
    if (isset($def['const'])) {
      $body['value'] = $def['const'];
    }
    return $body;
  }

  // listValue of a select command ("id|name;id|name") from [{id, name}].
  public static function listValue(array $items) {
    $parts = array();
    foreach ($items as $item) {
      if (!isset($item['id'], $item['name'])) {
        continue;
      }
      $clean = function ($s) {
        return trim(str_replace(array('|', ';'), array('/', ','), (string) $s));
      };
      $parts[] = $clean($item['id']) . '|' . $clean($item['name']);
    }
    return implode(';', $parts);
  }

  // State label shown on the configuration page.
  public static function stateLabel($state) {
    $labels = array(
      'ok' => 'Connecté à Amazon',
      'login' => 'Connexion Amazon requise',
      'error' => 'Erreur',
      'starting' => 'Démarrage',
    );
    return isset($labels[$state]) ? $labels[$state] : 'Démon arrêté';
  }

  // Amazon domain from the configuration, amazon.fr when unknown.
  public static function amazonDomain($value) {
    return in_array($value, self::AMAZON_DOMAINS, true) ? $value : 'amazon.fr';
  }
}
