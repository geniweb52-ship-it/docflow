<?php

return [
    /* Durée maximale d'une session depuis la connexion, en heures (CDC §6.1). L'inactivité est réglée par SESSION_LIFETIME. */
    'session_max_hours' => (int) env('DOCFLOW_SESSION_MAX_HOURS', 10),

    /* Refus des mots de passe compromis (Have I Been Pwned, k-anonymat). Désactivé en test et hors ligne. */
    'password_check_breaches' => (bool) env('DOCFLOW_PASSWORD_CHECK_BREACHES', true),

    /*
     * Proxys de confiance (TLS terminé en amont : Render, Vercel, nginx) : « * » ou adresses séparées par des virgules.
     * Vide : aucun, l'API est appelée directement. Ne mettre « * » que si l'API n'est joignable qu'à travers le proxy.
     */
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    /* Libellé du site affiché sur le tableau de bord. */
    'site_label' => env('DOCFLOW_SITE_LABEL', 'Siège DCS'),

    /* Limite d'appels à l'API par utilisateur et par minute (CDC §5.4 : 60). Un scan rapide en inventaire peut s'en approcher. */
    'api_rate_per_minute' => (int) env('DOCFLOW_API_RATE_PER_MINUTE', 60),

    /* Adresse de l'interface web, pour les liens envoyés par courriel (invitation). */
    'frontend_url' => rtrim((string) env('DOCFLOW_FRONTEND_URL', 'http://localhost:5173'), '/'),

    /*
     * Notifications par courriel (CDC technique §5.1), en plus de la cloche. Désactivé par défaut pour qu'un poste
     * de développement relié à un vrai serveur SMTP n'écrive pas aux comptes de démonstration. Chaque utilisateur
     * peut aussi les couper dans son profil.
     */
    /*
     * Jeu de démonstration sur un serveur en ligne (docflow:demo-data, lancé au démarrage sur Render) : Store, boîtes,
     * dossiers, prêts, inventaires, documents et éliminations fictifs, chargés une seule fois si la base n'a aucune boîte.
     * Les personnes fictives ne peuvent pas se connecter. Jamais sur un serveur qui contient des archives réelles.
     */
    'demo_data' => (bool) env('DOCFLOW_DEMO_DATA', false),

    'notifications' => [
        'mail' => (bool) env('DOCFLOW_MAIL_NOTIFICATIONS', false),
    ],

    /*
     * Sécurité des comptes (CDC §9.1).
     * - new_device_days : une connexion depuis un navigateur + réseau pas revu depuis ce nombre de jours est signalée ;
     * - inactive_days : un compte actif sans connexion depuis ce nombre de jours est proposé à la revue des comptes ;
     * - all_permissions : chaque rôle reçoit toutes les permissions (démonstration) ; les périmètres service/confidentialité
     *   et la double authentification par rôle restent appliqués.
     */
    'security' => [
        'all_permissions' => (bool) env('DOCFLOW_ALL_PERMISSIONS', false),
        'new_device_days' => (int) env('DOCFLOW_NEW_DEVICE_DAYS', 90),
        'inactive_days' => (int) env('DOCFLOW_INACTIVE_DAYS', 90),
    ],

    /* Identifiants de connexion qui reçoivent à chaque démarrage un accès complet : rôles d'administration et périmètre sur chaque service. */
    'full_access_usernames' => array_values(array_filter(array_map('trim', explode(',', (string) env('DOCFLOW_FULL_ACCESS_USERS', ''))))),

    /* Validité du lien d'invitation d'un nouveau compte, en heures. */
    'invitation_ttl_hours' => (int) env('DOCFLOW_INVITATION_TTL_HOURS', 72),

    /* Dépôt de documents (DIG-001) : formats acceptés, taille maximale et taille des morceaux d'envoi, en octets. */
    'uploads' => [
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'docx', 'xlsx', 'odt'],
        'max_size' => (int) env('DOCFLOW_UPLOAD_MAX_SIZE', 200 * 1024 * 1024),
        'chunk_size' => (int) env('DOCFLOW_UPLOAD_CHUNK_SIZE', 8 * 1024 * 1024),
    ],

    /* Disque de stockage des fichiers (hors racine web). */
    'documents_disk' => env('DOCFLOW_DOCUMENTS_DISK', 'local'),

    /*
     * Antivirus des fichiers déposés (CDC §6.4) : « clamav » (démon clamd, commande INSTREAM) ou « none ».
     * « none » ne doit servir qu'en développement : le fichier sort de quarantaine sans analyse, et c'est journalisé.
     */
    'antivirus' => [
        'driver' => env('DOCFLOW_AV_DRIVER', 'clamav'),
        'host' => env('CLAMAV_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
    ],

    /*
     * OCR des fichiers sains (DIG-007), en tâche de fond (file « default », conteneur worker).
     * - « ocrmypdf » : PDF avec texte natif lu par pdftotext ; PDF scanné passé à ocrmypdf (PDF/A dérivé + texte) ;
     *   image passée à tesseract. Outils présents dans l'image Docker.
     * - « none » : pas d'OCR (statut « non applicable »).
     */
    'ocr' => [
        'driver' => env('DOCFLOW_OCR_DRIVER', 'none'),
        'languages' => env('DOCFLOW_OCR_LANGUAGES', 'fra+eng'),
        'timeout' => (int) env('DOCFLOW_OCR_TIMEOUT', 900),
        /* Texte natif jugé suffisant au-delà de ce nombre de caractères par page. */
        'native_text_min_chars_per_page' => 40,
        /* Texte conservé par version (au-delà, tronqué ; l'index plein texte de PostgreSQL est limité à 1 Mo). */
        'max_chars' => 500_000,
        'binaries' => [
            'ocrmypdf' => env('DOCFLOW_OCRMYPDF_BIN', 'ocrmypdf'),
            'tesseract' => env('DOCFLOW_TESSERACT_BIN', 'tesseract'),
            'pdftotext' => env('DOCFLOW_PDFTOTEXT_BIN', 'pdftotext'),
            'pdfinfo' => env('DOCFLOW_PDFINFO_BIN', 'pdfinfo'),
        ],
    ],
];
