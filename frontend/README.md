# DCS DocFlow — Frontend

SPA React 19 + TypeScript (strict) + Vite, conforme au cahier des charges technique (§2, §4).

## Démarrer

```bash
npm install
npm run dev          # http://localhost:5173
```

Vite relaie `/api` et `/sanctum` vers l'API Laravel sur `http://127.0.0.1:8000` (autre adresse : variable
`VITE_API_TARGET`). Voir `backend/README.md` pour la démarrer et pour les comptes de la base de développement.
Le frontend n'a pas d'API simulée : toutes les pages lisent et écrivent dans Laravel. La page de connexion n'affiche
aucun compte de démonstration.

## Tests

- **Unitaires et composants** (`npm test`) : client API, schémas Zod, i18n, `ConfirmDialog`, `DataTable`, `FileDropzone`,
  `QrScanner`, badges.
- **Bout en bout** (`npm run e2e`, Playwright, Chromium, `e2e/real/`) : connexion avec et sans MFA, erreurs génériques,
  retour à la page demandée, menus selon `/me`, changement de mot de passe, fermeture d'une autre session, enrôlement MFA
  imposé par le rôle, administration des comptes et des référentiels, journal d'audit (filtres, export, intégrité),
  emplacements, boîtes et dossiers, scan, mouvements, prêts, inventaires, documents, conservation, invitation et recherche
  (périmètre, facettes, export). Playwright démarre l'API Laravel (port 8001) et Vite (port 5198) ; la base dédiée
  `docflow_e2e` est remise à zéro à chaque passage. Prérequis : PHP 8.4 (`PHP_BINARY=…` si `php` n'est pas la bonne
  version), `composer install` fait dans `backend/`, et la base `docflow_e2e` avec les extensions `ltree`, `pg_trgm`
  et `unaccent`. Première installation : `npx playwright install chromium`.

## Traduction (i18n)

- Les textes du socle et les textes partagés sont dans `src/i18n/fr.ts` : menus, composants partagés, statuts, erreurs,
  messages de validation, unités. Les clés sont typées : `t('nav.loans')` est vérifié à la compilation.
- La règle ESLint `i18next/no-literal-string` interdit le texte affiché en dur dans `src/app`, `src/components` et `src/lib`.
- Les textes propres à chaque écran (`features/*`) restent en français dans le code ; ils seront déplacés dans `fr.ts`
  quand une seconde langue sera demandée.
- Ajouter une langue : copier `fr.ts` en `en.ts` typé `Resources` (TypeScript signale toute clé oubliée),
  puis l'ajouter à `resources` et `supportedLngs` dans `src/i18n/index.ts`.

## Composants partagés : choix à connaître

- **Badges de statut** : un seul fichier, `components/StatusBadge.tsx` ; les couleurs y sont, les libellés dans `fr.ts`
  (section `status`). `useStatusLabel()` donne le libellé hors badge (listes, exports).
- **Graphiques** : le cahier des charges cite Recharts ; nous gardons un graphique maison (`features/dashboard/ActivityChart.tsx`) : il se
  parcourt au clavier, propose une vue tableau pour les lecteurs d'écran et n'ajoute aucune dépendance. Les besoins
  actuels (courbes d’activité du tableau de bord) sont couverts ; Recharts reste possible si des graphiques plus riches
  sont demandés.

## Écrans

| Route | Écran | Permission |
|-------|-------|------------|
| `/` | Tableau de bord (relance des retards) | — |
| `/recherche` | Recherche unifiée, facettes, export CSV | `search.use` (export : `export.run`) |
| `/taches` | Mes tâches (prêts, éliminations, inventaires, intégrité) | — |
| `/scan`, `/scan/:code` | Scan QR (caméra ou douchette) | — |
| `/archives/emplacements` | Arborescence site → tablette, taux d'occupation | `location.view` |
| `/archives/boites`, `/archives/boites/:id` | Liste, création, étiquettes par lot, fiche boîte | `box.view` |
| `/archives/dossiers/:id` | Fiche dossier, demande de prêt | `box.view` |
| `/archives/mouvements`, `/archives/mouvements/scan` | Journal et saisie mobile des mouvements | `movement.create` |
| `/archives/prets` | Demandes, sorties, retours, retards | `loan.request` |
| `/archives/inventaires`, `/archives/inventaires/:id` | Campagnes, saisie par scan, rapport d'écarts | `inventory.view` |
| `/documents`, `/documents/depot`, `/documents/:id` | Liste, dépôt par morceaux, visionneuse, versions, gel juridique | `document.view` / `document.create` |
| `/conservation` | Échéances, propositions d'élimination (double validation), bordereaux, règles | `retention.view` |
| `/audit` | Journal d'audit filtrable, vérification de la chaîne, export | `audit.view` |
| `/admin/utilisateurs`, `/admin/referentiels` | Comptes, rôles, périmètres ; référentiels | `admin.access` |
| `/profil` | Identité, MFA, mot de passe, sessions | — |

Les permissions ne servent qu'à l'affichage : l'API reste seule juge (403 → « Accès non autorisé »).

## Contrat attendu du backend

Le frontend suppose les points suivants (à aligner avec l'équipe backend) :

- `GET /sanctum/csrf-cookie`, puis `POST /auth/login {username, password}` → `{ mfa_required }`, puis `POST /auth/mfa {code}`.
- `GET /me` → profil, `permissions` (ex. `box.view`, `loan.approve`), `scopes`, `counters.overdue_loans`.
- Les ressources unitaires sont enveloppées dans `{ data }` (API Resources Laravel).
- `GET /search` renvoie `meta.facets` déjà filtrées par le périmètre, et l'extrait en segments
  `{ text, match }` (aucun HTML injecté côté client).
- `GET /scan/{code}` → `{ type: box|folder|location, id, reference, label }`.
- `GET /boxes/{id}/qr.svg` (image du QR) en plus de `label.pdf`.
- Dépôt de gros fichiers par morceaux : `POST /uploads` → `{ id }`, `PUT /uploads/{id}/chunks/{n}`, puis
  `POST /documents` (multipart) avec `upload_id`.
- Fichiers servis par URL signée courte : `GET /files/{id}/preview|download` → `{ url }`.
- Actions sensibles avec motif (≥ 5 caractères) : `POST /disposals/{id}/approve|reject|execute {comment}`,
  `POST /admin/users/{id}/suspend|reactivate|reset-mfa {reason}`, `PATCH /admin/users/{id}` avec `reason`
  si les droits changent.
- Exports CSV en téléchargement direct (`/reports/search/export`, `/boxes/export`, `/documents/export`,
  `/audit-events/export`), chacun tracé dans l'audit.

Les types de `src/lib/api/types.ts` sont provisoires : ils seront remplacés par ceux générés depuis
l'OpenAPI (Scribe → `openapi-typescript`).
