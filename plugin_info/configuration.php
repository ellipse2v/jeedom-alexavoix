<?php
require_once __DIR__ . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
require_once __DIR__ . '/../core/php/alexavoixDefs.php';
?>
<form class="form-horizontal">
  <fieldset>
    <legend><i class="fas fa-user-circle"></i> {{Compte Amazon}}</legend>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Etat de la connexion}}</label>
      <div class="col-sm-6">
        <span class="label label-default" id="span_alexavoixState">…</span>
        <span id="span_alexavoixMessage" style="margin-left:8px;"></span>
        <div id="div_alexavoixLogin" style="display:none;margin-top:8px;">
          <a class="btn btn-warning btn-sm" id="a_alexavoixLogin" target="_blank" rel="noopener"><i class="fas fa-sign-in-alt"></i> {{Se connecter à Amazon}}</a>
          <p class="help-block">{{La page s'ouvre dans un nouvel onglet. Connectez-vous avec votre compte Amazon (code de validation compris), puis revenez ici : l'état passe à « Connecté » en quelques secondes. Utilisez un ordinateur sur lequel l'application Alexa n'est pas installée.}}</p>
        </div>
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Site Amazon}}</label>
      <div class="col-sm-3">
        <select class="configKey form-control" data-l1key="amazon_domain">
          <?php foreach (alexavoixDefs::AMAZON_DOMAINS as $d) { echo '<option value="' . $d . '">' . $d . '</option>'; } ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Adresse IP de Jeedom pour la connexion}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Adresse avec laquelle votre navigateur joint Jeedom. Vide : adresse interne de Jeedom. Sous Docker, mettez l'adresse de la machine hôte.}}"></i></sup>
      </label>
      <div class="col-sm-3">
        <input class="configKey form-control" data-l1key="proxy_ip" placeholder="<?php echo htmlspecialchars(network::getNetworkAccess('internal', 'ip', '', false)); ?>">
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Port de la page de connexion}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Port ouvert par le démon pour la connexion à Amazon. Sous Docker, il doit être publié par le conteneur.}}"></i></sup>
      </label>
      <div class="col-sm-2">
        <input class="configKey form-control" data-l1key="proxy_port" placeholder="<?php echo alexavoixDefs::PROXY_PORT; ?>">
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Port interne du démon}}</label>
      <div class="col-sm-2">
        <input class="configKey form-control" data-l1key="daemon_port" placeholder="<?php echo alexavoixDefs::DAEMON_PORT; ?>">
      </div>
    </div>
    <legend><i class="fas fa-comments"></i> {{Dialogue avec Alexa}}</legend>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Dernier dialogue en temps réel}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Connexion temps réel à Amazon : remplit « Dernier dialogue avec Alexa » à chaque phrase dite à un Echo, et met à jour volume et lecteur aussitôt. Redémarrez le démon après un changement.}}"></i></sup>
      </label>
      <div class="col-sm-6">
        <input type="checkbox" class="configKey" data-l1key="activity" checked>
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Répondre avec les interactions Jeedom}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Quand la phrase dite à un Echo correspond à une interaction Jeedom, l'Echo dit la réponse de l'interaction. Pour qu'Alexa ne réponde pas elle-même, créez dans l'application Alexa une routine sur la même phrase avec une action « Attendre ».}}"></i></sup>
      </label>
      <div class="col-sm-6">
        <input type="checkbox" class="configKey" data-l1key="interactions">
      </div>
    </div>
    <div class="form-group">
      <label class="col-sm-4 control-label">{{Actions}}</label>
      <div class="col-sm-6">
        <a class="btn btn-success btn-sm" id="bt_alexavoixSync"><i class="fas fa-sync"></i> {{Synchroniser les appareils}}</a>
        <a class="btn btn-default btn-sm" id="bt_alexavoixImportSmarthome"><i class="fas fa-plug"></i> {{Importer les appareils connectés à Alexa}}</a>
        <a class="btn btn-danger btn-sm" id="bt_alexavoixReset"><i class="fas fa-user-times"></i> {{Oublier la connexion Amazon}}</a>
        <p class="help-block">{{Après une modification des réglages ci-dessus, sauvegardez puis redémarrez le démon.}}</p>
      </div>
    </div>
  </fieldset>
</form>

<script>
  function alexavoixAjax(action, success) {
    $.ajax({
      type: 'POST',
      url: 'plugins/alexavoix/core/ajax/alexavoix.ajax.php',
      data: { action: action },
      dataType: 'json',
      global: false,
      error: function (request, status, error) { handleAjaxError(request, status, error) },
      success: function (data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' })
          return
        }
        success(data.result)
      }
    })
  }

  function alexavoixRefreshState() {
    if (!document.getElementById('span_alexavoixState')) return
    alexavoixAjax('state', function (s) {
      var classes = { ok: 'label-success', login: 'label-warning', error: 'label-danger' }
      $('#span_alexavoixState').attr('class', 'label ' + (classes[s.state] || 'label-default')).text(s.label)
      $('#span_alexavoixMessage').text(s.state == 'error' ? s.message : '')
      $('#div_alexavoixLogin').toggle(!!s.loginUrl)
      $('#a_alexavoixLogin').attr('href', s.loginUrl)
      setTimeout(alexavoixRefreshState, s.state == 'ok' ? 30000 : 5000)
    })
  }
  alexavoixRefreshState()

  $('#bt_alexavoixSync').off('click').on('click', function () {
    alexavoixAjax('sync', function (created) {
      jeedomUtils.showAlert({ message: '{{Appareils synchronisés, nouveaux équipements :}} ' + created, level: 'success' })
    })
  })

  $('#bt_alexavoixImportSmarthome').off('click').on('click', function () {
    alexavoixAjax('importSmarthome', function (created) {
      jeedomUtils.showAlert({ message: '{{Appareils importés (désactivés, activez ceux que vous voulez piloter) :}} ' + created, level: 'success' })
    })
  })

  $('#bt_alexavoixReset').off('click').on('click', function () {
    bootbox.confirm('{{Oublier la session Amazon ? Il faudra se reconnecter pour faire parler les Echo.}}', function (ok) {
      if (!ok) return
      alexavoixAjax('resetLogin', function () {
        jeedomUtils.showAlert({ message: '{{Session oubliée, démon redémarré.}}', level: 'success' })
      })
    })
  })
</script>
