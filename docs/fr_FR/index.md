# Plugin Alexa Voix

Le plugin **Alexa Voix** (`alexavoix`) fait parler vos enceintes Amazon Echo depuis Jeedom :

- **Faire parler Alexa** : l'Echo lit un texte avec sa voix ;
- **Lancer une annonce** : le texte est diffusé comme une annonce Alexa (petit carillon avant) ;
- **Volume** : curseur de 0 à 100, avec l'état du volume relu toutes les 30 minutes.

Il remplace ces commandes du plugin Alexa-API (`alexaapi`), qui n'est plus maintenu et dont la génération de cookie
ne fonctionne plus sous Debian 12. La connexion à Amazon se fait une seule fois par une page de connexion ouverte par
le plugin ; la session est ensuite renouvelée automatiquement.

## Installation

1. Installez le plugin puis activez-le.
2. Dans la configuration du plugin, cliquez sur **Relancer** dans la partie *Dépendances* (installation de Node.js et
   de la bibliothèque `alexa-remote2`, quelques minutes).
3. Vérifiez les réglages :
   - **Site Amazon** : `amazon.fr` pour un compte français ;
   - **Adresse IP de Jeedom pour la connexion** : l'adresse avec laquelle votre navigateur joint Jeedom (vide = adresse
     interne de Jeedom). Sous Docker, mettez l'adresse de la machine hôte ;
   - **Port de la page de connexion** : 3457 par défaut. Sous Docker, ce port doit être publié par le conteneur
     (`ports: - "3457:3457"` dans le docker-compose).
4. Sauvegardez et démarrez le démon.

## Connexion au compte Amazon

Au premier démarrage, l'état passe à **Connexion Amazon requise** et un bouton **Se connecter à Amazon** apparaît dans
la configuration du plugin.

1. Cliquez sur le bouton : la page de connexion Amazon s'ouvre dans un nouvel onglet.
2. Connectez-vous avec votre compte Amazon, code de validation (application d'authentification ou SMS) compris.
3. Revenez sur la page du plugin : l'état passe à **Connecté à Amazon** en quelques secondes et un équipement est créé
   pour chaque Echo capable de parler.

Conseils :

- utilisez un ordinateur sur lequel l'application Alexa n'est **pas** installée (sinon Amazon ouvre l'application au
  lieu de la page) ;
- l'adresse de la page doit être exactement celle des réglages : si vous joignez Jeedom par une autre adresse, Amazon
  affiche une page « alexa.amazon.fr n'est plus disponible » avec un QR code. Corrigez l'adresse IP dans la
  configuration et redémarrez le démon.

Le bouton **Oublier la connexion Amazon** efface la session enregistrée et redémarre le démon : il faut alors se
reconnecter.

## Equipements et commandes

Un équipement par Echo, nommé comme dans l'application Alexa (si ce nom est déjà pris, « (alexavoix) » est ajouté :
renommez-le librement, le plugin ne le change plus). Le bouton **Synchroniser les appareils** ajoute les Echo installés
depuis.

| Commande | Type | Rôle |
| --- | --- | --- |
| Faire parler Alexa | action message | Lit le *message*. Le *titre* accepte un volume de 0 à 100 appliqué juste avant. |
| Lancer une annonce | action message | Diffuse le *message* en annonce. Même usage du *titre*. |
| Volume | action curseur | Règle le volume. |
| Volume état | info numérique | Dernier volume connu (relu toutes les 30 minutes). |
| En ligne | info binaire | L'Echo est joignable par Amazon. |
| Rafraîchir | action | Relit la liste des appareils et les volumes. |

Les textes longs sont découpés en phrases de 250 caractères au plus (limite d'Alexa). Le volume passé dans le titre
reste appliqué après le message.

Exemple dans un scénario (bloc action) :

- commande `[Salon][Echo du salon][Faire parler Alexa]`
- titre : `80`
- message : `Intrusion détectée au rez-de-chaussée`

## Passer du plugin Alexa-API à Alexa Voix

1. Installez Alexa Voix, connectez le compte Amazon, vérifiez que **Faire parler Alexa** fonctionne avec le bouton
   *Tester* de la commande.
2. Ouvrez **Outils → Remplacer** : choisissez comme source les commandes « Faire parler Alexa » et « Lancer une
   annonce » de l'équipement Alexa-API, et comme cible les commandes du même nom de l'équipement Alexa Voix. Jeedom
   met à jour les scénarios, designs et interactions qui les utilisent.
3. Ouvrez les scénarios concernés et vérifiez les blocs : avec Alexa-API, le volume se réglait dans d'autres champs ;
   avec Alexa Voix, il se met dans le champ *titre*.
4. Lancez un scénario de test, puis désactivez le plugin Alexa-API (et désinstallez-le quand tout fonctionne).

Pour une alarme, gardez une autre voie d'alerte (Telegram, sirène) : Alexa dépend d'Amazon et d'Internet.

## Dépannage

- **Démon arrêté** : consultez le log `alexavoix_daemon` ; relancez les dépendances si `alexa-remote2` est absent.
- **Connexion Amazon requise** alors que la connexion avait été faite : la session a été refusée par Amazon
  (mot de passe changé, appareil retiré dans le compte Amazon). Reconnectez-vous.
- **Erreur** : le démon réessaie toutes les 10 minutes ; le message de l'erreur est affiché dans la configuration.
- Mettez le log du plugin en *Debug* pour voir les requêtes envoyées.

Le plugin utilise la bibliothèque [alexa-remote2](https://github.com/Apollon77/alexa-remote) (licence MIT). Il n'est
ni affilié à Amazon ni approuvé par Amazon. Alexa est une marque d'Amazon Technologies, Inc.
