# DCS DocFlow — API (Laravel)

API REST JSON versionnée (`/api/v1`) de DocFlow. Elle est organisée en modules (CDC §3 et §5).

État : **sprint 1 (socle)**. Ce sprint couvre :

- l'authentification avec MFA ;
- les sessions ;
- les comptes, les rôles et les périmètres ;
- le journal d'audit chaîné ;
- les erreurs au format RFC 9457 ;
- Docker et l'intégration continue.

## Démarrer en local

Prérequis : PHP 8.4 (extensions `pdo_pgsql`, `intl`, `sodium`) et PostgreSQL 15+ avec les extensions `ltree`, `pg_trgm` et `unaccent`.

```bash
cp .env.example .env            # renseigner DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate --seed      # référentiels, rôles, comptes de démonstration
php artisan serve               # http://localhost:8000
```

Sous Windows, si `php` désigne une version plus ancienne que la 8.4, utilisez `.\art` à la place de `php artisan` (par exemple `.\art serve`). Ce raccourci appelle le PHP 8.4 de WAMP.

Côté frontend, lancez `npm run dev` (l'API réelle est le mode par défaut). Vite relaie `/api` et `/sanctum` vers le port 8000 ; la session passe donc par un cookie de même origine.

### Comptes de démonstration (local et tests uniquement)

Mot de passe commun : `DocFlow-2026!`. Pour obtenir le code MFA courant d'un compte : `php artisan docflow:totp <identifiant>`.

| Identifiant | Rôle | MFA |
|---|---|---|
| `a.ndiaye` | Responsable archives | oui |
| `o.gueye` | Archiviste | non |
| `f.sarr` | Agent (Achats, Interne) | non |
| `k.ba` | Agent (Comptabilité, Confidentiel) | non |
| `m.diallo` | Direction | oui |
| `p.sow` | Auditeur | oui |
| `a.ndour` | Administratrice fonctionnelle (aucun accès métier) | oui |
| `admin` | Administrateur fonctionnel et responsable archives | oui |

`DemoUserSeeder` refuse de s'exécuter hors des environnements `local` et `testing`.

## Qualité

```bash
vendor/bin/pest                       # tests sur la base docflow_test (PostgreSQL)
vendor/bin/phpstan analyse            # niveau 6
vendor/bin/pint                       # style
php artisan audit:verify              # intégrité du journal d'audit
```

Les tests utilisent une base dédiée, `docflow_test` (voir `phpunit.xml`), avec les mêmes extensions PostgreSQL. Chaque Policy est testée avec un compte autorisé et un compte non autorisé.

## Organisation

```
app/
├── Modules/
│   ├── Identity/        connexion, MFA, sessions, comptes, rôles (AccessCatalog), périmètres
│   ├── Organization/    services
│   ├── Classification/  niveaux de confidentialité
│   └── Audit/           AuditLogger (seul point d'écriture), vérification de la chaîne
├── Support/Http/        Problem (RFC 9457), ProblemRenderer, ListQuery (pagination, tri, recherche)
└── Http/Middleware/     en-têtes de sécurité, refus des JSON invalides
```

Un module n'appelle un autre module que par ses services publics (par exemple `AuditLogger::record()`).

## Conventions de l'API

- **Erreurs** : format `application/problem+json` (`type`, `title`, `status`, `detail`, `errors`). Un 403 et un 404 portent le même message, pour ne pas révéler l'existence d'un objet.
- **Listes** :
  - paramètres : `?page=&per_page=` (100 au plus), `?sort=-champ`, `?q=` (insensible aux accents) ;
  - réponse : `{ data, meta: { page, per_page, total, last_page } }`.
- **Contrôle d'accès** : chaque contrôleur appelle `authorize()`. Les FormRequests d'écriture vérifient les droits avant la validation : un compte non autorisé reçoit 403, jamais les règles du formulaire.
- **Audit** : toute action sensible appelle `AuditLogger::record()` dans la même transaction. Le contexte ne contient jamais de secret ; les clés `password`, `token`, `code`, etc. sont retirées d'office.
- **Clés** : UUID v7. Chaque table porte `created_by` et `updated_by` (trait `HasAuthors`).

## Sécurité mise en place (CDC §6)

| Exigence | Mise en œuvre |
|---|---|
| Mots de passe Argon2id, 12 caractères, refus des mots de passe compromis | `HASH_DRIVER=argon2id`, `Password::defaults()` (Have I Been Pwned par k-anonymat) |
| MFA TOTP obligatoire pour admin, responsable archives, direction et auditeur | `roles.mfa_required`. Sans MFA activée, seul le profil reste accessible (middleware `mfa.enrolled`). Un code déjà utilisé est refusé. |
| Session par cookie HttpOnly et SameSite=Lax ; 30 minutes d'inactivité, 10 heures au plus | Sanctum (SPA) et sessions en base ; middleware `session.valid` |
| Verrouillage progressif après 5 échecs, message identique | `LoginService` : 1, 2, 4… minutes, 60 au plus ; hachage factice pour un identifiant inconnu |
| Débit : 60 requêtes par minute et par utilisateur, 5 connexions par minute | limiteurs `api` et `login` |
| Suspension : sessions révoquées immédiatement | `SessionRegistry::revokeAll()` |
| Journal d'audit chaîné et non modifiable | `prev_hash`/`hash` SHA-256, déclencheur PostgreSQL qui refuse UPDATE, DELETE et TRUNCATE, commande `audit:verify` |
| En-têtes de sécurité | `SecurityHeaders` (API) et CSP du frontend dans `docker/nginx/default.conf` |

## Écarts et choix à valider

- **Fortify** : nous utilisons `pragmarx/google2fa`, la bibliothèque TOTP qu'emploie Fortify, avec des contrôleurs dédiés. Les routes et les réponses de Fortify ne correspondent pas au contrat du frontend (`POST /auth/login` → `{ mfa_required }`, puis `POST /auth/mfa`).
- **PostgreSQL 15 en local** : la production et la CI utilisent PostgreSQL 16 (docker-compose).
- **Comptes invités** : un compte créé par l'administration est `invite` et n'a pas de mot de passe. L'activation par lien e-mail arrive au sprint 2.
- **Tableau de bord, tâches, notifications, référentiels** : `GET /reports/dashboard`, `/tasks`, `/notifications` (canal `database`), `/services` et `/confidentiality-levels` sont en place. Tant que les modules métier ne sont pas livrés, les indicateurs valent zéro et la liste des tâches est vide ; l'activité récente vient du journal d'audit.
- **Périmètres** : l'administration gère un seul périmètre par compte (son service). La gestion de plusieurs périmètres arrive au sprint 2.
