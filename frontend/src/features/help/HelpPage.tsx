import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { Card, CardHeader } from '@/components/ui/card'
import { useMe } from '@/features/auth/api'
import type { Permission } from '@/lib/api/types'

interface Section {
  id: string
  title: string
  /** Section affichée seulement si l'utilisateur a l'une de ces permissions. */
  permission?: Permission[]
  body: ReactNode
}

const Steps = ({ children }: { children: ReactNode }) => <ol className="list-decimal space-y-1.5 pl-5">{children}</ol>
const Points = ({ children }: { children: ReactNode }) => <ul className="list-disc space-y-1.5 pl-5">{children}</ul>
const Key = ({ children }: { children: ReactNode }) => <kbd className="rounded border border-line-strong bg-paper-hover px-1.5 py-0.5 font-mono text-[12px]">{children}</kbd>
const Go = ({ to, children }: { to: string; children: ReactNode }) => (
  <Link to={to} className="font-medium text-brand underline underline-offset-2">
    {children}
  </Link>
)
const Sub = ({ children }: { children: ReactNode }) => <h3 className="mt-4 mb-1.5 font-semibold text-ink first:mt-0">{children}</h3>

const SECTIONS: Section[] = [
  {
    id: 'demarrer',
    title: 'Premiers pas',
    body: (
      <>
        <Sub>Activer votre compte</Sub>
        <Steps>
          <li>Ouvrez le courriel « Invitation à DocFlow » et cliquez sur « Définir mon mot de passe » (lien valable 72 heures, utilisable une seule fois).</li>
          <li>Choisissez un mot de passe d’au moins 12 caractères, que vous n’utilisez nulle part ailleurs.</li>
          <li>Connectez-vous avec votre identifiant (indiqué dans le courriel) et ce mot de passe.</li>
        </Steps>
        <p className="mt-2">Lien expiré ou perdu ? Demandez à l’administrateur de vous « renvoyer l’invitation ».</p>

        <Sub>Double authentification (obligatoire pour les responsables, la direction, l’audit et l’administration)</Sub>
        <Steps>
          <li>Installez sur votre téléphone une application d’authentification : Google Authenticator ou Microsoft Authenticator.</li>
          <li>
            Dans DocFlow, ouvrez <Go to="/profil">Mon profil</Go> → « Activer la double authentification ».
          </li>
          <li>Dans l’application du téléphone : « + » → « Scanner un QR code », puis scannez le code affiché.</li>
          <li>Saisissez le code à 6 chiffres affiché par le téléphone, avant qu’il ne change (toutes les 30 secondes).</li>
        </Steps>
        <p className="mt-2">Ensuite, à chaque connexion, DocFlow demande ce code. Téléphone perdu ou changé : l’administrateur peut réinitialiser votre double authentification.</p>

        <Sub>Sécurité de la session</Sub>
        <Points>
          <li>Vous êtes déconnecté après 30 minutes sans activité, et au plus tard 10 heures après la connexion.</li>
          <li>
            <Go to="/profil">Mon profil</Go> liste vos sessions ouvertes (ordinateur, téléphone) : vous pouvez fermer celles que vous ne reconnaissez pas.
          </li>
          <li>Après 5 erreurs de mot de passe, le compte est bloqué quelques minutes.</li>
        </Points>
      </>
    ),
  },
  {
    id: 'reperer',
    title: 'Se repérer dans l’application',
    body: (
      <Points>
        <li>
          <strong>Menu de gauche</strong> : il ne montre que ce que votre rôle permet. Sur téléphone ou tablette, il s’ouvre avec le bouton ☰ en haut à gauche.
        </li>
        <li>
          <strong>Recherche</strong> : la barre en haut (raccourci <Key>Ctrl</Key> + <Key>K</Key>) cherche une boîte, un dossier ou un document par référence ou par mot.
        </li>
        <li>
          <strong>Scanner</strong> : le bouton en haut à droite ouvre la caméra pour lire l’étiquette QR d’une boîte ; une douchette USB fonctionne aussi (elle « tape » le code).
        </li>
        <li>
          <strong>Cloche</strong> : vos notifications (prêt validé ou en retard, élimination à valider, alerte d’intégrité, échéance de conservation, partage, commentaire…). Elles se mettent à jour chaque minute et ne contiennent que la référence de l’élément, jamais son contenu. Elles peuvent aussi arriver par courriel : réglage dans Mon profil.
        </li>
        <li>
          <strong>
            <Go to="/">Tableau de bord</Go>
          </strong>{' '}
          : chiffres clés de votre périmètre, activité par jour, répartition par service, par type, par statut et par confidentialité, occupation du Store, éléments en attente et prêts en retard. En haut à droite, choisissez la période, le service et le type de document ; « Exporter » télécharge ces chiffres en CSV.
        </li>
        <li>
          <strong>
            <Go to="/taches">Mes tâches</Go>
          </strong>{' '}
          : ce qui attend une action de votre part (prêts à valider, éliminations à approuver, écarts d’inventaire, alertes d’intégrité).
        </li>
        <li>
          <strong>Accès non autorisé</strong> : vous voyez ce message si l’élément est hors de votre service ou au-dessus de votre niveau de confidentialité. Pour élargir vos droits, adressez-vous à l’administrateur.
        </li>
      </Points>
    ),
  },
  {
    id: 'chargement',
    title: 'Temps de chargement : ce qui est normal',
    body: (
      <>
        <Points>
          <li>
            <strong>Une fine barre bleue en haut de l’écran</strong> signifie que DocFlow échange avec le serveur. Elle n’apparaît que si l’attente dépasse 0,3 seconde.
          </li>
          <li>
            <strong>« Chargement plus long que d’habitude… »</strong> apparaît après 5 secondes : la connexion ou le serveur est lent, mais la page n’est pas figée. Ne cliquez pas plusieurs fois sur le même bouton.
          </li>
          <li>
            <strong>Première ouverture</strong> : DocFlow se télécharge dans le navigateur (environ 1 seconde en 4G). Les fois suivantes, il est déjà en mémoire et s’ouvre plus vite.
          </li>
          <li>
            <strong>Durées habituelles</strong> : une liste ou une fiche s’affiche en moins d’une seconde ; le tableau de bord en une à deux secondes ; un export ou un gros dépôt peut prendre plus longtemps et affiche sa propre progression.
          </li>
          <li>
            <strong>Document « En quarantaine »</strong> : après un dépôt, le fichier est vérifié par l’antivirus. La fiche se met à jour seule après quelques secondes ; inutile de recharger.
          </li>
        </Points>
        <Sub>Si c’est vraiment lent</Sub>
        <Steps>
          <li>Vérifiez votre connexion (Wi-Fi ou 4G) en ouvrant un autre site.</li>
          <li>Rechargez la page avec la touche F5 : vous restez connecté.</li>
          <li>Si un message d’erreur s’affiche, cliquez sur « Réessayer ».</li>
          <li>Si le problème continue, prévenez l’administrateur en indiquant l’heure et la page concernée.</li>
        </Steps>
      </>
    ),
  },
  {
    id: 'emplacements',
    title: 'Emplacements du Store',
    permission: ['location.view'],
    body: (
      <>
        <p>
          <Go to="/archives/emplacements">Emplacements</Go> montre l’arbre du Store : site → local → zone → rayonnage → travée → tablette, avec le taux de remplissage de chaque niveau.
        </p>
        <Points>
          <li>Cliquez sur un niveau pour voir son contenu et sa capacité.</li>
          <li>Les responsables et archivistes peuvent créer ou modifier un emplacement (code, libellé, capacité).</li>
        </Points>
      </>
    ),
  },
  {
    id: 'boites',
    title: 'Boîtes, dossiers et étiquettes',
    permission: ['box.view'],
    body: (
      <>
        <p>
          <Go to="/archives/boites">Boîtes et dossiers</Go> liste les boîtes de votre périmètre. Filtrez par service, statut ou emplacement ; le lien de la page garde vos filtres (vous pouvez le partager).
        </p>
        <Sub>Créer une boîte et imprimer son étiquette</Sub>
        <Steps>
          <li>« Nouvelle boîte » : service, titre, dates extrêmes, confidentialité, règle de conservation, tablette de rangement et, si vous le connaissez, le métrage linéaire (sinon il est estimé).</li>
          <li>La référence (ex. BOX-A03-T2-0030) est attribuée automatiquement.</li>
          <li>Sur la fiche, « Étiquette » produit le PDF à imprimer ; dans la liste, cochez plusieurs boîtes pour imprimer une planche.</li>
          <li>Sur la fiche de la boîte, « Ajouter un dossier » enregistre chaque dossier qu’elle contient.</li>
        </Steps>
        <p className="mt-2">La fiche d’une boîte montre son emplacement exact, ses dossiers, l’historique de ses déplacements et son QR code.</p>
        <Points>
          <li>« Modifier » change l’intitulé, la typologie, les dates, l’état matériel ou le métrage ; chaque changement est journalisé.</li>
          <li>« Changer l’état » (motif obligatoire) : disponible, en consultation, en transfert, à traiter, bloquée. Bloquer ou débloquer est réservé au responsable.</li>
          <li>« Signaler un incident » (humidité, poussière, déchirure, infestation, emballage) ouvre une fiche rattachée à la boîte ; « Clore la fiche » enregistre la mesure prise. La liste des boîtes peut n’afficher que celles avec un incident ouvert.</li>
        </Points>
      </>
    ),
  },
  {
    id: 'mouvements',
    title: 'Déplacer une boîte',
    permission: ['movement.create'],
    body: (
      <>
        <Steps>
          <li>
            Ouvrez <Go to="/archives/mouvements/scan">Mouvements → Scanner</Go> (ou le bouton « Scanner » en bas de l’écran sur téléphone).
          </li>
          <li>Scannez l’étiquette de la boîte, ou tapez sa référence (ex. BOX-A03-T2-0030).</li>
          <li>Scannez ou tapez la tablette de destination (ex. A-R04-T1).</li>
          <li>Choisissez le type de mouvement (entrée, transfert, sortie temporaire, retour, reclassement, réintégration) et le « Motif du déplacement », puis validez : le déplacement est enregistré dans le registre et sur la fiche de la boîte.</li>
        </Steps>
        <p className="mt-2">Sur ordinateur, la saisie au clavier ou une douchette USB suffit ; la caméra fonctionne sur téléphone et tablette.</p>
      </>
    ),
  },
  {
    id: 'prets',
    title: 'Prêts',
    permission: ['loan.request', 'loan.approve'],
    body: (
      <>
        <Sub>Demander un prêt</Sub>
        <Steps>
          <li>Sur la fiche d’un dossier ou d’une boîte, cliquez « Demander un prêt ».</li>
          <li>Indiquez le motif et la date de retour souhaitée (60 jours au maximum).</li>
          <li>
            Suivez votre demande dans <Go to="/archives/prets">Prêts</Go>, onglet « Mes demandes » ; une notification vous prévient de la décision.
          </li>
        </Steps>
        <Sub>Valider, remettre, récupérer (responsable des archives)</Sub>
        <Points>
          <li>Onglet « Demandes » : approuver ou refuser (le refus exige un motif).</li>
          <li>« Remettre » enregistre la sortie physique ; « Retour » enregistre le retour et l’état du dossier.</li>
          <li>Onglet « En retard » : le bouton « Relancer les retardataires » envoie un rappel à chacun. Le nombre de retards s’affiche aussi dans le menu.</li>
        </Points>
      </>
    ),
  },
  {
    id: 'inventaires',
    title: 'Inventaires',
    permission: ['inventory.view'],
    body: (
      <Steps>
        <li>
          <Go to="/archives/inventaires">Inventaires</Go> → « Nouvelle campagne » : choisissez une zone. DocFlow fige la liste des boîtes attendues.
        </li>
        <li>Dans la campagne, scannez chaque boîte trouvée, tablette par tablette.</li>
        <li>DocFlow classe chaque boîte : conforme, hors place, non localisée ou inconnue.</li>
        <li>« Clôturer la campagne » la termine ; le rapport d’écarts se télécharge en CSV.</li>
      </Steps>
    ),
  },
  {
    id: 'documents',
    title: 'Documents numériques',
    permission: ['document.view', 'document.create'],
    body: (
      <>
        <Sub>Déposer</Sub>
        <Steps>
          <li>
            <Go to="/documents/depot">Dépôt</Go> : glissez un ou plusieurs fichiers (PDF, images, Word, Excel ; 200 Mo au maximum).
          </li>
          <li>Renseignez le type de document : les champs obligatoires changent selon le type (ex. cocontractant pour un contrat). Ajoutez si vous voulez des mots-clés, séparés par des virgules.</li>
          <li>Rattachez si besoin le document à un dossier physique.</li>
          <li>Le document passe d’abord « En quarantaine » le temps du contrôle antivirus, puis « Brouillon ». Un fichier infecté est bloqué.</li>
          <li>Ensuite, DocFlow lit le texte des PDF et des images (OCR) ; il apparaît dans l’onglet « Texte OCR » et sert à la recherche. Ce texte peut contenir des erreurs : seul le fichier fait foi.</li>
        </Steps>
        <Sub>Importer un lot</Sub>
        <Points>
          <li>Avec plusieurs fichiers, cochez « Enregistrer comme lot d’import » et donnez un libellé : le lot suit chaque fichier (importé, doublon, erreur).</li>
          <li>
            Si l’envoi est interrompu, ouvrez le lot dans <Go to="/documents/lots">Imports par lot</Go> et redéposez les fichiers : seuls ceux qui n’ont pas abouti sont envoyés.
          </li>
          <li>Un fichier déjà présent dans la GED est classé « doublon » sans créer de document. Clôturez le lot, puis téléchargez son rapport CSV.</li>
        </Points>
        <Sub>Consulter</Sub>
        <Points>
          <li>
            <Go to="/documents">Tous les documents</Go> : filtres par type, service, statut, confidentialité ; export CSV.
          </li>
          <li>La fiche affiche l’aperçu, les métadonnées, les mots-clés (modifiables), les versions, l’empreinte SHA-256 et l’historique.</li>
          <li>« Nouvelle version » remplace le fichier sans effacer l’ancien : toutes les versions restent consultables.</li>
          <li>L’onglet « Relations » relie le document à un autre (annexe, avenant, réponse…) sans copier de fichier ; le lien apparaît sur les deux fiches.</li>
          <li>L’onglet « Commentaires » permet d’échanger sur le document ; son propriétaire est prévenu.</li>
          <li>L’onglet « Partages » donne à un collègue hors de votre service une consultation seule, pour 7 à 90 jours. Il le retrouve dans <Go to="/documents/partages">Partagés avec moi</Go>, sans pouvoir le télécharger ni le modifier.</li>
          <li>L’ouverture d’un document confidentiel ou secret est enregistrée dans le journal d’audit.</li>
        </Points>
      </>
    ),
  },
  {
    id: 'recherche',
    title: 'Rechercher',
    permission: ['search.use'],
    body: (
      <>
        <Points>
          <li>
            <Go to="/recherche">Recherche</Go> cherche dans l’intitulé, la référence et le contenu des documents.
          </li>
          <li>Affinez avec les filtres de gauche : type, service producteur, support, statut, emplacement, auteur, confidentialité, période, « contient du texte OCR ». Les mots-clés et le texte OCR comptent aussi.</li>
          <li>Les filtres actifs s’affichent au-dessus des résultats ; cliquez sur la croix d’un filtre pour le retirer.</li>
          <li>Triez par pertinence, date ou référence. « Exporter » télécharge les résultats en CSV (si votre rôle le permet) ; l’export est journalisé.</li>
        </Points>
        <p className="mt-2">Résultats et compteurs ne portent que sur votre périmètre : un document hors de votre service ou de votre niveau de confidentialité n’apparaît pas.</p>
      </>
    ),
  },
  {
    id: 'conservation',
    title: 'Conservation et élimination',
    permission: ['retention.view', 'disposal.approve'],
    body: (
      <Steps>
        <li>
          <Go to="/conservation">Conservation</Go>, onglet « Échues » : les boîtes et documents dont la durée de conservation est atteinte.
        </li>
        <li>Cochez les éléments à éliminer → « Proposer l’élimination ». Les éléments sous gel juridique ou à conservation définitive sont exclus.</li>
        <li>Deux validations par deux personnes différentes sont obligatoires ; l’auteur de la proposition ne peut pas la valider.</li>
        <li>Une fois validée, téléchargez le bordereau d’élimination (PDF), procédez à la destruction, puis « Constater l’élimination ».</li>
      </Steps>
    ),
  },
  {
    id: 'audit',
    title: 'Journal d’audit',
    permission: ['audit.view'],
    body: (
      <Points>
        <li>
          <Go to="/audit">Journal d’audit</Go> : toutes les actions sensibles (connexions, consultations confidentielles, mouvements, prêts, droits, éliminations).
        </li>
        <li>Filtrez par utilisateur, action, objet et période.</li>
        <li>« Vérifier l’intégrité » contrôle que personne n’a modifié le journal (chaînage des empreintes).</li>
      </Points>
    ),
  },
  {
    id: 'admin',
    title: 'Administration',
    permission: ['admin.access'],
    body: (
      <>
        <Sub>Créer un utilisateur</Sub>
        <Steps>
          <li>
            <Go to="/admin/utilisateurs">Administration</Go> → « Nouvel utilisateur » : nom, identifiant, courriel, service, rôle(s), niveau de confidentialité maximal.
          </li>
          <li>« Créer et inviter » : l’utilisateur reçoit un courriel pour choisir son mot de passe. Son statut reste « Invité » jusque-là.</li>
          <li>Courriel non reçu (dossier spam, lien expiré) : bouton « Renvoyer l’invitation » (icône enveloppe) ; l’ancien lien cesse de fonctionner.</li>
        </Steps>
        <Sub>Gérer</Sub>
        <Points>
          <li>Changer les rôles, le service ou la confidentialité exige un motif, enregistré dans le journal.</li>
          <li>« Suspendre » coupe immédiatement toutes les sessions de la personne ; « Réactiver » rétablit l’accès.</li>
          <li>« Réinitialiser le MFA » : la personne devra enrôler un nouveau téléphone.</li>
        </Points>
        <Sub>Référentiels</Sub>
        <Points>
          <li>
            <Go to="/admin/referentiels">Référentiels</Go> : services, plan de classement, types documentaires, confidentialité, règles de conservation.
          </li>
          <li>Les codes ne changent plus après création. Renommer une rubrique du plan de classement la fait passer à la version suivante ; l’ancien libellé reste dans son historique.</li>
          <li>Un type documentaire définit ses métadonnées obligatoires et sa règle de conservation ; les changements valent pour les prochains dépôts.</li>
          <li>Modifier une règle de conservation exige un motif et une nouvelle approbation.</li>
          <li>Rien n’est supprimé : « Désactiver » retire l’élément des listes de saisie, « Réactiver » le rétablit. L’icône historique montre qui a modifié quoi, quand, avant → après.</li>
          <li>Les niveaux de confidentialité sont en consultation seule : ils relèvent du RSSI.</li>
        </Points>
      </>
    ),
  },
  {
    id: 'faq',
    title: 'Questions fréquentes',
    body: (
      <dl className="space-y-3">
        <div>
          <dt className="font-semibold">« Code invalide ou expiré » à la double authentification</dt>
          <dd>Vérifiez que l’heure du téléphone est automatique, saisissez le code affiché à l’instant, et utilisez le QR code plutôt que la clé tapée à la main.</dd>
        </div>
        <div>
          <dt className="font-semibold">Je ne vois pas une boîte ou un document qu’un collègue voit</dt>
          <dd>Il est hors de votre service ou au-dessus de votre niveau de confidentialité. Seul l’administrateur peut modifier votre périmètre.</dd>
        </div>
        <div>
          <dt className="font-semibold">Le lien d’invitation ne marche plus</dt>
          <dd>Il a expiré (72 heures), a déjà servi, ou une nouvelle invitation l’a remplacé. Demandez un nouvel envoi.</dd>
        </div>
        <div>
          <dt className="font-semibold">Un menu a disparu</dt>
          <dd>Vos droits ont changé. Les menus suivent toujours votre rôle actuel.</dd>
        </div>
      </dl>
    ),
  },
]

/** Guide d'utilisation intégré : n'affiche que les sections utiles au rôle de l'utilisateur. */
export default function HelpPage() {
  const { data: me } = useMe()
  const visible = SECTIONS.filter((s) => !s.permission || s.permission.some((p) => me?.permissions.includes(p)))

  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader title="Aide" subtitle="Guide d’utilisation de DocFlow, limité à ce que votre rôle vous permet de faire." />
      <div className="grid gap-6 lg:grid-cols-[220px_1fr]">
        <nav aria-label="Sommaire de l’aide" className="lg:sticky lg:top-6 lg:self-start">
          <ul className="space-y-1 text-sm">
            {visible.map((s) => (
              <li key={s.id}>
                <a href={`#${s.id}`} className="block rounded-md px-2 py-1.5 text-ink-2 hover:bg-paper-hover hover:text-ink">
                  {s.title}
                </a>
              </li>
            ))}
          </ul>
        </nav>
        <div className="space-y-5">
          {visible.map((s) => (
            <Card key={s.id} id={s.id} aria-labelledby={`${s.id}-title`} className="scroll-mt-6">
              <CardHeader titleId={`${s.id}-title`} title={s.title} />
              <div className="px-5 pb-5 text-sm leading-relaxed text-ink-2">{s.body}</div>
            </Card>
          ))}
        </div>
      </div>
    </div>
  )
}
