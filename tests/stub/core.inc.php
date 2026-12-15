<?php
/* Minimal in-memory stand-ins for the Jeedom core classes used by the plugin, for tests/offline.php only. */

function __($s, $f = '') { return $s; }

class log {
  public static $lines = array();
  public static function add($p, $level, $msg, $id = '') { self::$lines[] = "$level $msg"; }
  public static function getLogLevel($p) { return 200; }
  public static function convertLogLevel($l) { return 'info'; }
  public static function getPathToLog($n) { return '/dev/null'; }
}

class message {
  public static $messages = array();
  public static function add($p, $msg, $a = '', $id = '') { self::$messages[$id] = $msg; }
  public static function removeAll($p, $id = '') { unset(self::$messages[$id]); }
}

class config {
  public static $values = array();
  public static function byKey($k, $p = 'core', $def = '') { return isset(self::$values["$p::$k"]) && self::$values["$p::$k"] !== '' ? self::$values["$p::$k"] : $def; }
  public static function save($k, $v, $p = 'core') { self::$values["$p::$k"] = $v; }
}

class jeedom {
  public static function getApiKey($p) { return 'key'; }
  public static function getTmpFolder($p) { return sys_get_temp_dir() . '/' . $p; }
}

class network {
  public static function getNetworkAccess($mode = 'auto', $proto = '', $def = '', $test = false) { return $proto == 'ip' ? '192.168.1.20' : 'http://127.0.0.1:80'; }
}

// Shared base of eqLogic and cmd: plain attributes and JSON-like sub-arrays.
abstract class stubEntity {
  protected $attrs = array();
  public function __call($name, $args) {
    $prefix = substr($name, 0, 3);
    $key = lcfirst(substr($name, 3));
    if ($prefix == 'set') {
      if (count($args) == 2) {
        $this->attrs[$key][$args[0]] = $args[1];
      } else {
        $this->attrs[$key] = $args[0];
      }
      return $this;
    }
    if ($prefix == 'get') {
      if (count($args) >= 1) {
        return isset($this->attrs[$key][$args[0]]) ? $this->attrs[$key][$args[0]] : (isset($args[1]) ? $args[1] : '');
      }
      return isset($this->attrs[$key]) ? $this->attrs[$key] : null;
    }
    throw new Exception("Unknown method $name");
  }
}

class eqLogic extends stubEntity {
  public static $all = array();
  public static $nextId = 1;
  public static function byLogicalId($id, $type) {
    foreach (self::$all as $eq) {
      if ($eq->getLogicalId() === $id && $eq->getEqType_name() === $type) return $eq;
    }
    return null;
  }
  public static function byType($type, $enabled = false) {
    return array_values(array_filter(self::$all, function ($e) use ($type) { return $e->getEqType_name() === $type; }));
  }
  public function save() {
    foreach (self::$all as $other) {
      if ($other !== $this && $other->getName() === $this->getName() && $other->getObject_id() === $this->getObject_id()) {
        throw new Exception('Duplicate name');
      }
    }
    if ($this->getId() === null) {
      $this->setId(self::$nextId++);
      self::$all[] = $this;
    }
    if (method_exists($this, 'postSave')) $this->postSave();
  }
  public function getCmd($type = null, $logicalId = null) {
    foreach (cmd::$all as $c) {
      if ($c->getEqLogic_id() == $this->getId() && $c->getLogicalId() === $logicalId) return $c;
    }
    return null;
  }
  public function checkAndUpdateCmd($logicalId, $value) { $this->getCmd('info', $logicalId)->value = $value; }
  public function getHumanName() { return '[' . $this->getName() . ']'; }
}

class cmd extends stubEntity {
  public static $all = array();
  public static $nextId = 100;
  public $value = null;
  public function execCmd() { return $this->value; }
  public function save() {
    if ($this->getId() === null) {
      $this->setId(self::$nextId++);
      self::$all[] = $this;
    }
  }
  public function getEqLogic() {
    foreach (eqLogic::$all as $eq) if ($eq->getId() == $this->getEqLogic_id()) return $eq;
    return null;
  }
}
