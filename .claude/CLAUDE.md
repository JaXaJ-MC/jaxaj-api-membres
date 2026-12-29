# Instructions du dépôt jaxaj-api-membres

Complètent les instructions globales (français avec accents, un paragraphe sur une seule ligne). Le `README.md` décrit l'application pour un humain ; ce fichier dit ce qu'il faut savoir pour reprendre le travail. Le détail des règles est dans `docs/` (`modele.md`, `regles-metier.md`, `droits.md`) et celui de l'API dans `api/README.md` : les tenir à jour dans le même commit que le code.

## Rôle dans l'ensemble

Annuaire, adhésions, cotisations et paiements du MC JaXaJ ; source de données des autres applications (`jaxaj-api-evenements` lit l'arbre et les couleurs des organisations, `jaxaj-api-caisse` lit deux vues). API Symfony seule ; l'écran est dans `../jaxaj-web-gestion` (section « Membres »). Les jetons JWT (RS256) sont émis par `../jaxaj-api-comptes`, que cette API vérifie avec sa clé publique sans l'appeler. Vue d'ensemble de tout l'outil : `../jaxaj-infra/README.md`.

## Architecture

- Stack : Symfony 7.4, PHP 8.4, API Platform 5, Doctrine, PostgreSQL (13 minimum ; 17 en production et en CI, 15 en local). **Le schéma SQL fait foi** : `sql/01_schema.sql` + `sql/02_reference.sql` donnent une base neuve complète ; Doctrine lit les tables, il ne les crée pas.
- Schémas `annuaire` (`entite`, `personne`, `organisation`, `adresse`, `contact`, `representation`, `lien_famille`, `lien_membre`, `groupe`, `appartenance`, `non_doublon`) et `adhesion` (`categorie`, `tarif`, `adhesion`, `cotisation`, `paiement`, `reglement`, fonctions `tarif_applicable` et `droit_acces`, vue `cotisation_etat`).
- Les contraintes d'exclusion PostgreSQL sur des périodes (`daterange`) garantissent : pas deux adhésions qui se chevauchent par membre et association, un seul titulaire par rôle et organisation (sauf représentant), pas deux tarifs de même portée qui se chevauchent. Les violations répondent 409 ; les règles métier répondent 422.
- Organisations = associations JaXaJ (mère, chapitres, Productions) et clubs : elles n'ont **pas de fiche personne**. Fiches `personne.type` = `personne | artiste | structure`. L'arbre « dépend de » traverse les deux tables (`annuaire.parent_de`, déclencheurs sans boucle).
- Services (`api/src/Service`) : `EtatDuMois` (adhésion principale et état du mois pour `/api/liste`), `CalculCotisations` (calcul rejouable, option `conserver`), `Completude` (fragment SQL `LATERALE`), `Doublons`, `Arbre`. Sécurité : `Security/DroitsMembres` (voters), `Security/Visibilite` (décision pour une fiche) et `Extension/FiltreVisibilite` (filtre des listes) **doivent rester d'accord** ; `Security/Utilisateur` reconstruit l'utilisateur depuis le jeton (`CAPACITES = inscription, historique, tresorerie`, `gestion` les vaut toutes).
- Traçabilité : `EventListener/AuteurDeLaRequete` pose `set_config('app.utilisateur', …)` à chaque requête ; les déclencheurs `annuaire.maj_auteur` renseignent `cree_par`/`modifie_par`. Ne pas la refaire dans les contrôleurs.
- Contrôleurs sur mesure : `PaiementMois` (`/api/personnes/{id}/paiement-mois`), `Cotisations` (calcul), `ChangementNiveau`, `Completude`, `Doublons` (fusion, liste, `GET /api/doublons/nombre` pour la pastille de l'interface), `Famille`, `LienMembre`, `Groupes`, `Structures`, `Couleurs`, `OrganisationDependDe`, `Tracabilite`, `Acces`, `Homonymes`, `Liste`.

## Décisions prises avec l'utilisateur (ne pas remettre en cause sans lui)

- Deux volets (club, événementiel) ; une adhésion doit prendre une catégorie du volet de son association. Le public est toujours accueilli par JaXaJ Productions, même quand un chapitre organise.
- Plus de cotisation individuelle à la mère depuis 2026 : seules les associations de chapitre y adhèrent (catégorie `association`, **à ne pas renommer ni réutiliser** pour les invités).
- Clubs et associations ne paient jamais : tarif à 0 € pour le type `structure` ; leur venue est tracée par une adhésion `invite` (club) ou `invite_evenement` (Productions) sans cotisation, rattachée à l'association qui **reçoit**.
- Chapitres et Productions restent des **organisations**, pas des fiches (le passage en fiches a été évoqué puis laissé sans réponse : ne pas le faire de soi-même).
- Un tarif à 0 € veut dire gratuit ; tarifs historisés, le plus précis l'emporte (type de fiche, puis association). Tarifs 2026 mensuels : full patch et observateur 60 €, suiveur 30 €, support 20 € ; 2026 repris pour 2027 en attendant l'AG.
- On ne cotise qu'une fois au club : une période déjà couverte par une cotisation **payante** d'une autre adhésion du même volet est conservée (c'est ce qui règle le mois de passage d'un niveau à l'autre). Un membre de plusieurs chapitres est **exempté** (motif) dans les autres.
- « Payé ce mois-ci » regarde la cotisation couvrante du même volet, pas seulement l'adhésion principale ; l'exemption se lit par association (statut `exempte`, 422 et 403 explicites).
- Changer de niveau ou clore recalcule automatiquement avec `conserver: true` (le réglé reste réglé).
- Complétude « cotisations (à calculer) » sur le **mois précédent**, pas le mois en cours (sinon tout le monde est incomplet le 1er).
- Les fiches structure et artiste sont visibles et modifiables par toute capacité, sans adhésion ; seule la fiche de personne en réclame une pour les bureaux limités. L'accueil voit tout le monde mais le détail seulement des fiches créées le jour même.
- Traçabilité par déclencheurs (écarté : champs posés par chaque contrôleur) ; visible de l'administration seulement. Présentée en flux d'événements (`ActiviteController`, `GET /api/personnes/{id}/activite`), même format que celui de la caisse : l'interface fusionne les flux des applications (décision du 27/12/2026 : chaque application garde sa trace et répond pour elle-même, pas de journal central).
- Groupes (alliances) ≠ organisations ≠ « dépend de » : un groupe sert de filtre (ex. Clubs Jokers) et n'organise rien.
- Fusion de doublons : définitive, refusée si elle crée un conflit (voir `docs/regles-metier.md`) ; la fiche absorbée ne doit pas avoir de compte.
- Pas de reprise des paiements de l'ancienne base au vrai montant : l'ancienne base n'en notait aucun, les paiements « Reprise de la base Free » sont **fictifs** et ont été corrigés en production.

## Pièges

- **Migrations rejouables** : la CI applique toutes les `sql/migrations/*.sql` sur une base déjà créée par `01_schema.sql` ; sans `if not exists` / `create or replace`, la vérification échoue et le déploiement ne part pas. Toute évolution va **dans les deux** : `01_schema.sql` (toujours complet) et une nouvelle migration `AAAA-MM-JJ-description.sql`.
- **Vues de la caisse** (`annuaire.fiche_credit`, `annuaire.membre_credit`) : le fragment SQL de complétude y est répété à l'identique de `Completude::LATERALE`, dans `01_schema.sql` et dans `2026-12-22-vues-caisse.sql`. `VuesCaisseTest` compare les trois (espaces normalisés). Changer la complétude = changer les trois endroits. Si une vue change, déployer membres, puis relancer l'étape 50 de `jaxaj-infra` (droits du rôle `caisse`), puis la caisse.
- Tests : `.env.test.local` pointe sur la base **sans** suffixe `_test` (Doctrine l'ajoute). PHPUnit 12 : `#[DataProvider]`, pas `@dataProvider`. Dans un test, `now()` est constant dans la transaction.
- Les droits sont dans le jeton : un changement ne joue qu'à son renouvellement (15 minutes) ou à la reconnexion.
- Les tests de jeu d'essai de la reprise utilisent `like '%Reprise%'`.
- macOS : `sed -i ''`. zsh : ne pas ranger une commande `psql` avec options dans une variable, utiliser une fonction. Les binaires Postgres.app (`/Applications/Postgres.app/Contents/Versions/15/bin`) ne sont pas dans le PATH.

## Commandes

- Base locale : `jaxaj_dev`, port 5432, rôle `test`. API : `cd api && APP_ENV=dev php -S 127.0.0.1:8001 -t public` avec `DATABASE_URL="postgresql://test@127.0.0.1:5432/jaxaj_dev?serverVersion=15&charset=utf8"` (comptes 8000, événements 8002, caisse 8003). L'interface (`../jaxaj-web-gestion`) demande Node 24 (`~/.nvm/versions/node/v24.22.3/bin` en tête du PATH) et relaie `/membres/api` vers 8001.
- Compte de test local : `essai@jaxaj.local` (mot de passe : voir la mémoire de l’utilisateur et le CLAUDE.md privé de `jaxaj-infra`, jamais dans un dépôt public) (droits comptes, membres et événements admin, caisse admin). Quand on ouvre une page localhost dans son navigateur, donner aussi le compte et le mot de passe.
- Tests : `cd api && PGHOST=127.0.0.1 PGPORT=5432 PGUSER=test bin/preparer-tests && php bin/phpunit` (en CI : port 5432, utilisateur `postgres`). Dernier passage : 31 tests, 394 assertions.
- Reprise Free : `reprise/reprise_free.py <export.sql> <dossier de sortie>`, sortie hors du dépôt (données personnelles).

## Production sans sudo

Déploiement : poussée sur `main` → GitHub Actions (vérification, puis `jaxaj-deployer membres` par clé SSH en commande forcée) ; les migrations sont appliquées une fois chacune (suivi `public.migration_membres`). Pour une **correction de données** en production, l'agent n'a ni sudo ni accès à `/home/jaxaj` : écrire un script SQL avec `\if :valider` (essai à blanc par défaut), le tester en local sur des fiches factices, le déposer par `scp` dans `~/` du compte `maxo` (`ssh maxo@51.159.2.167`), puis demander à l'utilisateur de lancer `sudo -u postgres psql jaxaj -v valider=0 < ~/script.sql` (le `<` est nécessaire : `postgres` ne lit pas `/home/maxo`), de relire le résultat, de relancer avec `valider=1`, puis de supprimer le fichier. Ne jamais afficher ni stocker de secret.

## Travail avec l'utilisateur

**Demander avant de pousser** (il répond « pousse ») ; commits terminés par `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`, identité git `MaXo2` ; ordre de poussée habituel : membres → étape serveur éventuelle → caisse/événements → jaxaj-calendrier → gestion → infra. Dépôt **public** : aucun secret, aucune donnée personnelle (pas de vrais noms ni d'e-mails privés, y compris dans les tests et la documentation) ; les sources sont dans `/Users/ymi/Projects/jaxaj/sources/`, jamais versionnées.

## État et suite

Livré et déployé : annuaire, adhésions, cotisations calculées, paiements, droits par capacités, traçabilité, complétude, groupes, liens famille et « membre de », fusion de doublons, couleurs d'organisateurs, catégories d'invités, vues de crédit pour la caisse. L'utilisateur va tester avec de vraies données et fera un retour. Pistes : question de l'harmonisation chapitres/fiches (sans réponse), reversements des chapitres à la mère et statistiques (appli de suivi), espace personnel des membres, outil d'anonymisation (la colonne `anonymise_le` existe), lien statutaire de Productions avec la mère (non modélisé), montants 2027 à confirmer à l'AG de janvier.
