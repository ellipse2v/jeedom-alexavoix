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

  public static function html(array $cmds, $group = false, $today = null) {
    $h = '<div class="av-body">';

    // Say something: the two ways to make the Echo talk, side by side.
    if (self::id($cmds, 'speak') !== '' || self::id($cmds, 'announcement') !== '') {
      $h .= '<div class="av-say">';
      $h .= '<input type="text" class="av-text" placeholder="Message à dire…" maxlength="1000">';
      $h .= '<div class="av-say-btns">';
      if (self::id($cmds, 'speak') !== '') {
        $h .= '<button type="button" class="av-pill" data-av-say="' . self::e(self::id($cmds, 'speak')) . '"'
          . ' title="Alexa lit le message avec sa voix, sans signal sonore">'
          . '<i class="fas fa-comment-dots"></i> Parler</button>';
      }
      if (self::id($cmds, 'announcement') !== '') {
        $h .= '<button type="button" class="av-pill av-pill-alt" data-av-say="' . self::e(self::id($cmds, 'announcement')) . '"'
          . ' title="Carillon puis message, affiché sur l’écran des Echo Show ; pas joué en mode Ne pas déranger">'
          . '<i class="fas fa-bullhorn"></i> Annoncer</button>';
      }
      $h .= '</div></div>';
    }

    // Music player.
    if (self::id($cmds, 'play') !== '') {
      $state = strtoupper(self::val($cmds, 'state'));
      $playing = $state === 'PLAYING';
      $title = self::val($cmds, 'title');
      $cover = self::val($cmds, 'url');
      $h .= '<div class="av-player' . ($title === '' ? ' av-idle' : '') . '" data-av-state="' . self::e(self::id($cmds, 'state')) . '">';
      $h .= '<div class="av-cover" data-av-info="' . self::e(self::id($cmds, 'url')) . '" data-av-kind="cover"'
        . ($cover !== '' ? ' style="background-image:url(\'' . self::e($cover) . '\')"' : '') . '><i class="fas fa-music"></i></div>';
      $h .= '<div class="av-track">';
      $h .= '<div class="av-title" data-av-info="' . self::e(self::id($cmds, 'title')) . '">' . ($title === '' ? 'Aucune lecture' : self::e($title)) . '</div>';
      $h .= '<div class="av-artist" data-av-info="' . self::e(self::id($cmds, 'subText1')) . '">' . self::e(self::val($cmds, 'subText1')) . '</div>';
      $h .= '<div class="av-controls">';
      $h .= self::button($cmds, 'previous', 'fas fa-step-backward', 'Précédent');
      $h .= '<button type="button" class="av-btn av-play' . ($playing ? ' av-is-playing' : '') . '"'
        . ' data-av-play="' . self::e(self::id($cmds, 'play')) . '" data-av-pause="' . self::e(self::id($cmds, 'pause')) . '" title="Lecture / pause">'
        . '<i class="fas fa-play"></i><i class="fas fa-pause"></i></button>';
      $h .= self::button($cmds, 'next', 'fas fa-step-forward', 'Suivant');
      $h .= '</div></div></div>';
    }

    // Volume.
    if (self::id($cmds, 'volume') !== '') {
      $vol = self::val($cmds, 'volumeinfo');
      $vol = is_numeric($vol) ? (int) $vol : 0;
      $h .= '<div class="av-volume"><i class="fas fa-volume-down"></i>';
      $h .= '<input type="range" min="0" max="100" step="5" value="' . $vol . '" data-av-slider="' . self::e(self::id($cmds, 'volume')) . '"'
        . ' data-av-info="' . self::e(self::id($cmds, 'volumeinfo')) . '" data-av-kind="range">';
      $h .= '<span class="av-vol-val">' . $vol . ' %</span></div>';
    }

    // Chips: next alarm / timer / reminder, Do Not Disturb, last dialogue.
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
    if (self::id($cmds, 'dndon') !== '' && self::id($cmds, 'dndoff') !== '') {
      $dnd = self::val($cmds, 'dndinfo') === '1';
      $chips .= '<button type="button" class="av-chip av-dnd' . ($dnd ? ' av-on' : '') . '" data-av-info="' . self::e(self::id($cmds, 'dndinfo')) . '" data-av-kind="dnd"'
        . ' data-av-on="' . self::e(self::id($cmds, 'dndon')) . '" data-av-off="' . self::e(self::id($cmds, 'dndoff')) . '" title="Ne pas déranger">'
        . '<i class="fas fa-moon"></i> <span>' . ($dnd ? 'Ne pas déranger' : 'Disponible') . '</span></button>';
    }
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
}
