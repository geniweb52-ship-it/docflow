<?php

namespace App\Modules\Identity\Support;

/**
 * Catalogue des permissions et des rôles de la V1 (CDC §5.2, spatie/laravel-permission).
 * Source unique : le seeder et les tests s'en servent ; les menus du frontend en découlent via GET /me.
 */
final class AccessCatalog
{
    /** @var list<string> */
    public const PERMISSIONS = [
        'dashboard.view', 'search.use',
        'location.view', 'location.manage',
        'box.view', 'box.create', 'box.update', 'label.print',
        'movement.create', 'loan.request', 'loan.approve',
        'inventory.view', 'inventory.manage',
        'document.view', 'document.create', 'document.download',
        'retention.view', 'disposal.approve',
        'audit.view', 'export.run',
        'admin.access',
    ];

    private const ARCHIVIST = [
        'dashboard.view', 'search.use', 'location.view', 'location.manage', 'box.view', 'box.create', 'box.update',
        'label.print', 'movement.create', 'loan.request', 'inventory.view', 'inventory.manage',
        'document.view', 'document.create', 'document.download', 'retention.view',
    ];

    /**
     * Rôles : libellé, MFA obligatoire (CDC §6.1) et permissions.
     * L'administrateur fonctionnel n'a aucun accès métier aux documents (cahier fonctionnel §5).
     *
     * @var array<string, array{label: string, mfa_required: bool, permissions: list<string>}>
     */
    public const ROLES = [
        'admin_fonctionnel' => [
            'label' => 'Administrateur fonctionnel',
            'mfa_required' => true,
            'permissions' => ['dashboard.view', 'admin.access', 'audit.view', 'export.run'],
        ],
        'responsable_archives' => [
            'label' => 'Responsable archives',
            'mfa_required' => true,
            'permissions' => [...self::ARCHIVIST, 'loan.approve', 'disposal.approve', 'audit.view', 'export.run'],
        ],
        'archiviste' => [
            'label' => 'Archiviste',
            'mfa_required' => false,
            'permissions' => self::ARCHIVIST,
        ],
        'agent' => [
            'label' => 'Agent',
            'mfa_required' => false,
            'permissions' => ['dashboard.view', 'search.use', 'box.view', 'loan.request', 'document.view', 'document.create', 'document.download'],
        ],
        'direction' => [
            'label' => 'Direction',
            'mfa_required' => true,
            'permissions' => ['dashboard.view', 'search.use', 'box.view', 'document.view', 'document.download', 'retention.view', 'disposal.approve', 'export.run'],
        ],
        'auditeur' => [
            'label' => 'Auditeur',
            'mfa_required' => true,
            'permissions' => ['dashboard.view', 'audit.view', 'export.run'],
        ],
    ];

    public static function roleRequiresMfa(string $role): bool
    {
        return self::ROLES[$role]['mfa_required'] ?? false;
    }
}
