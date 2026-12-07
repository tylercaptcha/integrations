# Extension WordPress : refonte de l'administration (à faire)

Aujourd'hui l'extension n'a qu'une page dans Réglages, un tableau WordPress standard : deux champs et quatre cases à
cocher. Objectif : une administration plus claire et plus soignée, sans rien révéler de la détection (aucun signal,
score, poids ni seuil).

## Entrée dans le menu principal

- [ ] Entrée **Tyler Captcha** dans la barre latérale, sous Commentaires (`add_menu_page`).
- [ ] Icône : le logo du site en SVG monochrome (data URI), pour que WordPress la colore comme les autres.
- [ ] Deux sous-pages : **Tableau de bord** et **Réglages**.
- [ ] Le lien « Réglages » de la liste des extensions pointe vers la nouvelle page ; l'ancienne adresse
      `options-general.php?page=tyler-captcha` redirige.

## Tableau de bord

- [ ] État en haut de page, en couleur, avec l'action à faire et un lien vers la console :
  - Protection active ;
  - En observation (rien n'est bloqué) ;
  - Clés de test ;
  - Non configuré ;
  - Quota atteint ;
  - Désactivé par `TYLER_DISABLED`.
- [ ] Une carte par formulaire (connexion, inscription, mot de passe perdu, commentaires) :
  - interrupteur d'activation ;
  - mode : protection ou observation ;
  - nombre d'envois sur 30 jours : acceptés, défi, bloqués (simples compteurs tenus par l'extension, sans signal
    ni score).
- [ ] Extension pas encore configurée : parcours en 3 étapes (créer le site dans la console, coller les clés,
      bouton « Tester la connexion » qui vérifie les clés sans enregistrer).

## Réglages

- [ ] Clés, avec le secret masqué et un bouton pour l'afficher.
- [ ] Indication quand une valeur est imposée par `wp-config.php`.
- [ ] Section « Avancé » repliée : constantes disponibles, adresse de l'API, désactivation d'urgence.

## Style

- [ ] Composants natifs de WordPress (cartes, notices, boutons), pour rester cohérent avec l'admin.
- [ ] Couleurs de Tyler Captcha en touche d'accent (rose `#d53f8c` du site) et logo en en-tête.
- [ ] Une petite feuille CSS et un petit JS, chargés uniquement sur ces pages. Pas de framework.

## Finition

- [ ] Textes en anglais, traduction française à jour (`languages/`).
- [ ] Captures du WordPress local (`dev/`) avant de committer.
