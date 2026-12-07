# Extension WordPress : refonte de l'administration (faite, version 0.2.0)

Aujourd'hui l'extension n'a qu'une page dans Réglages, un tableau WordPress standard : deux champs et quatre cases à
cocher. Objectif : une administration plus claire et plus soignée, sans rien révéler de la détection (aucun signal,
score, poids ni seuil).

## Entrée dans le menu principal

- [x] Entrée **Tyler Captcha** dans la barre latérale, sous Commentaires (`add_menu_page`).
- [x] Icône : le logo du site en SVG monochrome (data URI), pour que WordPress la colore comme les autres.
- [x] Deux sous-pages : **Tableau de bord** et **Réglages**.
- [x] Le lien « Réglages » de la liste des extensions pointe vers la nouvelle page ; l'ancienne adresse
      `options-general.php?page=tyler-captcha` redirige.

## Tableau de bord

- [x] État en haut de page, en couleur, avec l'action à faire et un lien vers la console :
  - Protection active ;
  - En observation (rien n'est bloqué) ;
  - Clés de test ;
  - Non configuré ;
  - Quota atteint ;
  - Désactivé par `TYLER_DISABLED`.
- [x] Une carte par formulaire (connexion, inscription, mot de passe perdu, commentaires) :
  - interrupteur d'activation ;
  - mode : protection ou observation ;
  - nombre d'envois sur 30 jours : acceptés, défi, bloqués (simples compteurs tenus par l'extension, sans signal
    ni score).
- [x] Extension pas encore configurée : parcours en 3 étapes (créer le site dans la console, coller les clés,
      bouton « Tester la connexion » qui vérifie les clés sans enregistrer).

## Réglages

- [x] Clés, avec le secret masqué et un bouton pour l'afficher.
- [x] Indication quand une valeur est imposée par `wp-config.php`.
- [x] Section « Avancé » repliée : constantes disponibles, adresse de l'API, désactivation d'urgence.

## Style

- [x] Composants natifs de WordPress (cartes, notices, boutons), pour rester cohérent avec l'admin.
- [x] Couleurs de Tyler Captcha en touche d'accent (rose `#d53f8c` du site) et logo en en-tête.
- [x] Une petite feuille CSS et un petit JS, chargés uniquement sur ces pages. Pas de framework.

## Finition

- [x] Textes en anglais, traduction française à jour (`languages/`).
- [x] Captures du WordPress local (`dev/`) avant de committer.
