# Visuels de la fiche WordPress.org

Ce dossier est copié tel quel dans `assets/` du dépôt SVN par `.github/workflows/publish-wordpress.yml` : il ne
fait pas partie de l'extension installée.

| Fichier | Rôle | Taille |
|---|---|---|
| `icon.svg` | icône de l'extension (présente) | vectoriel |
| `icon-256x256.png`, `icon-128x128.png` | icône en PNG, si le SVG ne suffit pas | 256×256, 128×128 |
| `banner-1544x500.png`, `banner-772x250.png` | bannière en haut de la fiche | 1544×500, 772×250 |
| `screenshot-1.png`, `screenshot-2.png`… | captures, légendées dans `== Screenshots ==` du readme.txt | ≈ 1280 px de large |

Les captures se prennent sur le WordPress local (`wordpress/dev/`), en anglais : tableau de bord, réglages,
formulaire de connexion. Ajouter alors la section `== Screenshots ==` au readme.txt, une ligne par capture, dans
l'ordre des numéros.
