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

// Events posted by the alexavoix daemon (state of the Amazon session, devices, volume).
require_once __DIR__ . '/../../../../core/php/core.inc.php';

if (!jeedom::apiAccess(init('apikey'), 'alexavoix')) {
  http_response_code(401);
  echo 'Unauthorized';
  die();
}
$data = json_decode(file_get_contents('php://input'), true);
try {
  alexavoix::handleEvent($data);
  echo 'ok';
} catch (Exception $e) {
  log::add('alexavoix', 'error', 'Evénement du démon : ' . $e->getMessage());
  http_response_code(500);
  echo 'error';
}
