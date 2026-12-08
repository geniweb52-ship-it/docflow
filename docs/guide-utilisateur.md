# DCS DocFlow — Guide d’utilisation

Ce guide explique comment lancer DocFlow sur un poste de travail, puis comment utiliser chaque module, rôle par rôle. Une version abrégée est intégrée à l’application : menu **Aide** (`/aide`), qui n’affiche que les sections utiles au rôle de la personne connectée.

---

## Partie 1 — Lancer l’application (poste de développement Windows)

### Ce qu’il faut

- PHP 8.4 (WAMP : `C:\wamp64\bin\php\php8.4.15\php.exe`), PostgreSQL 15 ou plus, Node.js 20 ou plus.
- La base `docflow` remplie avec les données de démonstration (`php artisan migrate --seed`).

### Démarrer

Ouvrez deux terminaux PowerShell.

1. **API** (dossier `backend`) :
   ```powershell
   .\serve.ps1
   ```
   L’API répond sur `http://127.0.0.1:8000`. Utilisez `.\serve.ps1` plutôt que `php artisan serve` : ce dernier garde Xdebug actif et coupe OPcache, ce qui ralentit chaque appel de 0,2 à 0,4 seconde. Pour déboguer pas à pas : `.\serve.ps1 -Debug`.

2. **Interface** (dossier `frontend`) :
   ```powershell
   npm run dev
   ```
   Ouvrez `http://localhost:5173`.

### Comptes de démonstration

Mot de passe commun : `DocFlow-2026!`. Les comptes marqués MFA demandent un code à 6 chiffres (application d’authentification avec la clé `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP`, ou `php artisan docflow:totp <identifiant>` en développement).

| Identifiant | Rôle | Ce qu’il permet de tester |
|---|---|---|
| `a.ndiaye` (MFA) | Responsable archives | Tout le métier, validation des prêts et des éliminations |
| `o.gueye` | Archiviste | Boîtes, mouvements, inventaires, dépôt |
| `f.sarr` | Agent (Achats, interne) | Vue limitée à son service, demandes de prêt |
| `k.ba` | Agent (Comptabilité) | Autre périmètre |
| `m.diallo` (MFA) | Direction | Seconde validation des éliminations |
| `p.sow` (MFA) | Auditeur | Journal d’audit |
| `admin` (MFA) | Administrateur + responsable | Administration des comptes |

### Courriels (invitations)

Les réglages sont dans `backend/.env` :

```
MAIL_MAILER=smtp          # log : les courriels sont écrits dans storage/logs/laravel.log
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=...@gmail.com
MAIL_PASSWORD=...         # mot de passe d’application Gmail (16 lettres), pas le mot de passe du compte
DOCFLOW_FRONTEND_URL=http://localhost:5173   # adresse mise dans le lien d’invitation
```

En production, remplacez `DOCFLOW_FRONTEND_URL` par l’adresse publique de DocFlow. Ne publiez jamais le fichier `.env`.

---

## Partie 2 — Utiliser DocFlow

### 2.1 Premiers pas

**Activer son compte.** L’administrateur crée le compte ; la personne reçoit le courriel « Invitation à DocFlow ». Le bouton « Définir mon mot de passe » ouvre une page où elle choisit un mot de passe de 12 caractères minimum. Le lien est valable 72 heures et ne sert qu’une fois. S’il a expiré, l’administrateur clique sur « Renvoyer l’invitation » (icône enveloppe) ; l’ancien lien cesse alors de fonctionner.

**Double authentification (MFA).** Obligatoire pour les rôles responsable archives, direction, auditeur et administrateur ; facultative pour les autres.

1. Installer Google Authenticator ou Microsoft Authenticator sur le téléphone.
2. Dans DocFlow : **Mon profil** → « Activer la double authentification ».
3. Dans l’application du téléphone : « + » → « Scanner un QR code ».
4. Saisir le code à 6 chiffres affiché, avant qu’il ne change.

Tant que la MFA obligatoire n’est pas activée, seule la page Profil est accessible. Si le code est refusé : vérifier que l’heure du téléphone est automatique, et préférer le QR code à la clé tapée à la main (un « O » de la clé est toujours la lettre O, jamais un zéro).

**Session.** Déconnexion automatique après 30 minutes sans activité, et au plus tard 10 heures après la connexion. Après 5 mots de passe erronés, le compte est bloqué quelques minutes. **Mon profil** liste les sessions ouvertes et permet de fermer celles qu’on ne reconnaît pas.

### 2.2 Se repérer

- **Menu de gauche** : il ne montre que les modules autorisés par le rôle. Sur téléphone ou tablette, il s’ouvre avec ☰.
- **Barre du haut** : recherche rapide (`Ctrl` + `K`), bouton **Scanner**, notifications (cloche), menu du compte.
- **Notifications (cloche)** : prêt validé ou refusé, prêt en retard, élimination à valider ou décidée, alerte d’intégrité, échéance de conservation proche, document partagé avec vous, commentaire sur un de vos documents. Elles se rafraîchissent chaque minute et ne contiennent jamais le contenu d’un document confidentiel : seulement la référence et un lien. Si l’envoi est activé sur le serveur, elles arrivent aussi par courriel ; chacun peut couper les courriels dans **Mon profil → Notifications**.
- **Tableau de bord** : chiffres clés du périmètre (boîtes, dossiers, documents avec leur volume en octets, prêts), activité jour par jour, répartition par service, documents par type et par statut, boîtes et documents par confidentialité, occupation du Store par zone (le détail par rayonnage se déplie), tâches en attente (dont les alertes d’intégrité et les échéances de conservation à moins de 90 jours), prêts en retard. En haut à droite : la période (7 jours, 30 jours, mois, 90 jours), le service et le type de document. Le filtre par type ne compte que les documents, car une boîte n’a pas de type. **Exporter** (si le rôle l’autorise) télécharge tous ces chiffres en CSV avec les mêmes filtres ; l’export est journalisé.
- **Mes tâches** : ce qui attend une action (prêts à valider, éliminations à approuver, écarts d’inventaire, alertes d’intégrité urgentes en premier).
- **« Accès non autorisé »** : l’élément est hors du service de la personne ou au-dessus de son niveau de confidentialité. Le message ne dit volontairement pas si l’élément existe.
- **Exports** : chaque bouton « Exporter » (boîtes, documents, recherche, journal d’audit, tableau de bord) et chaque rapport (inventaire, lot d’import) propose deux formats : **Excel (.xlsx)**, qui s’ouvre directement avec en-têtes figés et filtres, ou **CSV**.

### 2.3 Archives physiques

**Emplacements** (responsable, archiviste). Arbre du Store : site → local → zone → rayonnage → travée → tablette, avec la capacité et le taux de remplissage. Création et modification depuis la même page.

**Boîtes et dossiers.**
1. « Nouvelle boîte » : service, titre, dates extrêmes, confidentialité, règle de conservation, tablette et, si on le connaît, le métrage linéaire (en mètres, ex. 0,12). Sans métrage, DocFlow l’estime d’après le nombre de dossiers.
2. La référence est attribuée automatiquement (ex. `BOX-A03-T2-0030`).
3. « Étiquette » sur la fiche imprime l’étiquette QR ; dans la liste, cocher plusieurs boîtes puis « Imprimer » produit une planche.
4. « Ajouter un dossier » enregistre les dossiers contenus.

La fiche d’une boîte montre son emplacement exact, ses dossiers, l’historique de ses mouvements et son QR code. Les filtres de la liste sont gardés dans l’adresse de la page : on peut la partager.

**Modifier une boîte.** Bouton « Modifier » sur la fiche : intitulé, typologie, dates, état matériel, métrage. Chaque champ changé est noté dans le journal d’audit (« ancien → nouveau »). Le service, la confidentialité et l’emplacement ne se changent pas ici ; pour l’emplacement, on fait un mouvement.

**Changer l’état d’une boîte.** Bouton « Changer l’état », avec un motif obligatoire. États possibles : disponible, en consultation, en transfert, à traiter, bloquée. « Prêtée » et « éliminée » sont posés automatiquement par les prêts et l’élimination. Bloquer ou débloquer une boîte est réservé au responsable des archives.

**Incident matériel** (humidité, poussière, déchirure, infestation, emballage défectueux). Sur la fiche de la boîte, carte « Incidents matériels » → « Signaler un incident » : nature, gravité (mineure, majeure, critique), dossier concerné si besoin, description et mesure immédiate. Une fiche numérotée (ex. `INC-2026-0001`) est ouverte. Une fois le problème réglé, « Clore la fiche » avec la mesure prise. Les deux étapes apparaissent dans l’historique de la boîte. Dans la liste des boîtes, une icône signale les boîtes avec un incident ouvert ; la case « Avec incident ouvert » les isole. Le tableau de bord compte les incidents ouverts.

**Déplacer une boîte** (Mouvements → Scanner, ou bouton « Scanner » en bas d’écran sur téléphone).
1. Scanner l’étiquette de la boîte ou taper sa référence.
2. Scanner ou taper la tablette de destination (ex. `A-R04-T1`).
3. Choisir le **type de mouvement** (entrée, transfert, sortie temporaire, retour, reclassement, réintégration) et le « Motif du déplacement », puis valider. Le type apparaît dans la liste des mouvements.

Sur ordinateur : saisie au clavier ou douchette USB (elle se comporte comme un clavier). La caméra fonctionne sur téléphone et tablette.

**Prêts.**
- *Demander* : sur la fiche d’un dossier ou d’une boîte, « Demander un prêt », avec motif et date de retour (60 jours maximum). Suivi dans Prêts → « Mes demandes ».
- *Valider* (responsable) : onglet « Demandes » → approuver ou refuser (motif obligatoire pour un refus).
- *Remettre* puis *Retour* : enregistrent la sortie physique et le retour (avec l’état du dossier).
- *Retards* : onglet « En retard », bouton « Relancer les retardataires ». Le nombre de retards apparaît aussi à côté de « Prêts » dans le menu.

**Inventaires.**
1. « Nouvelle campagne » sur une zone : DocFlow fige la liste des boîtes attendues.
2. Scanner chaque boîte trouvée, tablette par tablette.
3. Chaque boîte est classée : conforme, hors place, non localisée ou inconnue.
4. « Clôturer la campagne », puis télécharger le rapport d’écarts (CSV).

### 2.4 Documents numériques

**Déposer.**
1. **Dépôt** : glisser un ou plusieurs fichiers (PDF, JPG, PNG, TIFF, DOCX, XLSX, ODT ; 200 Mo maximum). Les gros fichiers partent par morceaux, avec une barre de progression.
2. Choisir le type de document : les champs obligatoires dépendent du type (ex. cocontractant pour un contrat, expéditeur pour un courrier). On peut ajouter des **mots-clés**, séparés par des virgules (20 au plus) ; ils comptent dans la recherche.
3. Rattacher si besoin à un dossier physique.
4. Le document passe « En quarantaine » le temps du contrôle antivirus (quelques secondes), puis « Brouillon ». Un fichier infecté est bloqué. Un fichier identique déjà déposé est signalé comme doublon.
5. **Lecture automatique du texte (OCR).** Après l’antivirus, DocFlow lit le texte des PDF et des images (français et anglais). Un PDF qui contient déjà du texte est lu directement ; un scan passe par la reconnaissance de caractères et reçoit en plus une copie PDF/A. Cela peut prendre quelques minutes ; la fiche indique « OCR en attente » puis « terminé ». Le texte lu s’affiche dans l’onglet « Texte OCR » et sert à la recherche. Il peut contenir des erreurs : seul le fichier d’origine fait foi.

**Importer un lot** (numérisation de masse).
1. Sur la page **Dépôt**, glisser les fichiers, cocher « Enregistrer comme lot d’import » et donner un libellé. Type, service, confidentialité et dossier s’appliquent à tous les fichiers du lot.
2. DocFlow ouvre la page du lot, d’où chaque fichier part l’un après l’autre, avec sa barre de progression, et reçoit un résultat : importé, doublon ou erreur. Un fichier déjà présent dans la GED est classé « doublon » sans créer de document.
3. **Envoi interrompu** (coupure réseau, fermeture du navigateur) : ouvrir le lot dans **Documents → Imports par lot**, puis redéposer tous les fichiers dans « Reprendre l’import ». DocFlow les reconnaît par leur nom et leur taille et n’envoie que ceux qui n’ont pas abouti.
4. « Clore » le lot une fois terminé, puis télécharger son rapport (CSV). L’ouverture et la clôture sont journalisées ; chaque document créé porte la référence du lot dans son historique.

**Consulter.** « Tous les documents » : filtres par type, service, statut, confidentialité ; export CSV. La fiche montre l’aperçu (sans bouton de téléchargement si la personne n’en a pas le droit), les métadonnées et les mots-clés (bouton « Modifier » pour les changer, changement journalisé), les versions, l’empreinte SHA-256 et l’historique. « Nouvelle version » ajoute un fichier sans effacer l’ancien. L’ouverture d’un document confidentiel ou secret est tracée dans le journal d’audit.

**Relier deux documents.** Onglet « Relations » de la fiche → « Ajouter une relation ».
1. Choisir le lien, lu depuis le document ouvert : *est une annexe de*, *est une pièce justificative de*, *est un avenant à*, *est une réponse à*, *remplace*, *est à rapprocher de*.
2. Taper la référence ou quelques lettres de l’intitulé de l’autre document et le choisir dans les suggestions (seuls les documents du périmètre sont proposés).
3. « Ajouter » : le lien apparaît sur les deux fiches. Aucun fichier n’est copié.

Le bouton de retrait (icône lien brisé) supprime le lien, jamais les documents. Ajout et retrait sont journalisés.

**Commenter.** Onglet « Commentaires » de la fiche : toute personne qui peut consulter le document lit et écrit des commentaires. Le propriétaire du document est prévenu. Un commentaire ne se modifie pas ; son auteur peut le retirer (la mention « commentaire retiré » reste).

**Partager avec un collègue** (hors de son périmètre).
1. Onglet « Partages » de la fiche → « Partager ».
2. Taper le nom du collègue : seuls ceux habilités au niveau de confidentialité du document sont proposés.
3. Choisir la durée (7, 30 ou 90 jours) et, si besoin, un message, puis « Partager ». Le collègue est prévenu.

Le collègue retrouve le document dans **Documents → Partagés avec moi**. Il peut le consulter et le commenter, mais pas le télécharger ni le modifier ; chaque ouverture est journalisée. « Retirer » met fin au partage avant la date prévue. Partage et retrait sont journalisés.

### 2.5 Rechercher

- **Recherche rapide** (`Ctrl` + `K`, barre du haut) : retrouver une boîte, un dossier ou un document par sa référence ou un mot.
- **Page Recherche** (menu **Recherche**) : plein texte sur l’intitulé, la référence et le contenu, avec filtres à gauche : type, service producteur, support, statut, emplacement (zone du Store), auteur, confidentialité, période, « contient du texte OCR ». La recherche porte aussi sur les mots-clés et sur le texte lu par l’OCR ; l’extrait sous chaque résultat montre les passages où les mots apparaissent. Les filtres actifs s’affichent en étiquettes au-dessus des résultats ; une croix retire chacun d’eux.
- Tri par pertinence, du plus récent au plus ancien ou inversement, ou par référence.
- **Exporter** (si le rôle l’autorise) produit un CSV avec les mêmes critères. L’export est journalisé.

Les résultats et les compteurs des filtres ne portent que sur le périmètre de la personne : un document hors périmètre n’est ni affiché ni compté.

### 2.6 Conservation et élimination

1. **Conservation** → onglet « Échues » : boîtes et documents dont la durée de conservation est atteinte.
2. Cocher les éléments → « Proposer l’élimination ». Les éléments sous gel juridique ou à conservation définitive sont refusés.
3. Deux validations par deux personnes différentes (responsable archives, direction) ; l’auteur de la proposition ne peut pas valider.
4. Une fois validée : télécharger le **bordereau** (PDF), détruire physiquement, puis « Constater l’élimination ». Les boîtes et documents passent « Éliminé » et les fichiers sont supprimés.

### 2.7 Journal d’audit (auditeur, responsable, administrateur)

Toutes les actions sensibles : connexions réussies et échouées, consultations confidentielles, créations, mouvements, prêts, changements de droits, éliminations, invitations. Filtres par utilisateur, action, objet, période. « Vérifier l’intégrité » contrôle qu’aucune ligne n’a été modifiée (chaînage des empreintes) ; la commande `php artisan audit:verify` fait de même côté serveur.

### 2.8 Administration (administrateur fonctionnel)

- **Créer un utilisateur** : nom, identifiant, courriel, service, rôle(s), confidentialité maximale → « Créer et inviter ». Statut « Invité » jusqu’au choix du mot de passe.
- **Modifier les droits** : rôle, service ou confidentialité ; un motif est obligatoire et tracé.
- **Suspendre** : coupe immédiatement toutes les sessions. **Réactiver** rétablit l’accès.
- **Réinitialiser le MFA** : la personne enrôlera un nouveau téléphone.

**Référentiels** (Administration → Référentiels). Chaque onglet propose création, modification, désactivation et historique :

- **Services** : code (ex. `JUR`, figé après création), nom, direction.
- **Plan de classement** : arbre des rubriques. « Nouvelle rubrique » (en choisissant la rubrique parente) ou « Sous-rubrique » sur une ligne ; le bouton « Modifier » renomme la rubrique : il garde le code et fait passer la rubrique à la version suivante, l’ancien libellé restant dans l’historique. Le numéro de version du plan s’affiche au-dessus de l’arbre.
- **Types documentaires** : code (figé), libellé, règle de conservation et métadonnées obligatoires (libellé + texte, date ou nombre). Les changements valent pour les prochains dépôts ; les documents existants gardent leurs métadonnées.
- **Confidentialité** : consultation seule. Les niveaux relèvent de la politique de sécurité de DCS et se changent par le RSSI.
- **Règles de conservation** : catégorie, durée en années, point de départ, sort final, autorité d’approbation. Toute modification exige un motif (ex. « Note de service DG du 05/12/2026 ») et une nouvelle approbation.

On ne supprime rien : « Désactiver » retire l’élément des listes de saisie, mais les fiches existantes le gardent, et « Réactiver » le rétablit. L’icône historique montre, pour chaque modification, qui l’a faite, quand, et les valeurs avant → après.

L’administrateur fonctionnel n’a volontairement aucun accès aux documents métier.

---

## Partie 3 — Vitesse de chargement

### Ce que voit l’utilisateur

- **Fine barre bleue en haut de l’écran** : DocFlow échange avec le serveur. Elle n’apparaît que si l’attente dépasse 0,3 seconde, pour ne pas clignoter.
- **« Chargement plus long que d’habitude… »** après 5 secondes : la connexion ou le serveur est lent, la page n’est pas figée. Il ne faut pas cliquer plusieurs fois.
- **Première visite** : l’application se télécharge (environ 180 Ko compressés pour le cœur, puis chaque écran à la demande). Les visites suivantes sont plus rapides, le navigateur gardant les fichiers en mémoire.
- **Durées normales** : liste ou fiche en moins d’une seconde ; tableau de bord en une à deux secondes ; exports et gros dépôts plus longs, avec leur propre progression.
- **Document en quarantaine** : la fiche se met à jour seule dès la fin du contrôle antivirus.

**Si c’est lent** : vérifier la connexion avec un autre site, recharger la page (F5, la session est conservée), cliquer sur « Réessayer » si une erreur s’affiche, puis prévenir l’administrateur en donnant l’heure et la page.

### Ce qui a été optimisé (7 décembre 2026)

Mesures sur le poste de développement, avant → après :

| Appel | Avant | Après |
|---|---|---|
| Profil (`/me`) | 0,52 s | 0,10 s |
| Tableau de bord | 0,86 s | 0,19 s |
| Liste des boîtes | 0,59 s | 0,11 s |
| Emplacements | 0,60 s | 0,07 s |

Trois causes, toutes propres à l’environnement Windows de développement :

1. **`localhost` au lieu de `127.0.0.1`** : Windows essaie d’abord IPv6 et perd 0,2 à 0,3 s par appel. Le proxy de Vite vise maintenant `127.0.0.1:8000`.
2. **Connexion PostgreSQL rouverte à chaque requête** (80 à 200 ms sous Windows). `DB_PERSISTENT=true` dans `backend/.env` la réutilise.
3. **Xdebug actif et OPcache coupé** avec `php artisan serve`. Le script `backend/serve.ps1` lance PHP sans Xdebug et avec OPcache.

### En production

Les recommandations du cahier des charges suffisent : Nginx + PHP-FPM avec OPcache, sans Xdebug ; `php artisan config:cache`, `route:cache` et `event:cache` à chaque déploiement ; interface compilée (`npm run build`) servie par Nginx avec compression et cache longue durée des fichiers `assets/` ; Redis pour le cache, les sessions et les files.
