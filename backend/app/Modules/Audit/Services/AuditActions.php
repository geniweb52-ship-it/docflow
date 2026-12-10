<?php

namespace App\Modules\Audit\Services;

/**
 * Libellés lisibles des actions journalisées (affichés dans le journal d'audit).
 */
final class AuditActions
{
    public const LABELS = [
        'auth.login' => 'Connexion',
        'auth.login_failed' => 'Échec de connexion',
        'auth.mfa_failed' => 'Échec de vérification MFA',
        'auth.logout' => 'Déconnexion',
        'auth.locked' => 'Compte verrouillé temporairement',
        'auth.session_revoke' => 'Fermeture de session',
        'auth.mfa_enable' => 'Activation MFA',
        'auth.password' => 'Changement de mot de passe',
        'user.create' => 'Création de compte',
        'demo.seed' => 'Chargement du jeu de démonstration',
        'user.update' => 'Modification de compte',
        'user.rights' => 'Modification des droits',
        'user.suspend' => 'Suspension de compte (sessions révoquées)',
        'user.reactivate' => 'Réactivation de compte',
        'user.reset-mfa' => 'Réinitialisation MFA',
        'user.invite' => 'Envoi d’invitation',
        'user.activate' => 'Activation de compte (premier mot de passe)',
        'service.create' => 'Création de service',
        'document_type.create' => 'Création de type documentaire',
        'service.update' => 'Modification de service',
        'document_type.update' => 'Modification de type documentaire',
        'classification.create' => 'Modification du plan de classement',
        'classification.update' => 'Modification de rubrique du plan de classement',
        'retention_rule.create' => 'Création de règle de conservation',
        'retention_rule.update' => 'Modification de règle de conservation',
        'location.create' => 'Création d’emplacement',
        'location.update' => 'Modification d’emplacement',
        'box.create' => 'Création de boîte',
        'box.update' => 'Modification de boîte',
        'box.status' => 'Changement d’état de boîte',
        'box.incident' => 'Incident matériel signalé',
        'box.incident_resolved' => 'Incident matériel traité',
        'folder.create' => 'Création de dossier',
        'folder.update' => 'Modification de dossier',
        'label.print' => 'Impression d’étiquette',
        'movement.create' => 'Déplacement de boîte',
        'loan.request' => 'Demande de prêt',
        'loan.approve' => 'Validation de prêt',
        'loan.reject' => 'Refus de prêt',
        'loan.checkout' => 'Remise de prêt',
        'loan.return' => 'Retour de prêt',
        'loan.remind' => 'Relance des retards',
        'inventory.create' => 'Ouverture d’inventaire',
        'inventory.finding' => 'Constat d’inventaire',
        'inventory.close' => 'Clôture d’inventaire',
        'document.create' => 'Dépôt de document',
        'document.scan' => 'Analyse antivirus',
        'document.ocr' => 'Reconnaissance du texte (OCR)',
        'document.ocr_text' => 'Lecture du texte OCR d’un document confidentiel',
        'document.view' => 'Consultation de document confidentiel',
        'document.update' => 'Modification de document',
        'document.version' => 'Nouvelle version',
        'document.download' => 'Téléchargement',
        'document.integrity' => 'Contrôle d’intégrité des fichiers',
        'document.relate' => 'Relation entre documents ajoutée',
        'document.unrelate' => 'Relation entre documents retirée',
        'export.reversibility' => 'Export complet de réversibilité',
        'document.share' => 'Partage de document',
        'document.share_revoke' => 'Retrait d’un partage',
        'document.comment' => 'Commentaire sur un document',
        'document.comment_delete' => 'Commentaire retiré',
        'auth.preferences' => 'Préférences de notification',
        'import.create' => 'Ouverture d’un lot d’import',
        'import.close' => 'Clôture d’un lot d’import',
        'disposal.propose' => 'Proposition d’élimination',
        'disposal.approve' => 'Validation d’élimination',
        'disposal.reject' => 'Refus d’élimination',
        'disposal.execute' => 'Élimination exécutée',
        'export.run' => 'Export',
        'audit.verify' => 'Vérification de la chaîne d’audit',
        'audit.export' => 'Export du journal d’audit',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }
}
