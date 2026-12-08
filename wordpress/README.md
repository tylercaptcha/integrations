# Tyler Captcha pour WordPress

[![WordPress](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml/badge.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![Plugin version](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-version.svg)](https://github.com/tylercaptcha/integrations/tree/main/wordpress) [![WordPress tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![PHP tested](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/wordpress-php-tested.svg)](https://github.com/tylercaptcha/integrations/actions/workflows/wordpress.yml) [![License: GPL-2.0-or-later](https://raw.githubusercontent.com/tylercaptcha/integrations/main/.github/badges/license-gpl.svg)](https://github.com/tylercaptcha/integrations/blob/main/wordpress/LICENSE)

Protège les formulaires natifs de WordPress : connexion, inscription, mot de passe oublié et commentaires.
WordPress 6.5 et PHP 7.4 au minimum.

## Installer

1. Créer l'archive : `cd wordpress && zip -r tyler-captcha.zip tyler-captcha`.
2. Dans la console Tyler, créer le site et déclarer l'adresse du WordPress dans ses origines.
3. Dans WordPress : Extensions, Ajouter, Téléverser l'archive, Activer.
4. Menu Tyler Captcha, Réglages : saisir la clé publique et le secret. Les clés sont contrôlées à l'enregistrement
   (bouton « Tester la connexion » pour les vérifier sans enregistrer).
5. Dans la console, « Types de formulaires » : `login` connexion, `signup` inscription, `password_reset` mot de passe
   oublié, `comment` commentaire.

En préproduction, prendre la clé de test `tk_test_…` avec un secret de test `tk_sec_test_…` : rien n'est jamais
bloqué. La clé publique va avec un secret de production `tk_sec_…` ; les deux paires ne se mélangent pas.

Le site démarre en observation : rien n'est bloqué. La protection s'active dans la console Tyler, sans rien changer
dans WordPress.

## Administration

Le menu **Tyler Captcha** de la barre latérale a deux pages :

- **Tableau de bord** : l'état de la protection (active, observation, clés de test, quota atteint…) avec l'action à
  faire, puis une carte par formulaire : interrupteur, mode (protection ou observation) et nombre d'envois acceptés,
  mis au défi (ou en attente pour les commentaires) et bloqués sur 30 jours. Tant que les clés manquent, il guide la
  première configuration en trois étapes.
- **Réglages** : les clés, et une section « Avancé » (constantes de `wp-config.php`, déblocage d'urgence).

Les compteurs sont tenus par l'extension elle-même (`tyler_captcha_stats`, 31 jours) ; ils ne contiennent que des
nombres.

## Ce que fait la protection active

| Décision | Connexion, inscription, mot de passe oublié | Commentaires |
|---|---|---|
| `allow` | passe | passe |
| `challenge` | refus ; le défi s'ouvre à l'envoi suivant | en attente de modération |
| `block`, jeton absent ou invalide | refus | dossier indésirables |
| Tyler injoignable | passe, noté dans le journal PHP | passe, noté dans le journal PHP |

Sans jeton valide, la réponse de Tyler ne dit pas si la protection est active : l'extension se fie à la dernière
vérification réussie du même formulaire. Un changement de mode compte donc à partir du premier envoi vérifié.

## Quota du mois atteint

Quand le quota de l'offre est dépassé, Tyler Captcha suspend la protection sans casser les formulaires : ils passent
tous, sans vérification, jusqu'au mois suivant ou à un changement d'offre ou de plafond dans la console. L'extension
affiche alors un avis rouge sur toutes les pages de l'administration, pour les administrateurs, avec un lien vers la
console. L'avis disparaît au premier envoi vérifié normalement, ou au bout d'un jour sans nouvel envoi.

## Bloqué hors de l'administration

Ajouter dans `wp-config.php` : `define('TYLER_DISABLED', true);`

Les clés peuvent aussi y être placées : `TYLER_SITE_KEY` et `TYLER_SECRET`. `TYLER_URL` change l'adresse de l'API (le script est alors chargé depuis elle aussi ; sinon
depuis `https://js.tylercaptcha.com/v1/api.js`).

## Non couvert

- **XML-RPC** accepte aussi un mot de passe, sans page donc sans captcha. S'il ne sert pas, le fermer :
  `add_filter('xmlrpc_enabled', '__return_false');`
- Contact Form 7, WooCommerce, Elementor et les autres formulaires envoyés en AJAX.
- L'inscription d'un réseau multisite (`wp-signup.php`) et les commentaires de Jetpack.

## Publier sur WordPress.org

La fiche du répertoire vient de `tyler-captcha/readme.txt` (en anglais, format WordPress.org) ; ses visuels sont
dans `.wordpress-org/`.

- **Première soumission**, une seule fois : `cd wordpress && zip -r tyler-captcha.zip tyler-captcha`, à envoyer sur
  https://wordpress.org/plugins/developers/add/ (compte wordpress.org avec double authentification). Après la
  revue, définir le mot de passe SVN dans le profil wordpress.org, puis le mettre avec l'identifiant dans les
  secrets `SVN_USERNAME` et `SVN_PASSWORD` de l'environnement GitHub `wordpress-org`.
- **Chaque version** : monter `Version:` (en-tête de `tyler-captcha.php`) et `Stable tag:` (readme.txt), ajouter
  l'entrée du changelog, lancer `python3 .github/badges.py`, commiter, puis pousser le tag `wordpress-vX.Y.Z`.
  `.github/workflows/publish-wordpress.yml` vérifie que les trois concordent, rejoue le test dans un vrai
  WordPress, puis publie dans `trunk/` et `tags/X.Y.Z/` du SVN.

## Licence

GPL-2.0-or-later, comme WordPress l'exige (https://www.gnu.org/licenses/gpl-2.0.html).

## Essayer en local

`docker compose -f wordpress/dev/docker-compose.yml up -d`, puis http://localhost:8088. Le mot de passe admin est
écrit dans `wordpress/dev/.credentials` à l'installation (voir `install.php`).
