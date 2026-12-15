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

/**
 * Body of the Echo widget, no Jeedom dependency.
 *
 * $cmds: logicalId => array('id' => cmd id, 'value' => current value) for the commands of the equipment.
 * Elements carry data-av-info="<info cmd id>" (live update by the template script) and data-av-cmd="<action cmd id>".
 */
class alexavoixWidget {

  private static function e($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
  }

  private static function id(array $cmds, $logicalId) {
    return isset($cmds[$logicalId]['id']) ? $cmds[$logicalId]['id'] : '';
  }

  private static function val(array $cmds, $logicalId) {
    return isset($cmds[$logicalId]['value']) ? (string) $cmds[$logicalId]['value'] : '';
  }

  private static function button(array $cmds, $logicalId, $icon, $title, $class = '') {
    $id = self::id($cmds, $logicalId);
    if ($id === '') {
      return '';
    }
    return '<button type="button" class="av-btn ' . $class . '" data-av-cmd="' . self::e($id) . '" title="' . self::e($title) . '">'
      . '<i class="' . $icon . '"></i></button>';
  }

  // "2026-12-14 07:00" -> "lun. 07:00" (today: "07:00"); other strings unchanged.
  public static function when($value, $today = null) {
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/', (string) $value, $m)) {
      return (string) $value;
    }
    $today = $today === null ? date('Y-m-d') : $today;
    if ("$m[1]-$m[2]-$m[3]" === $today) {
      return $m[4];
    }
    $days = array('dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.');
    $dow = (int) date('w', mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]));
    return $days[$dow] . ' ' . (int) $m[3] . '/' . $m[2] . ' ' . $m[4];
  }

  // "id|name;id|name" -> options of a <select>.
  private static function options($list) {
    $h = '';
    foreach (explode(';', (string) $list) as $item) {
      $parts = explode('|', $item, 2);
      if (trim($parts[0]) === '') {
        continue;
      }
      $h .= '<option value="' . self::e($parts[0]) . '">' . self::e(isset($parts[1]) ? $parts[1] : $parts[0]) . '</option>';
    }
    return $h;
  }

  private static function range(array $cmds, $action, $info, $min, $max, $step, $unit, $icon, $title) {
    if (self::id($cmds, $action) === '') {
      return '';
    }
    $v = self::val($cmds, $info);
    $v = is_numeric($v) ? 0 + $v : $min;
    return '<div class="av-range" title="' . self::e($title) . '"><i class="' . $icon . '"></i>'
      . '<input type="range" min="' . $min . '" max="' . $max . '" step="' . $step . '" value="' . $v . '"'
      . ' data-av-slider="' . self::e(self::id($cmds, $action)) . '" data-av-info="' . self::e(self::id($cmds, $info)) . '" data-av-kind="range">'
      . '<span class="av-val" data-av-unit="' . self::e($unit) . '">' . $v . ' ' . self::e($unit) . '</span></div>';
  }

  private static function toggle(array $cmds, $info, $on, $off, $icon, $labelOn, $labelOff, $title, $class = '') {
    if (self::id($cmds, $on) === '' || self::id($cmds, $off) === '') {
      return '';
    }
    $isOn = in_array(self::val($cmds, $info), array('1', 'true'), true);
    return '<button type="button" class="av-toggle ' . $class . ($isOn ? ' av-on' : '') . '" title="' . self::e($title) . '"'
      . ' data-av-info="' . self::e(self::id($cmds, $info)) . '" data-av-kind="toggle"'
      . ' data-av-on="' . self::e(self::id($cmds, $on)) . '" data-av-off="' . self::e(self::id($cmds, $off)) . '"'
      . ' data-av-label-on="' . self::e($labelOn) . '" data-av-label-off="' . self::e($labelOff) . '">'
      . '<i class="' . $icon . '"></i> <span>' . self::e($isOn ? $labelOn : $labelOff) . '</span></button>';
  }

  // Echo or speaker group.
  public static function html(array $cmds, $group = false, $today = null) {
    $h = '<div class="av-body">';

    // 1. Daily use: say something, the two ways side by side.
    if (self::id($cmds, 'speak') !== '' || self::id($cmds, 'announcement') !== '') {
      $h .= '<div class="av-say">';
      $h .= '<input type="text" class="av-text" placeholder="Message à dire…" maxlength="1000" enterkeyhint="send">';
      $h .= '<div class="av-say-btns">';
      if (self::id($cmds, 'speak') !== '') {
        $h .= '<button type="button" class="av-pill" data-av-say="' . self::e(self::id($cmds, 'speak')) . '"'
          . ' title="Alexa dit le message avec sa voix (touche Entrée)"><i class="fas fa-comment-dots"></i> Parler</button>';
      }
      if (self::id($cmds, 'announcement') !== '') {
        $h .= '<button type="button" class="av-pill av-pill-alt" data-av-say="' . self::e(self::id($cmds, 'announcement')) . '"'
          . ' title="Carillon puis message, affiché sur l’écran des Echo Show ; pas joué en mode Ne pas déranger">'
          . '<i class="fas fa-bullhorn"></i> Annoncer</button>';
      }
      $h .= '</div></div>';
    }

    // Player: full card while something plays, one line otherwise.
    if (self::id($cmds, 'play') !== '') {
      $playing = strtoupper(self::val($cmds, 'state')) === 'PLAYING';
      $title = self::val($cmds, 'title');
      $cover = self::val($cmds, 'url');
      $h .= '<div class="av-player' . ($title === '' ? ' av-idle' : '') . '" data-av-state="' . self::e(self::id($cmds, 'state')) . '">';
      $h .= '<div class="av-cover" data-av-info="' . self::e(self::id($cmds, 'url')) . '" data-av-kind="cover"'
        . ($cover !== '' ? ' style="background-image:url(\'' . self::e($cover) . '\')"' : '') . '><i class="fas fa-music"></i></div>';
      $h .= '<div class="av-track">';
      $h .= '<div class="av-title" data-av-info="' . self::e(self::id($cmds, 'title')) . '">' . ($title === '' ? 'Aucune lecture' : self::e($title)) . '</div>';
      $h .= '<div class="av-artist" data-av-info="' . self::e(self::id($cmds, 'subText1')) . '">' . self::e(self::val($cmds, 'subText1')) . '</div>';
      $h .= '</div><div class="av-controls">';
      $h .= self::button($cmds, 'previous', 'fas fa-step-backward', 'Précédent', 'av-full');
      $h .= '<button type="button" class="av-btn av-play' . ($playing ? ' av-is-playing' : '') . '"'
        . ' data-av-play="' . self::e(self::id($cmds, 'play')) . '" data-av-pause="' . self::e(self::id($cmds, 'pause')) . '" title="Lecture / pause">'
        . '<i class="fas fa-play"></i><i class="fas fa-pause"></i></button>';
      $h .= self::button($cmds, 'next', 'fas fa-step-forward', 'Suivant', 'av-full');
      $h .= '</div></div>';
    }

    $vol = self::range($cmds, 'volume', 'volumeinfo', 0, 100, 5, '%', 'fas fa-volume-down', 'Volume');
    if ($vol !== '' && self::id($cmds, 'mute') !== '' && self::id($cmds, 'unmute') !== '') {
      $muted = self::val($cmds, 'volumeinfo') === '0';
      $vol = str_replace('<i class="fas fa-volume-down"></i>', '<button type="button" class="av-btn av-mute' . ($muted ? ' av-on' : '') . '" title="Couper / remettre le son"'
        . ' data-av-mute="' . self::e(self::id($cmds, 'mute')) . '" data-av-unmute="' . self::e(self::id($cmds, 'unmute')) . '">'
        . '<i class="fas fa-volume-down"></i><i class="fas fa-volume-mute"></i></button>', $vol);
    }
    $h .= $vol;

    // 2. Occasional use, folded: routines, radios, sounds.
    $more = '';
    foreach (array(
      'routine' => array('fas fa-magic', 'Routine'),
      'radio' => array('fas fa-broadcast-tower', 'Radio'),
      'sound' => array('fas fa-volume-up', 'Son'),
    ) as $logicalId => $def) {
      $id = self::id($cmds, $logicalId);
      $opts = $id === '' ? '' : self::options(isset($cmds[$logicalId]['list']) ? $cmds[$logicalId]['list'] : '');
      if ($opts === '') {
        continue;
      }
      $more .= '<div class="av-pick"><i class="' . $def[0] . '" title="' . $def[1] . '"></i>'
        . '<select aria-label="' . $def[1] . '">' . $opts . '</select>'
        . '<button type="button" class="av-btn av-go" data-av-select="' . self::e($id) . '" title="' . $def[1] . ' : lancer"><i class="fas fa-play"></i></button></div>';
    }
    if ($more !== '') {
      // Panel drawn over the card: Jeedom widgets have a fixed size, an inline drawer would be cut off.
      $h .= '<button type="button" class="av-more-btn" title="Routines, radios, sons"><i class="fas fa-ellipsis-h"></i> Plus</button>';
      $h .= '<div class="av-panel" hidden><button type="button" class="av-back"><i class="fas fa-chevron-left"></i> Retour</button>' . $more . '</div>';
    }

    // 3. Glanceable footer: next alarm / timer / reminder, Do Not Disturb, last dialogue.
    $chips = '';
    foreach (array(
      'whennextalarminfo' => array('fas fa-bell', 'Prochaine alarme'),
      'whennexttimerinfo' => array('fas fa-hourglass-half', 'Prochain minuteur'),
      'whennextreminderinfo' => array('fas fa-sticky-note', 'Prochain rappel'),
    ) as $logicalId => $def) {
      $id = self::id($cmds, $logicalId);
      if ($id === '') {
        continue;
      }
      $v = self::val($cmds, $logicalId);
      $label = $logicalId === 'whennextreminderinfo' && self::val($cmds, 'whennextreminderlabelinfo') !== ''
        ? ' · ' . self::e(self::val($cmds, 'whennextreminderlabelinfo')) : '';
      $chips .= '<span class="av-chip' . ($v === '' ? ' av-hidden' : '') . '" title="' . $def[1] . '"><i class="' . $def[0] . '"></i> '
        . '<span data-av-info="' . self::e($id) . '" data-av-kind="when">' . self::e(self::when($v, $today)) . '</span>' . $label . '</span>';
    }
    $chips .= self::toggle($cmds, 'dndinfo', 'dndon', 'dndoff', 'fas fa-moon', 'Ne pas déranger', 'Disponible', 'Ne pas déranger : cliquer pour changer', 'av-chip av-dnd');
    if ($chips !== '') {
      $h .= '<div class="av-chips">' . $chips . '</div>';
    }
    if (!$group && self::id($cmds, 'interactioninfo') !== '') {
      $last = self::val($cmds, 'interactioninfo');
      $h .= '<div class="av-last' . ($last === '' ? ' av-hidden' : '') . '" title="Dernière phrase entendue par Alexa">'
        . '<i class="fas fa-quote-left"></i> <span data-av-info="' . self::e(self::id($cmds, 'interactioninfo')) . '">' . self::e($last) . '</span></div>';
    }
    return $h . '</div>';
  }

  // Items of a list as removable chips (the info holds "item, item, ...").
  public static function listItems($value, $removeId) {
    $h = '';
    foreach (array_filter(array_map('trim', explode(', ', (string) $value)), 'strlen') as $item) {
      $h .= '<span class="av-chip av-item">' . self::e($item)
        . ($removeId !== '' ? '<button type="button" class="av-x" data-av-remove="' . self::e($removeId) . '" data-av-item="' . self::e($item) . '" title="Retirer">×</button>' : '')
        . '</span>';
    }
    return $h;
  }

  // "Listes Alexa": for each list its items and a field to add one. $names: list key => list name.
  public static function listsHtml(array $cmds, array $names) {
    $h = '<div class="av-body av-lists">';
    if (count($names) == 0) {
      $h .= '<div class="av-last">Aucune liste</div>';
    }
    foreach ($names as $key => $name) {
      $remove = self::id($cmds, 'remove_' . $key);
      $items = self::val($cmds, 'items_' . $key);
      $h .= '<div class="av-list"><div class="av-list-name">' . self::e($name) . '</div>';
      $h .= '<div class="av-chips av-list-items" data-av-info="' . self::e(self::id($cmds, 'items_' . $key)) . '" data-av-kind="items" data-av-remove-id="' . self::e($remove) . '">'
        . self::listItems($items, $remove) . '</div>';
      if (self::id($cmds, 'add_' . $key) !== '') {
        $h .= '<div class="av-add"><input type="text" class="av-text" placeholder="Ajouter…" maxlength="200" enterkeyhint="done">'
          . '<button type="button" class="av-btn av-go" data-av-add="' . self::e(self::id($cmds, 'add_' . $key)) . '" title="Ajouter"><i class="fas fa-plus"></i></button></div>';
      }
      $h .= '</div>';
    }
    return $h . '</div>';
  }

  // Smart home device connected to Alexa (plug, light, thermostat, sensor).
  public static function smarthomeHtml(array $cmds) {
    $h = '<div class="av-body av-sh">';
    $power = self::toggle($cmds, 'power', 'turnOn', 'turnOff', 'fas fa-power-off', 'Allumé', 'Éteint', 'Allumer / éteindre', 'av-switch')
      . self::toggle($cmds, 'lock', 'lock', 'unlock', 'fas fa-lock', 'Verrouillé', 'Ouvert', 'Verrouiller / déverrouiller', 'av-switch av-lock');
    $reading = '';
    foreach (array(
      'temperature' => array('fas fa-thermometer-half', '°C'),
      'detection' => array('fas fa-eye', ''),
    ) as $logicalId => $def) {
      if (self::id($cmds, $logicalId) === '') {
        continue;
      }
      $v = self::val($cmds, $logicalId);
      if ($logicalId === 'detection') {
        $reading .= '<span class="av-reading" title="Détection"><i class="' . $def[0] . '"></i> <span data-av-info="' . self::e(self::id($cmds, $logicalId)) . '" data-av-kind="detect">'
          . ($v === '1' ? 'Détection' : 'Rien') . '</span></span>';
      } else {
        $reading .= '<span class="av-reading av-big"><span data-av-info="' . self::e(self::id($cmds, $logicalId)) . '">' . self::e($v) . '</span><small>' . $def[1] . '</small></span>';
      }
    }
    if ($reading === '' && $power !== '') {
      $lit = in_array(self::val($cmds, 'power'), array('1', 'true'), true);
      $reading = '<i class="av-sh-icon fas fa-' . (self::id($cmds, 'setBrightness') !== '' ? 'lightbulb' : 'plug') . ($lit ? ' av-lit' : '') . '"'
        . ' data-av-info="' . self::e(self::id($cmds, 'power')) . '" data-av-kind="lit"></i>';
    }
    if ($power !== '' || $reading !== '') {
      $h .= '<div class="av-sh-top">' . $reading . $power . '</div>';
    }
    $h .= self::range($cmds, 'setBrightness', 'brightness', 0, 100, 5, '%', 'fas fa-sun', 'Luminosité');
    $h .= self::range($cmds, 'setPercentage', 'percentage', 0, 100, 5, '%', 'fas fa-percent', 'Pourcentage');
    $h .= self::range($cmds, 'setTargetTemperature', 'targetSetpoint', 5, 30, 0.5, '°C', 'fas fa-thermometer-three-quarters', 'Consigne');
    if (self::id($cmds, 'reachable') !== '' && self::val($cmds, 'reachable') === '0') {
      $h .= '<div class="av-last"><i class="fas fa-exclamation-triangle"></i> Appareil injoignable</div>';
    }
    return $h . '</div>';
  }
}
