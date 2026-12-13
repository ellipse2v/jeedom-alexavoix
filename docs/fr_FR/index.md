# Plugin Alexa Voix

Le plugin **Alexa Voix** (`alexavoix`) pilote vos enceintes Amazon Echo depuis Jeedom : parole, annonces, commandes
vocales, volume, musique (Amazon Music, Spotify..., radios TuneIn), routines, rappels et alarmes.

Il remplace les plugins **Alexa-API** (`alexaapi`) et **Alexa - Amazon Music** (`alexaamazonmusic`), qui ne sont
plus maintenus et dont la génération de cookie ne fonctionne plus sous Debian 12. Les commandes gardent les noms et
identifiants d'Alexa-API, pour passer facilement de l'un à l'autre.

**Pas de cookie à gérer** : vous vous connectez une seule fois sur la vraie page de connexion d'Amazon ; Jeedom est
alors enregistré comme une application Alexa et sa session se renouvelle automatiquement. Il n'existe pas d'API
officielle d'Amazon pour faire parler un Echo : si Amazon annule la session (mot de passe changé, contrôle de
sécurité), Jeedom affiche un message et il suffit de se reconnecter une fois.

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
depuis et relit la liste des routines. Les commandes de musique, d'alarmes et de rappels ne sont créées que sur les
Echo qui les gèrent.

### Parole

| Commande | Rôle | Champ *titre* | Champ *message* |
| --- | --- | --- | --- |
| Faire parler Alexa | L'Echo lit le texte | volume 0-100 (facultatif) | texte |
| Lancer une annonce | Annonce avec carillon | volume 0-100 (facultatif) | texte |
| Faire parler Alexa en SSML | Texte SSML (pauses, chuchotement...) | volume (facultatif) | `<speak>...</speak>` |
| Parler à Alexa | Comme si on parlait à l'Echo (« quel temps fait-il ») | volume (facultatif) | demande |
| Lancer une annonce générale | Annonce sur tous les Echo | | texte |
| Notification push | Notification sur le téléphone (application Alexa) | | texte |
| Lancer une routine | Lance une routine de l'application Alexa (liste) | | |

Les textes longs sont découpés en phrases de 250 caractères au plus (limite d'Alexa). Le volume passé dans le titre
reste appliqué après le message.

### Volume

| Commande | Rôle |
| --- | --- |
| Volume | Curseur 0-100 |
| Volume Info | Dernier volume connu (relu toutes les 30 minutes) |
| En ligne | L'Echo est joignable par Amazon |

### Musique (ex-plugin Alexa - Amazon Music)

| Commande | Rôle |
| --- | --- |
| Play, Pause, Next, Previous | Lecteur |
| Rwd, Fwd, Repeat On/Off, Shuffle On/Off | Lecteur (commandes masquées par défaut) |
| Ecouter une playlist, Ecouter une piste musicale | *Message* : ce qu'il faut jouer (« Daft Punk », « ma playlist Running »). *Titre* : service (`AMAZON_MUSIC` par défaut, `SPOTIFY`, `DEEZER`...) |
| Ecouter une radio | Liste de radios TuneIn (Europe 1, RTL, Nostalgie). Ajoutez les vôtres dans la configuration de la commande, *Valeurs possibles* : `identifiant|nom`, l'identifiant `s...` se trouve dans l'adresse de la radio sur tunein.com |
| Etat lecture, Titre, Artiste, Album, Fournisseur de musique, Pochette, Durée, Position, Répétition, Aléatoire | Infos du lecteur, relues toutes les minutes et juste après chaque commande |

### Rappels et alarmes

| Commande | Rôle |
| --- | --- |
| Envoyer un rappel | *Titre* : heure, *message* : texte du rappel |
| Lancer une alarme | *Titre* : heure |
| Supprimer les alarmes | Supprime les alarmes de l'Echo (masquée par défaut) |
| Prochaine Alarme, Prochaine Alarme Musicale, Prochain Minuteur, Prochain Rappel, Libellé du prochain rappel | Date « AAAA-MM-JJ HH:MM », relue toutes les 5 minutes |

L'heure s'écrit `HH:MM` (aujourd'hui, ou demain si l'heure est passée), `AAAA-MM-JJ HH:MM`, ou `+N` pour dans N minutes.

Exemple dans un scénario (bloc action) :

- commande `[Salon][Echo du salon][Faire parler Alexa]`
- titre : `80`
- message : `Intrusion détectée au rez-de-chaussée`

### Ce qui n'est pas repris

Les widgets « Player » et « Playlist » d'Alexa-API, les boutons de volume fixe (0, 20, 40...), l'affichage de l'heure
des Echo Dot, le dernier dialogue avec Alexa et le plugin Alexa Smarthome. Le curseur *Volume* et les infos du lecteur
remplacent les premiers.

## Passer du plugin Alexa-API à Alexa Voix

1. Installez Alexa Voix, connectez le compte Amazon, vérifiez que **Faire parler Alexa** fonctionne avec le bouton
   *Tester* de la commande.
2. Ouvrez **Outils → Remplacer** : choisissez comme source l'équipement Alexa-API (et Amazon Music s'il existe) et
   comme cible l'équipement Alexa Voix du même Echo. Les commandes ayant les mêmes noms, Jeedom les associe et met à
   jour les scénarios, designs et interactions qui les utilisent.
3. Ouvrez les scénarios concernés et vérifiez les blocs : avec Alexa-API, le volume se réglait dans un champ à part ;
   avec Alexa Voix, il se met dans le champ *titre*. Les commandes « Ecouter une playlist » et « Ecouter une piste
   musicale » prennent maintenant un texte libre au lieu d'une liste.
4. Lancez un scénario de test, puis désactivez les plugins Alexa-API et Amazon Music (et désinstallez-les quand tout
   fonctionne).

Pour une alarme, gardez une autre voie d'alerte (Telegram, sirène) : Alexa dépend d'Amazon et d'Internet.

## Dépannage

- **Démon arrêté** : consultez le log `alexavoix_daemon` ; relancez les dépendances si `alexa-remote2` est absent.
- **Connexion Amazon requise** alors que la connexion avait été faite : la session a été refusée par Amazon
  (mot de passe changé, appareil retiré dans le compte Amazon). Reconnectez-vous.
- **Erreur** : le démon réessaie toutes les 10 minutes ; le message de l'erreur est affiché dans la configuration.
- Mettez le log du plugin en *Debug* pour voir les requêtes envoyées.

Le plugin utilise la bibliothèque [alexa-remote2](https://github.com/Apollon77/alexa-remote) (licence MIT). Il n'est
ni affilié à Amazon ni approuvé par Amazon. Alexa est une marque d'Amazon Technologies, Inc.

Icônes : icône du plugin « speakerphone » de [Tabler Icons](https://tabler.io/icons) (licence MIT), icônes des
commandes [Font Awesome Free](https://fontawesome.com/license/free) (CC BY 4.0), fournies avec Jeedom.
