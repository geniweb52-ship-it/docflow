# DCS DocFlow — État d’avancement par rapport au cahier des charges

Référence : « Cahier des charges fonctionnel et technique — Plateforme GED d’entreprise DCS » (version de travail 1.0, décembre 2026).
État au 8 décembre 2026. Légende : ✅ fait · ⚠️ partiel · ❌ reste à faire · ⏳ attend une décision ou une donnée de DCS.

## En résumé

Le socle de la V1 fonctionne de bout en bout contre la vraie API : connexion avec MFA, invitation par courriel, comptes et droits, archives physiques (emplacements, boîtes, dossiers, étiquettes QR, scan, mouvements, prêts, inventaires), documents (dépôt, quarantaine antivirus, SHA-256, versions, aperçu sécurisé), recherche plein texte, conservation (proposition, double validation, bordereau), journal d’audit chaîné et exportable, tableau de bord, tâches, tâches planifiées et notifications, **administration complète des référentiels et des règles de conservation, avec historique**, **relations entre documents**, **import par lot avec reprise et rapport**, **OCR des PDF et images (avec copie PDF/A)**, **recherche filtrée par statut, emplacement et auteur**, **exports Excel (XLSX)**, **fiches d’incident matériel**, **partage interne**, **commentaires** et **notifications par courriel**.

Les manques techniques de la V1 sont comblés ; il reste les points qui dépendent d’une décision de DCS. Une relecture complète du cahier des charges (8 décembre) a aussi relevé des manques plus petits, marqués ⚠️ ou ❌ dans les tableaux ci-dessous : cycle de vie des documents.

Les modules d’extension (courriers, contrats, factures, RH, workflows configurables, signature électronique, mobile) ne sont pas commencés : ils dépendent du périmètre que DCS retiendra (annexe G, G-13).

Tests : 134 tests backend (Pest), 38 tests frontend (Vitest) et parcours e2e contre l’API réelle (Playwright), dont la recherche.

## 1. Écrans

| Écran | État | Commentaire |
|---|---|---|
| `/login` connexion + MFA | ✅ | Message neutre en cas d’échec, verrouillage progressif |
| `/invitation` | ✅ | Choix du premier mot de passe depuis le courriel d’invitation |
| `/` tableau de bord (§4.1) | ✅ | Indicateurs (dont volume des fichiers), activité, répartitions par service, type, statut et confidentialité, occupation du Store par zone et rayonnage, tâches en attente (dont alertes d’intégrité et échéances à 90 jours), retards. Filtres période, service, type ; export CSV journalisé — dans le périmètre |
| `/taches` | ✅ | Prêts à valider, éliminations à approuver, écarts d’inventaire, alertes d’intégrité, comptes inactifs à examiner |
| `/recherche` (§4.6) | ✅ | Plein texte PostgreSQL (intitulé, référence, mots-clés, texte OCR), filtres type, service, support, statut, emplacement, auteur, confidentialité, période, OCR ; extraits surlignés ; résultats limités au périmètre ; export journalisé |
| `/archives/emplacements` | ✅ | Arbre, taux de remplissage, création, modification |
| `/archives/boites`, fiche boîte | ✅ | Filtres, création, étiquettes unitaires et en lot, export CSV |
| `/archives/dossiers/:id` | ✅ | Documents liés, prêts |
| `/archives/mouvements` | ✅ | Scan source + destination (caméra, clavier, douchette), registre |
| `/archives/prets` | ✅ | Demande, validation, remise, retour, retards, relance manuelle et automatique |
| `/archives/inventaires` | ✅ | Campagne par zone, scan, écarts, clôture, rapport CSV |
| `/documents`, `/documents/depot`, fiche | ⚠️ | Dépôt multiple par morceaux, versions, empreinte, gel juridique, relations entre documents (onglet « Relations »), mots-clés modifiables, onglet « Texte OCR », commentaires, partages ; page « Partagés avec moi » |
| `/documents/lots`, fiche lot | ✅ | Import par lot : paramètres communs, envoi fichier par fichier avec progression, doublons signalés sans création, reprise en redéposant les fichiers, clôture, rapport CSV |
| `/conservation` (§4.12) | ✅ | Échéances, proposition, double validation, bordereau PDF, constat |
| `/audit` | ✅ | Consultation, filtres, vérification de la chaîne, export CSV |
| `/admin/utilisateurs` | ✅ | Création + invitation, renvoi, droits motivés, suspension, réinitialisation MFA |
| `/admin/referentiels` | ✅ | Services, types documentaires, plan de classement : création, modification (codes figés), désactivation sans suppression, historique avant → après. Plan de classement versionné par rubrique. Règles de conservation : création et modification avec nouvelle approbation et motif |
| `/scan/:code` | ✅ | Redirige vers la fiche si l’utilisateur a le droit |
| `/profil` | ✅ | MFA avec QR code, sessions actives, mot de passe |
| `/aide` | ✅ | Guide intégré, filtré selon le rôle |

## 2. Exigences fonctionnelles (annexe A)

| Exigence | État | Commentaire |
|---|---|---|
| GEN-001 à GEN-004, GEN-006 à GEN-008 | ✅ | Identifiants UUID, références lisibles, audit, pas de suppression physique, listes filtrées |
| GEN-002 référence selon un modèle paramétrable | ⚠️ | Références uniques et lisibles, mais le format est fixé dans le code : pas d’écran « modèles de référence » |
| GEN-005 référentiels administrables | ✅ | Historique conservé dans le journal d’audit, consultable depuis chaque élément |
| PHY-001, PHY-003, PHY-004, PHY-006, PHY-007 | ✅ | |
| PHY-002 fiche d’unité archivistique | ✅ | Modification journalisée champ par champ ; métrage linéaire saisi ou estimé |
| PHY-005 types de mouvement | ✅ | Type obligatoire : entrée, transfert, sortie temporaire, retour, reclassement, réintégration ; motif en plus |
| PHY-008 états | ✅ | Disponible, prêtée, en consultation, en transfert, à traiter, bloquée, éliminée ; changements contrôlés, motif journalisé, blocage réservé au responsable |
| PHY-009 incidents matériels | ✅ | Fiche numérotée rattachée à la boîte (et au dossier) : nature, gravité, mesure immédiate, clôture avec mesure prise ; historique, filtre de liste et compteur du tableau de bord |
| DIG-001 à DIG-004 | ✅ | ClamAV désactivé en développement (`DOCFLOW_AV_DRIVER=none`) |
| DIG-006 formats | ⚠️ | PDF, JPG, PNG, TIFF, DOCX, XLSX, ODT ; §4.4 cite aussi PPTX et TXT (liste blanche à confirmer par DCS) |
| §4.4 contrôle qualité des scans (lisibilité, orientation, pages manquantes) | ❌ | |
| DIG-005 dérivés de consultation | ⚠️ | L’original est conservé ; pas de vignettes ni de dérivés |
| DIG-007 OCR | ✅ | File d’attente après l’antivirus ; texte natif des PDF lu directement, sinon OCRmyPDF/Tesseract (fra+eng) avec copie PDF/A ; texte indexé et affiché à titre indicatif ; commande `documents:ocr` pour relancer. Activé dans Docker (`DOCFLOW_OCR_DRIVER=ocrmypdf`) |
| DIG-008 import par lot | ✅ | Fichiers reconnus par nom et taille : un lot interrompu se reprend sans doublon. Un fichier déjà présent dans la GED est classé « doublon » sans créer de document. Ouverture et clôture journalisées, chaque document créé porte la référence du lot dans l’audit |
| GED-001 fiche documentaire | ✅ | Mots-clés au dépôt et sur la fiche (20 au plus), pris en compte par la recherche |
| GED-002, GED-006 | ✅ | |
| GED-003 cycle de vie | ⚠️ | Brouillon → validé, bloqué, archivé ; manquent soumis, en validation, publié, suspendu, clos, et des transitions configurables par type |
| §4.5 commentaires sur un document | ✅ | Onglet « Commentaires » : non modifiables, retirables par l’auteur, propriétaire prévenu ; texte jamais copié dans le journal |
| GED-004 relations entre documents | ✅ | Annexe, pièce justificative, avenant, réponse, remplacement, voir aussi ; visibles depuis les deux fiches, limitées au périmètre, sans copie de fichier, ajout et retrait journalisés |
| GED-005 partage interne | ✅ | Partage nominatif, consultation seule (aperçu, commentaires, pas de téléchargement), 7 à 90 jours, plafonné au niveau de confidentialité du destinataire (revérifié à chaque ouverture) ; retrait ; ouvertures, partages et retraits journalisés |
| BUS-001 à BUS-004 courriers, contrats, factures, RH | ❌ ⏳ | Modules d’extension, selon le périmètre retenu |
| WFL-001 à WFL-005 workflows configurables | ❌ ⏳ | Les circuits existants (prêts, éliminations) sont codés, non paramétrables. Pas de délégation (WFL-003) |
| §4.12 propositions de transfert ou de prolongation | ❌ | Seule l’élimination peut être proposée |
| §4.13 rapports de mouvements, retards, consultations, échéances | ✅ | Exports CSV et XLSX journalisés, limités au périmètre : mouvements (période, type), prêts par onglet (retards avec jours de retard, historique), échéances de conservation (atteintes ou à venir, sort final), consultations de documents tirées du journal d’audit (période d’un an au plus ; réservé aux lecteurs du journal). Les ouvertures de documents internes ne sont pas journalisées : le rapport des consultations couvre les téléchargements, les documents confidentiels et secrets, et les accès par partage |
| §4.13 export complet pour la réversibilité (REC-12) | ✅ | `php artisan docflow:export` : toutes les tables en CSV, tous les fichiers et versions, PDF/A, texte OCR, journal d’audit, manifeste SHA-256 ; sans secret ; journalisé |
| Notifications par courriel (§5.1 CDC technique) | ✅ | Toutes les alertes, via la file d’attente, si `DOCFLOW_MAIL_NOTIFICATIONS=true` ; désactivables par chacun dans son profil ; référence et lien seulement |
| Profils « responsable de service », « externe / consultant ponctuel », « référent RH » (§5, annexe C) | ❌ ⏳ | 6 rôles existent ; accès temporaire et limité dans le temps non prévu |
| SRH-001 à SRH-004 | ✅ | |

## 3. Fonctions techniques

| Exigence | État | Commentaire |
|---|---|---|
| Authentification, MFA TOTP, sessions, Argon2id | ✅ | |
| SSO OIDC / SAML (Keycloak ou annuaire DCS) | ❌ ⏳ | Dépend de l’annuaire de DCS (G-10) |
| RBAC + périmètre service / confidentialité (ABAC) | ✅ | Appliqué à toutes les listes, compteurs et notifications |
| Quarantaine + antivirus + SHA-256 + doublons | ✅ | |
| URL signées 5 minutes pour les fichiers | ✅ | |
| Journal d’audit chaîné + `audit:verify` | ✅ | Vérifié chaque nuit par le planificateur |
| Droits PostgreSQL INSERT/SELECT seuls sur `audit_events` | ✅ | `php artisan db:grants` ; réappliqués automatiquement après chaque migration si `DB_APP_ROLE` est défini ; `--check` pour contrôler |
| Recherche plein texte (PostgreSQL FTS) | ✅ | |
| Tâches planifiées | ✅ | Voir ci-dessous |
| Notifications dans l’application | ✅ | Prêts en retard, éliminations à valider et décidées, alertes d’intégrité, échéances de conservation, sans contenu sensible (WFL-004) |
| Exports CSV et XLSX | ✅ | Boîtes, documents, inventaires, rapports d’import par lot, recherche, journal d’audit, tableau de bord, mouvements, prêts, échéances, consultations ; XLSX écrit sans bibliothèque externe |
| Files Redis | ⚠️ | Prévu dans Docker ; files en base de données en développement |
| Stockage MinIO (S3) | ⚠️ | Prévu dans Docker ; disque local en développement. Le contrôle d’intégrité lit les fichiers en flux et fonctionne avec les deux |
| Documentation OpenAPI | ✅ | Générée depuis le code (Scramble) : page `/docs/api` réservée à l’administration, fichier `docs/openapi.json` (OpenAPI 3.1, 105 opérations) |
| Détection des connexions anormales, revue périodique des comptes inactifs (§9.1) | ✅ | Connexion depuis un navigateur + réseau (/24, /48) inconnu ou pas revu depuis 90 jours : journalisée (`auth.new_device`) et signalée à la personne. Premier verrouillage d’un compte signalé aux administrateurs. Comptes actifs sans connexion depuis 90 jours : tâche et filtre « Comptes inactifs » dans l’administration, rappel mensuel ; aucune suspension automatique. Délais réglables (`DOCFLOW_NEW_DEVICE_DAYS`, `DOCFLOW_INACTIVE_DAYS`) |

### Tâches planifiées (conteneur `scheduler`)

| Commande | Fréquence | Rôle |
|---|---|---|
| `loans:remind-overdue` | Jours ouvrés, 08:00 | Relance les emprunteurs en retard (une fois par jour et par prêt) |
| `documents:verify-integrity` | Chaque nuit, 02:00 | Recalcule l’empreinte SHA-256 de chaque fichier ; altération journalisée, signalée aux responsables du périmètre et listée dans leurs tâches |
| `audit:verify` | Chaque nuit, 03:00 | Vérifie la chaîne du journal d’audit |
| `users:review-inactive` | Le 1er du mois, 07:00 | Signale aux administrateurs les comptes actifs sans connexion depuis 90 jours (revue des comptes, §9.1) ; ne suspend rien |
| `retention:notify-due` | Lundi, 07:30 | Signale les échéances atteintes ou à moins de 90 jours (hors gel juridique, conservation définitive et éléments déjà proposés). Aucune élimination n’est déclenchée |

## 4. Qualité et livraison

| Exigence | État |
|---|---|
| CI : Pint, PHPStan niveau 6, Pest, Vitest, ESLint, TypeScript, audits, gitleaks | ✅ |
| E2E des parcours critiques (QLT-03) | ✅ |
| Docker Compose 8 conteneurs | ✅ (à valider sur le serveur cible) |
| Procédures de sauvegarde / restauration (§9.7, REC-11) | ⚠️ `docs/exploitation.md` à compléter |
| Choix technique Laravel + React au lieu de Next.js + NestJS (§8, annexe B) | ⏳ À faire valider par DCS |
| Charte graphique, plan de classement réel, règles de conservation réelles | ⏳ À recevoir de DCS |

## 5. Ordre proposé pour la suite

1. ~~OCR~~ — fait le 8 décembre.
2. ~~Filtres de recherche, métrage, mots-clés, types de mouvement, états de boîte~~ — fait le 8 décembre.
3. ~~Exports XLSX et fiches d’incident matériel~~ — fait le 8 décembre.
4. ~~Partage interne, commentaires, notifications par courriel~~ — fait le 8 décembre.
5. ~~Droits PostgreSQL sur l’audit, export de réversibilité~~ — fait le 8 décembre. OpenAPI fait aussi.
5 bis. ~~Connexions anormales et revue des comptes inactifs (§9.1)~~ — fait le 8 décembre. 5 ter. ~~Exports des rapports (§4.13)~~ — fait le 8 décembre.
Restent, sans décision de DCS : propositions de transfert ou de prolongation (§4.12), états supplémentaires du cycle de vie (GED-003).
6. Selon la décision de DCS : cycle de vie configurable des documents, workflows et délégations, propositions de transfert ou de prolongation, nouveaux profils, puis module Courriers.
