# Membres JaXaJ MC

L'annuaire du club JaXaJ MC : qui sont les gens (personnes, artistes et groupes, clubs et associations), à quelle association ils adhèrent et à quel niveau, ce qu'ils doivent et ce qu'ils ont payé, qui a le droit de voir et de modifier quoi. C'est la première application de l'outil de gestion du club et la source de données des autres.

## Principes

- **Une fiche par entité.** Une fiche est une personne physique, un artiste ou un groupe, ou une structure (un club, une association). Les associations JaXaJ elles-mêmes (la mère, les chapitres Béarn et Euskadi, JaXaJ Productions) sont des **organisations** : elles n'ont pas de fiche, elles portent les adhésions, les tarifs, les rôles, les périmètres de droits et les couleurs. Les fiches et les organisations s'organisent en arbre « dépend de » (un chapitre dépend de la mère, une association du MC des Gaves dépend du Béarn).
- **Des adhésions datées.** Une adhésion dit qu'un membre est, entre deux dates, dans telle catégorie d'une association (full patch, observateur, suiveur, support… côté club ; artiste, adhérent, public… côté événementiel). Changer de niveau, c'est clore une adhésion et en ouvrir une autre. La base interdit deux adhésions qui se chevauchent à la même association.
- **Des cotisations calculées.** À partir des adhésions et des tarifs historisés (par catégorie, périodicité, association, type de fiche et période de validité), l'application calcule ce qui est dû mois par mois ou année par année. Un tarif à 0 € veut dire gratuit ; une adhésion peut être exemptée avec un motif.
- **Des paiements.** On encaisse en espèces, chèque, virement… Un paiement est encaissé par une association et réparti sur des cotisations. « Payé ce mois-ci » règle la cotisation du mois en un geste.
- **Tout est tracé.** Les fiches, les adhésions et les paiements gardent qui les a créés et modifiés en dernier, et quand (visible de l'administration seulement).
- **La complétude des fiches.** Chaque fiche indique ce qui lui manque selon son type (téléphone, adresse, date de naissance, cotisations à calculer…), sans que la liste expose les coordonnées.
- **La visibilité suit les droits.** Chacun ne voit que les personnes de ses associations, avec le détail seulement quand il y a droit ; l'accueil d'un événement voit tout le monde sans le détail. Le contrôle est fait par le serveur, jamais par l'écran seul.
- **PostgreSQL garantit les règles de période** (adhésions, rôles et tarifs qui ne se chevauchent pas, arbre sans boucle), quelle que soit l'application qui écrit.

Le modèle, simplifié (le détail est dans `docs/modele.md`) :

```mermaid
erDiagram
    ENTITE ||--o| PERSONNE : "est une"
    ENTITE ||--o| ORGANISATION : "est une"
    PERSONNE }o--o{ PERSONNE : "famille"
    PERSONNE }o--o{ PERSONNE : "membre de (groupe, structure)"
    ORGANISATION ||--o{ ORGANISATION : "dépend de"
    ENTITE }o--o{ GROUPE : "appartenance datée"
    PERSONNE ||--o{ REPRESENTATION : "tient un rôle"
    ORGANISATION ||--o{ REPRESENTATION : "dans"
    ENTITE ||--o{ ADHESION : "membre"
    ORGANISATION ||--o{ ADHESION : "association"
    CATEGORIE ||--o{ ADHESION : "niveau"
    CATEGORIE ||--o{ TARIF : "montant"
    ADHESION ||--o{ COTISATION : "due pour une période"
    TARIF |o--o{ COTISATION : "appliqué"
    COTISATION }o--o{ PAIEMENT : "réglée par"
```

## Limites

- Pas de paiement en ligne : les paiements sont saisis à la main (rien n'est relié à une banque).
- Pas de comptabilité, de reversements des chapitres à la mère ni de statistiques : le modèle garde ce qu'il faut pour les calculer (chaque cotisation, son tarif, chaque paiement et l'association qui l'a encaissé), mais aucun écran ne les produit.
- Les membres n'ont pas d'espace personnel : seuls l'administration, les bureaux et les bénévoles ont un compte (créé depuis la fiche, par l'application des comptes).
- Les clubs et associations ne paient jamais : leur venue se note par une adhésion « invité(e) » sans cotisation.
- La reprise de l'ancienne base (Free, 2009-2020) a des dates approximatives et des paiements fictifs côté public : à corriger fiche par fiche.
- La colonne d'anonymisation (RGPD) existe, mais aucun outil ne s'en sert encore.
- Pas de cartes magnétiques ni de contrôle d'entrée matériel : l'entrée se décide par la question « a-t-il une cotisation réglée ou gratuite ce jour ? » (`/api/personnes/{id}/acces`).

## Utiliser

L'interface est dans `jaxaj-web-gestion` (« Membres », adresse `/membres`). Les droits viennent du compte de connexion (application `jaxaj-api-comptes`), sous la forme `membres:<rôle>` ou `membres:<rôle>:<association>` ; sans association, le droit vaut pour toutes.

| Droit | Pour qui | Ce qu'il permet |
|---|---|---|
| `membres:admin` | l'administration | tout : tarifs, doublons, suppressions, couleurs, groupes, arbre, traçabilité |
| `membres:gestion[:asso]` | le bureau d'un chapitre | les trois capacités suivantes |
| `membres:inscription[:asso]` | saisir les nouveaux membres | créer des fiches et des adhésions |
| `membres:historique[:asso]` | vérifier les historiques | corriger adhésions, niveaux, exemptions, rôles ; calculer les cotisations |
| `membres:tresorerie[:asso]` | tenir la caisse des cotisations | encaisser, créer des cotisations |
| `membres:accueil[:asso]` | l'entrée d'un événement | chercher tout le monde sans détail, inscrire quelqu'un, l'enregistrer comme public ou comme club invité, l'encaisser |

Qui voit qui, selon les droits du compte (`Visibilite` pour une fiche, `FiltreVisibilite` pour les listes) :

```mermaid
flowchart TD
    A["Fiche demandée"] --> B{"Administration, ou capacité sans association ?"}
    B -- oui --> V1["Visible avec le détail"]
    B -- non --> C{"Fiche de type structure ou artiste, et une capacité quelconque ?"}
    C -- oui --> V1
    C -- non --> D{"Adhésion ou rôle, actuel ou passé, dans une association du périmètre ?"}
    D -- oui --> V2["Visible avec le détail et tout l'historique"]
    D -- non --> E{"Droit accueil ?"}
    E -- non --> X["Absente des listes, accès refusé"]
    E -- oui --> F{"Fiche créée aujourd'hui ?"}
    F -- oui --> V2b["Visible avec le détail"]
    F -- non --> V3["Visible sans le détail (pas de coordonnées)"]
```

Le détail de chaque règle est dans `docs/droits.md`. Le parcours habituel :

1. **Créer la fiche** d'une personne (l'écran avertit des homonymes), avec ses coordonnées, puis sa première **adhésion** à une association du club, dans une catégorie du volet de l'association.
2. **Calculer les cotisations** depuis la fiche : l'application crée ce qui est dû d'après les tarifs, et peut considérer comme réglé ce qui l'a été jusqu'à une date (paiements marqués « Historique reconstitué »). Le calcul est rejouable après correction d'un tarif ou d'une adhésion.
3. **Encaisser** : « Payé ce mois-ci » depuis la liste du mois, ou un paiement sur une cotisation précise.
4. **Changer de niveau** (suiveur → full patch) ou **clore** une adhésion : l'application recalcule les cotisations en conservant ce qui était réglé. Le mois de passage d'un niveau à l'autre ne se cotise qu'une fois.
5. **Exempter** une adhésion (statuts, mandat…) : un motif, aucune cotisation à encaisser. Un membre de plusieurs chapitres ne cotise que dans l'un et est exempté dans les autres ; la liste d'une gestion montre l'état de **son** association.
6. **Rôles** : président, vice-président, trésorier, vice-trésorier, secrétaire, sergent d'armes, chef de file, représentant, sur une période ; un seul titulaire à la fois (sauf représentant).
7. **Liens** : la famille d'un membre (donne le niveau « famille » pour les événements), « membre de » (une personne dans un groupe ou une structure), alliances entre clubs (groupes, dont « Clubs Jokers »).
8. **Doublons** : l'écran de l'administration propose les fiches qui se ressemblent ; la fusion verse tout dans la fiche gardée, définitivement.

Le calcul des cotisations d'une adhésion (`CalculCotisations`) et l'état d'un mois (`EtatDuMois`) :

```mermaid
flowchart TD
    A["Adhésion"] --> B{"Catégorie à cotisation périodique ?"}
    B -- non --> Z["Aucune cotisation"]
    B -- oui --> C{"Adhésion exemptée ?"}
    C -- oui --> D["Une cotisation gratuite portant le motif"]
    C -- non --> E["Pour chaque période, du début de l'adhésion à sa fin ou au mois en cours"]
    E --> F{"Période déjà couverte par la même adhésion ou par une cotisation payante d'une autre adhésion du même volet ?"}
    F -- oui --> G["Conservée, rien n'est créé"]
    F -- non --> H{"Tarif applicable ce jour-là ? type de fiche, puis association, annuel avant mensuel"}
    H -- aucun --> I["Période signalée « sans tarif »"]
    H -- "0 €" --> J["Une cotisation gratuite"]
    H -- montant --> K["Cotisation au montant du tarif"]
    K --> L["Payée par un paiement, sinon à payer"]
```

```mermaid
flowchart TD
    A["Personne, mois choisi"] --> B{"Adhésion qui couvre une partie du mois ?"}
    B -- non --> C["aucune_adhesion"]
    B -- oui --> D["Adhésion principale : club d'abord, qui paie avant exemptée, puis la plus récente"]
    D --> E{"Exemptée ?"}
    E -- oui --> F["exempte : rien à encaisser"]
    E -- non --> G{"Cotisation du mois : celle de l'adhésion, sinon payante d'une autre du même volet"}
    G -- gratuite ou tarif à 0 € --> H["gratuit"]
    G -- aucune et aucun tarif --> I["sans_tarif"]
    G -- réglée en totalité --> J["paye"]
    G -- réglée en partie --> K["partiel"]
    G -- rien de réglé --> L["a_payer"]
```

Les règles détaillées (calcul, adhésion principale, complétude, exemptions, fusion, couleurs, traçabilité) sont dans `docs/regles-metier.md`.

## Paramétrer

- **Catégories, associations, rôles** : données de référence dans `sql/02_reference.sql` ; une évolution passe par une migration (`sql/migrations/`) et par ce fichier.
- **Tarifs** : écran « Tarifs » de l'interface (administration). Un tarif est historisé : on borne l'ancien par une date de fin et on ajoute le nouveau le lendemain ; deux tarifs de même portée ne peuvent pas se chevaucher. Un tarif utilisé par une cotisation ne se supprime pas, on le corrige. Les tarifs 2026 sont repris pour 2027 en attendant l'assemblée générale.
- **Organisations et arbre** : page « Organisations » (administration) : de qui dépend chaque organisation ; couleurs (principale, jusqu'à trois bandes, texte, liseret facultatif) qui identifient l'organisateur dans les événements et l'image du calendrier.
- **Droits d'un compte** : sur la fiche, bloc « Compte de connexion » → « Modifier les droits » (plusieurs associations possibles par droit), effectif au plus tard 15 minutes plus tard.

## Lancer, tester, déployer

Prérequis : PHP 8.4, Composer, PostgreSQL 13 ou plus (15 en local, 17 en production).

```sh
createdb jaxaj_dev && psql -d jaxaj_dev -f sql/01_schema.sql -f sql/02_reference.sql
cd api && composer install
APP_ENV=dev DATABASE_URL="postgresql://<rôle>@127.0.0.1:5432/jaxaj_dev?serverVersion=15&charset=utf8" php -S 127.0.0.1:8001 -t public
```

L'interface de développement (`jaxaj-web-gestion`, `npx vite`) relaie `/membres/api` vers ce port. L'API vérifie les jetons de l'application des comptes avec sa clé publique (`JWT_PUBLIC_KEY`) ; sans elle, rien n'est autorisé. Documentation interactive : `/api/docs`.

Tests :

```sh
cd api
PGHOST=127.0.0.1 PGPORT=5432 PGUSER=postgres bin/preparer-tests   # clés de test et base membres_test
php bin/phpunit
```

Déploiement : une poussée sur `main` lance les tests sur GitHub, puis `jaxaj-deployer membres` sur le serveur (voir `jaxaj-infra`) : mise à jour du code, dépendances, migrations, retour arrière en cas d'échec. Les migrations de `sql/migrations/` sont appliquées une fois chacune (suivi dans `public.migration_membres`) avec le rôle de l'application ; `01_schema.sql` reste toujours complet et à jour. **Chaque migration doit être rejouable** (`create or replace`, `if not exists`) : la CI les rejoue toutes sur une base neuve, et une qui échoue bloque le déploiement. Plus de détails dans `sql/migrations/README.md`.

La reprise de l'ancienne base est un script ponctuel : `reprise/reprise_free.py <export.sql> <dossier de sortie>`. Sa sortie contient des données personnelles : à écrire hors du dépôt, jamais à versionner.

## Dans l'ensemble

L'outil de gestion du club est fait d'applications séparées qui se parlent par leurs API et leur base PostgreSQL commune (un schéma par application, une seule application écrit dans ses tables).

- `jaxaj-api-comptes` : comptes de connexion, invitations par e-mail, droits, jetons JWT que toutes les API vérifient.
- **`jaxaj-api-membres` (ici)** : schémas `annuaire` et `adhesion`, API sous `/membres/api`.
- `jaxaj-api-evenements` : événements, séries, lieux, calendriers ; lit l'arbre et les couleurs des organisations.
- `jaxaj-api-caisse` : ouverture et fermeture de caisse, notes à crédit ; lit les chapitres et les deux vues `annuaire.fiche_credit` (nom, fiche complète ou non) et `annuaire.membre_credit` (adhésion en cours de suiveur à full patch, par chapitre), qui n'exposent aucune coordonnée.
- `jaxaj-web-gestion` : l'interface (React) de toutes ces applications.
- `jaxaj-calendrier` : l'image du calendrier ; `jaxaj-infra` : installation et déploiement du serveur.

## Pour aller plus loin

- `docs/modele.md` : le modèle de données, les choix et les questions ouvertes.
- `docs/regles-metier.md` : volets et catégories, tarifs, calcul des cotisations, état du mois, complétude, arbre, groupes, exemptions, traçabilité, couleurs, liens, doublons, rôles.
- `docs/droits.md` : qui voit qui et qui écrit quoi.
- `api/README.md` : la liste des ressources de l'API et ses conventions.
- `.claude/CLAUDE.md` : consignes pour reprendre le projet avec un assistant (décisions, pièges, méthode).
