# Changelog Alexa Voix

## 2026-12-13 (5)

- Moins de demandes à Amazon : le lecteur n'est relu chaque minute que sur les Echo qui jouent (ou qui viennent de
  recevoir une commande de musique), tous les Echo toutes les 15 minutes.
- Listes Alexa (courses, tâches, listes perso) : équipement « Listes Alexa », articles, ajout et retrait, widget.
- Couper le son / Remettre le son (bouton haut-parleur du widget).
- Serrures connectées à Alexa : Verrouiller / Déverrouiller (expérimental).

## 2026-12-13 (4)

- Clics répétés : les commandes d'un même Echo partent l'une après l'autre et une commande identique à une commande
  en cours n'est pas renvoyée à Amazon.
- Une commande à laquelle Amazon tarde à répondre renvoie une erreur claire au bout de 20 s au lieu de « Démon
  injoignable » ; un message dans le log signale quand Amazon limite les demandes. Le widget ignore les clics répétés
  tant que la commande précédente n'a pas répondu.

## 2026-12-13 (3)

- Nouveau widget pour chaque Echo (thème clair et sombre) : message avec Parler et Annoncer, lecteur, volume, tiroir « Plus » (routines, radios, sons), prochaines alarmes,
  Ne pas déranger, dernier dialogue ; carte simple pour les appareils connectés à Alexa.
- Documentation : différence entre parler, annoncer et notifier.

## 2026-12-13 (2)

- Groupes d'enceintes (multiroom) : parole, annonce, sons et volume sur chaque Echo du groupe.
- Dernier dialogue avec Alexa (connexion temps réel) et réponse par les interactions Jeedom.
- Sons de la bibliothèque d'Amazon, Ne pas déranger, Bluetooth.
- Import des appareils connectés à Alexa (prises, lumières, thermostats, capteurs).
- Correction : la synchronisation trouvait 0 appareil (les Echo ne déclarent pas tous la capacité TTS).

## 2026-12-13

- Première version, remplace Alexa-API et Alexa - Amazon Music : parole, annonces, SSML, commandes vocales, annonce
  générale, notification push, volume, lecteur de musique (Amazon Music, Spotify..., radios TuneIn), routines,
  rappels, alarmes et prochains rappels / alarmes / minuteurs. Mêmes identifiants de commandes qu'Alexa-API.
- Connexion au compte Amazon par la page de connexion d'Amazon, session renouvelée automatiquement ; démon Node.js
  (bibliothèque alexa-remote2).
