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

#### Parler, annoncer ou notifier : laquelle choisir ?

- **Faire parler Alexa** : l'Echo dit la phrase avec sa voix, directement, comme s'il vous répondait. Rien ne
  s'affiche. C'est la commande de tous les jours : « Le linge est sec », « Bonjour, il fait 3 degrés, prends un
  manteau », « La porte du garage est restée ouverte ».
- **Lancer une annonce** : un carillon retentit d'abord, puis la phrase est lue, et le texte s'affiche sur l'écran
  des Echo Show. C'est fait pour attirer l'attention : alerte intrusion, « À table ! », sonnette. Une annonce n'est
  pas jouée si l'Echo est en mode **Ne pas déranger** (pratique la nuit).
- **Lancer une annonce générale** : la même annonce sur tous les Echo de la maison en une seule commande.
- **Notification push** : rien n'est dit, le message arrive sur le téléphone, dans l'application Alexa. Utile quand
  personne n'est à la maison.

Dans un scénario, ajoutez une action, choisissez la commande de l'Echo (par exemple
`[Salon][Echo Salon][Faire parler Alexa]`) et tapez le texte dans *message* ; les tags et les valeurs de commandes
Jeedom y sont acceptés (`Il fait #[Maison][Météo][Température]# degrés`).

### Widget

![Widget Alexa Voix](../images/widget.png)

Chaque Echo a son widget, qui suit le thème clair ou sombre de Jeedom :

- en haut, ce qui sert tous les jours : le champ de message avec **Parler** (ou la touche Entrée) et **Annoncer**,
  le lecteur (réduit à une ligne quand rien ne joue) et le volume ; après un envoi, le bouton affiche ✓ ou ✗ ;
- **Plus** ouvre un panneau par-dessus la carte (bouton Retour pour revenir) : routines, radios et sons, chacun avec
  son bouton ▶ ;
- en bas : prochaine alarme, minuteur et rappel, Ne pas déranger (cliquez pour changer) et la dernière phrase
  entendue.

La carte est grisée quand l'Echo est hors ligne. Les appareils connectés à Alexa ont une carte plus simple : bouton
Allumé / Éteint, curseurs de luminosité ou de consigne, température. Décochez **Widget Alexa Voix** dans l'équipement pour
revenir à l'affichage standard des commandes Jeedom.

### Sons, dialogue, ne pas déranger, Bluetooth

| Commande | Rôle |
| --- | --- |
| Jouer un son | Son de la bibliothèque d'Amazon (lion, sonnette, sirène…), liste relue à la synchronisation |
| Dernier dialogue avec Alexa | Dernière phrase dite à cet Echo (connexion temps réel, voir plus bas) |
| Dernière réponse d'Alexa | Ce qu'Alexa a répondu (masquée par défaut) |
| Ne pas déranger, Ne pas déranger On / Off | Etat et réglage du mode Ne pas déranger (masquées par défaut) |
| Est connecté en Bluetooth, Connecter en Bluetooth, Déconnecter le Bluetooth | Appareil Bluetooth connecté, connexion à un appareil déjà appairé (liste), déconnexion (Echo avec Bluetooth, masquées par défaut) |

Pour jouer **votre propre son** (MP3 sur un NAS…), utilisez « Faire parler Alexa en SSML » avec la balise audio du
SSML : Amazon n'accepte que des fichiers MP3 en HTTPS, avec un certificat valide, courts (240 s au plus) et à 48 kb/s.

### Volume

| Commande | Rôle |
| --- | --- |
| Volume | Curseur 0-100 |
| Volume Info | Dernier volume connu (relu toutes les 30 minutes) |
| Couper le son / Remettre le son | Volume à 0, puis retour au volume d'avant (bouton haut-parleur du widget) |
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

### Groupes d'enceintes (multiroom)

Les groupes créés dans l'application Alexa (« Partout », « Rez-de-chaussée »…) sont des équipements comme les Echo :
« Faire parler Alexa », « Lancer une annonce », SSML, sons et volume s'appliquent à chaque Echo du groupe en même
temps ; les commandes de musique pilotent la lecture multiroom.

### Dernier dialogue et interactions Jeedom

Avec l'option **Dernier dialogue en temps réel** (configuration du plugin, active par défaut), le plugin ouvre une
connexion temps réel avec Amazon : chaque phrase dite à un Echo arrive dans « Dernier dialogue avec Alexa », ce qui
peut déclencher un scénario (déclencheur sur la commande, puis condition sur sa valeur). Volume et lecteur sont aussi
mis à jour aussitôt.

Avec l'option **Répondre avec les interactions Jeedom**, quand la phrase correspond à une interaction Jeedom, l'Echo
dit la réponse de l'interaction. Alexa répond d'abord elle-même (souvent « je ne sais pas ») : pour l'éviter, créez
dans l'application Alexa une routine déclenchée par la même phrase, avec pour seule action « Attendre » quelques
secondes.

### Appareils connectés à Alexa

Le bouton **Importer les appareils connectés à Alexa** (configuration du plugin) crée un équipement, **désactivé**, pour
chaque appareil de la maison connectée d'Alexa : prises, ampoules, thermostats, capteurs (y compris ceux d'autres
marques, comme NOUS ou Tapo). Activez ceux que vous voulez piloter depuis Jeedom. N'activez pas les équipements Jeedom
que vous avez vous-même envoyés à Alexa (plugin Alexa officiel) : ce serait une boucle.

Selon l'appareil : Allumer, Eteindre, Régler la luminosité, Régler le pourcentage, Régler la consigne, Verrouiller /
Déverrouiller (serrures, expérimental), Rafraîchir, et les infos Etat, Luminosité, Pourcentage, Température, Consigne,
Détection, Joignable, Valeur, Verrouillé (créées quand Amazon envoie
la valeur pour la première fois). Les états sont relus toutes les 5 minutes et après chaque action.

### Listes Alexa (courses, tâches)

L'équipement **Listes Alexa** est créé tout seul dès qu'Amazon envoie vos listes (liste de courses, liste de tâches et
vos propres listes). Pour chaque liste :

| Commande | Rôle |
| --- | --- |
| *Nom de la liste* (info) | Articles à faire, séparés par des virgules |
| Nombre *liste* (info) | Nombre d'articles |
| Ajouter à *liste* | Ajoute l'article du champ *message* |
| Retirer de *liste* | Retire l'article du champ *message* (majuscules et accents ignorés) |

Le widget montre les articles (croix pour en retirer un) et un champ pour en ajouter. Les listes sont relues toutes les
15 minutes, et aussitôt quand vous les changez à la voix ou dans l'application si la connexion temps réel est active.
Exemple de scénario : « Plus de lait » détecté par un capteur → `[Maison][Listes Alexa][Ajouter à Courses]` avec *lait*.

### Ce qui n'est pas repris

Les widgets « Player » et « Playlist » d'Alexa-API, les boutons de volume fixe (0, 20, 40...) et l'affichage de l'heure
des Echo Dot. Le curseur *Volume* et les infos du lecteur remplacent les premiers. Poser une question avec Alexa et
récupérer la réponse (ASK) demanderait de publier une skill Amazon : non prévu.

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
