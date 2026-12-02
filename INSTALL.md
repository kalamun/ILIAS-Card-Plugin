# Installation : plugin Card (ILIAS 11)

Composant de page (PageComponent, id `pcard`) qui affiche une carte vers un objet du dépôt : titre, vignette, durée, progression, bouton Démarrer ou Reprendre, et case « obligatoire » liée à la progression du cours.

## Prérequis
- ILIAS 11.x, PHP 8.3 ou 8.4.
- Recommandé : le plugin **DciSkin**. Il sert à proposer les objets du cours dans le formulaire et à pré-cocher la case « obligatoire ». Sans lui, le composant fonctionne, mais la liste d'objets du formulaire est vide hors cours.
- Le suivi de progression (Administration > Statistiques et progression de la formation) doit être actif pour que les statuts et la case « obligatoire » aient un effet.

## Installation
Depuis la racine d'ILIAS. **Le dossier doit s'appeler `Card`.**

```bash
git clone -b ilias11 https://gitlab.dci.local/dci-dips/plugin-ilias/ilias-card-plugin.git public/Customizing/global/plugins/Services/COPage/PageComponent/Card
```

```bash
composer dump-autoload
```

```bash
php cli/setup.php build
```

```bash
php cli/setup.php update
```

Ensuite, dans **Administration > Plugins** : sur la ligne **Card**, faire Actions > Installer, puis Activer.

## Utilisation
1. Ouvrir l'éditeur de page (par exemple Personnaliser la page d'un cours), cliquer sur **+**, puis **Insérer une Card**.
2. Choisir l'objet, la vignette facultative, le titre, la description, les dates, la durée, la mise en page, puis la case « obligatoire ».

La case « obligatoire » n'est modifiable que par un utilisateur qui a le droit « Modifier la progression d'apprentissage » sur le cours. Elle passe le cours en mode « collection d'objets » si besoin, avec un message d'avertissement.

## Mise à jour

```bash
git -C public/Customizing/global/plugins/Services/COPage/PageComponent/Card pull
```

Relancer ensuite `composer dump-autoload`, `php cli/setup.php build` et `php cli/setup.php update`. Si l'administration des plugins le propose, faire Mettre à jour.

## Désinstallation
Dans **Administration > Plugins > Card**, faire Désactiver, puis Désinstaller. Supprimer ensuite le dossier et relancer `composer dump-autoload`, puis `php cli/setup.php build`.

Les Cards déjà placées dans les pages ne sont plus affichées. Leurs données restent dans les pages et réapparaissent si le plugin est réinstallé.

## Remarques
- **Copie de cours :** chaque Card copiée reçoit sa propre vignette. Sa cible pointe vers l'objet copié s'il fait partie de la même copie.
- **Fichiers :** les vignettes sont des fichiers hors de l'arbre du dépôt. Ils sont supprimés quand plus aucune Card ne les utilise.
