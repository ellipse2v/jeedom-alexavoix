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

  // Commands of one Echo equipment, in display order. 'value' links an action to its state info.
  public static function commands() {
    return array(
      array('logicalId' => 'speak', 'name' => 'Faire parler Alexa', 'type' => 'action', 'subType' => 'message',
        'display' => array('title_placeholder' => 'Volume 0-100 (facultatif)', 'message_placeholder' => 'Texte à dire')),
      array('logicalId' => 'announcement', 'name' => 'Lancer une annonce', 'type' => 'action', 'subType' => 'message',
        'display' => array('title_placeholder' => 'Volume 0-100 (facultatif)', 'message_placeholder' => 'Texte de l\'annonce')),
      array('logicalId' => 'volume_state', 'name' => 'Volume état', 'type' => 'info', 'subType' => 'numeric', 'unite' => '%',
        'isVisible' => 0),
      array('logicalId' => 'volume', 'name' => 'Volume', 'type' => 'action', 'subType' => 'slider', 'value' => 'volume_state',
        'minValue' => 0, 'maxValue' => 100),
      array('logicalId' => 'online', 'name' => 'En ligne', 'type' => 'info', 'subType' => 'binary', 'isVisible' => 0),
      array('logicalId' => 'refresh', 'name' => 'Rafraîchir', 'type' => 'action', 'subType' => 'other'),
    );
  }

  // Daemon request body of an action command, from the Jeedom options of the command.
  public static function actionBody($logicalId, $serial, array $options) {
    $volume = null;
    if (isset($options['title']) && preg_match('/^\s*(\d{1,3})\s*%?\s*$/', (string) $options['title'], $m) && (int) $m[1] <= 100) {
      $volume = (int) $m[1];
    }
    switch ($logicalId) {
      case 'speak':
      case 'announcement':
        $text = trim(isset($options['message']) ? (string) $options['message'] : '');
        if ($text === '') {
          throw new Exception('Message vide');
        }
        $body = array('serial' => $serial, 'text' => $text);
        if ($volume !== null) {
          $body['volume'] = $volume;
        }
        return array('/' . ($logicalId == 'speak' ? 'speak' : 'announce'), $body);
      case 'volume':
        $v = isset($options['slider']) ? $options['slider'] : null;
        if (!is_numeric($v) || $v < 0 || $v > 100) {
          throw new Exception('Volume invalide : ' . $v);
        }
        return array('/volume', array('serial' => $serial, 'volume' => (int) round($v)));
    }
    return null;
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
