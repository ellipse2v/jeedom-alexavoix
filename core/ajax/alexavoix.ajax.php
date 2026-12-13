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

try {
  require_once __DIR__ . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();

  // State of the Amazon session, for the configuration page
  if (init('action') == 'state') {
    $info = alexavoix::deamon_info();
    $state = $info['state'] == 'ok' ? config::byKey('daemon_state', 'alexavoix', 'starting') : 'stopped';
    ajax::success(array(
      'state' => $state,
      'label' => alexavoixDefs::stateLabel($state),
      'message' => config::byKey('daemon_message', 'alexavoix', ''),
      'loginUrl' => $state == 'login' ? config::byKey('login_url', 'alexavoix', '') : '',
    ));
  }

  // Creates the equipments of the Echo devices of the Amazon account
  if (init('action') == 'sync') {
    ajax::success(alexavoix::syncDevices());
  }

  // Creates disabled equipments for the smart home devices connected to Alexa
  if (init('action') == 'importSmarthome') {
    ajax::success(alexavoix::importSmarthome());
  }

  // Forgets the Amazon session and restarts the daemon (new login needed)
  if (init('action') == 'resetLogin') {
    alexavoix::resetLogin();
    ajax::success();
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
