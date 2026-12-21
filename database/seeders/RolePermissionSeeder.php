<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    private const string GUARD = 'web';

    /**
     * All application roles.
     *
     * @var list<string>
     */
    private const array ROLES = [
        RoleName::SuperAdmin->value,
        RoleName::Admin->value,
        'MANAGER',
        'USER',
        'MARKETING_MANAGER',
        'DIRECTOR_ASSISTANT',
        'TECHNICAL_SUPERVISOR',
        'REPRESENTATION_COMPANY',
        'PUBLIC_COMPANY',
        'EXTERNAL_OPERATORS',
        'PUBLIC_ADJUSTER',
        'INSURANCE_ADJUSTER',
        'TECHNICAL_SERVICES',
        'MARKETING',
        'WAREHOUSE',
        'ADMINISTRATIVE',
        'COLLECTIONS',
        'REPORTES',
        'SALESPERSON',
        'LEAD',
        'EMPLOYEES',
        'CLIENT',
        'CONTACT',
        'SPECTATOR',
        'MODERATOR',
        'GUEST',
    ];

    /**
     * Standard AquaShield restoration & ops modules — each gets the full CRUD action set.
     * Permission name format: "{ACTION}_{MODULE}" (e.g. "VIEW_ANY_CLAIM").
     *
     * @var list<string>
     */
    private const array MODULES = [
        'USER',
        'EMAIL_DATA',
        'AVAILABILITY_RULE',
        'AVAILABILITY_EXCEPTION',
        'PORTFOLIO',
        'PROJECT_TYPE',
        'APPOINTMENT',
        'BLOG_CATEGORY',
        'POST',
        'SOCIAL_MEDIA',
        'CAMPAIGNS',
        'CALL_RECORD',
        'ROLE',
        'PERMISSION',
        'INSURANCE_COMPANY',
        'INVOICE_DEMO',
        'INVOICE',
        'PUBLIC_COMPANY',
        'TYPE_DAMAGE',
        'CAUSE_OF_LOSS',
        'CLAIM_STATU',
        'ALLIANCE_COMPANY',
        'ZONE',
        'CATEGORY_PRODUCT',
        'CLAIM',
        'SCOPE_SHEET',
        'ESTIMATE',
        'MANAGER',
        'SALESPERSON',
        'MARKETING_MANAGER',
        'DIRECTOR_ASSISTANT',
        'TECHNICAL_SUPERVISOR',
        'REPRESENTATION_COMPANY',
        'EXTERNAL_OPERATORS',
        'PUBLIC_ADJUSTER',
        'INSURANCE_ADJUSTER',
        'TECHNICAL_SERVICES',
        'MARKETING',
        'WAREHOUSE',
        'ADMINISTRATIVE',
        'COLLECTIONS',
        'REPORTES',
        'LEAD',
        'EMPLOYEES',
        'CLIENT',
        'CONTACT',
        'SPECTATOR',
        'SALESPERSON_SIGNATURE',
        'SERVICE_REQUEST',
        'PRODUCT',
        'MORTGAGE_COMPANY',
        'CUSTOMER',
        'PROPERTY',
        'SERVICE_CATEGORY',
        'DOCUMENT_TEMPLATE',
        'DOCUMENT_TEMPLATE_ALLIANCE',
        'DOCUMENT_TEMPLATE_ADJUSTER',
        'ESX_FILE',
    ];

    /**
     * Reference catalogues claim intake reads from. ADMIN manages them; the
     * inspector (TECHNICAL_SERVICES) only reads them.
     *
     * @var list<string>
     */
    private const array CATALOG_MODULES = [
        'INSURANCE_COMPANY',
        'PUBLIC_COMPANY',
        'ALLIANCE_COMPANY',
        'MORTGAGE_COMPANY',
        'TYPE_DAMAGE',
        'CAUSE_OF_LOSS',
        'SERVICE_CATEGORY',
        'ZONE',
        'CLAIM_STATU',
    ];

    /**
     * Catalogues ADMIN manages and the inspector does not see.
     *
     * @var list<string>
     */
    private const array ADMIN_CATALOG_MODULES = ['CATEGORY_PRODUCT', 'EMAIL_DATA'];

    /**
     * Private document files: ADMIN holds the full set, export included.
     *
     * @var list<string>
     */
    private const array DOCUMENT_MODULES = ['DOCUMENT_TEMPLATE', 'DOCUMENT_TEMPLATE_ALLIANCE', 'DOCUMENT_TEMPLATE_ADJUSTER'];

    /**
     * The estimate files of the public adjusters. An adjuster manages the ones it
     * uploaded and reads the ones shared with it; ASSIGN and MANAGE_ALL are the
     * manager's, so a read or write grant never lifts the owner limit.
     *
     * @var list<string>
     */
    private const array ESX_FILE_MANAGER_ACTIONS = ['ASSIGN', 'MANAGE_ALL'];

    /** @var list<string> */
    private const array ESX_FILE_ADJUSTER_ACTIONS = ['VIEW_ANY', 'VIEW', 'CREATE', 'UPDATE', 'DELETE', 'RESTORE', 'BULK_DELETE', 'BULK_RESTORE', 'EXPORT'];

    /**
     * Tax forms have no bulk, restore or export. Seeing a full taxpayer number,
     * and signing for the company under penalties of perjury, are their own
     * rights, which ADMIN does not get by default.
     *
     * @var list<string>
     */
    private const array TAX_DOCUMENT_ACTIONS = ['VIEW_ANY', 'VIEW', 'CREATE', 'UPDATE', 'DELETE', 'DOWNLOAD', 'VIEW_TAX_ID', 'SIGN'];

    /** @var list<string> */
    private const array CATALOG_MANAGE_ACTIONS = [
        'VIEW_ANY',
        'VIEW',
        'CREATE',
        'UPDATE',
        'DELETE',
        'RESTORE',
        'BULK_DELETE',
        'BULK_RESTORE',
    ];

    /** @var list<string> */
    private const array CATALOG_READ_ACTIONS = ['VIEW_ANY', 'VIEW'];

    /** The person who inspects the property and takes the claim. */
    private const string INSPECTOR_ROLE = 'TECHNICAL_SERVICES';

    /**
     * A claim is its referrer's own. Reaching every claim is the manager's, so a
     * read or write grant never lifts that limit (`Claims\Support\ClaimAccess`).
     *
     * @var list<string>
     */
    private const array CLAIM_MANAGER_ACTIONS = ['MANAGE_ALL'];

    /**
     * Signing off an estimate is apart from writing it.
     *
     * @var list<string>
     */
    private const array ESTIMATE_APPROVER_ACTIONS = ['APPROVE'];

    /**
     * No delete and no export. Without `MANAGE_ALL_CLAIM` the Claims module
     * limits these to the claims referred by the inspector.
     *
     * @var list<string>
     */
    private const array INSPECTOR_CLAIM_ACTIONS = ['VIEW_ANY', 'VIEW', 'CREATE', 'UPDATE'];

    /**
     * Singleton records: provisioned in place, never listed or created anew.
     *
     * @var list<string>
     */
    private const array SINGLETON_MODULES = ['COMPANY_DATA'];

    /**
     * A singleton is read and replaced in place. It has no create, list,
     * delete, restore, bulk or export capability.
     *
     * @var list<string>
     */
    private const array SINGLETON_ACTIONS = ['VIEW', 'UPDATE'];

    /**
     * Full action set granted to standard modules.
     *
     * @var list<string>
     */
    private const array MODULES_ACTIONS = [
        'VIEW_ANY',
        'VIEW',
        'CREATE',
        'UPDATE',
        'DELETE',
        'RESTORE',
        'BULK_DELETE',
        'BULK_RESTORE',
        'EXPORT',
    ];

    /**
     * Operational modules the ADMIN role manages directly.
     *
     * @var list<string>
     */
    private const array ADMIN_MODULES = [
        'APPOINTMENT',
        'CALL_RECORD',
        'INVOICE',
        'PRODUCT',
        'CUSTOMER',
        'PROPERTY',
        'CLAIM',
        'SCOPE_SHEET',
        'LEAD',
        'AVAILABILITY_RULE',
        'AVAILABILITY_EXCEPTION',
        'SOCIAL_MEDIA',
        'CAMPAIGNS',
    ];

    /**
     * Modules owned by LeadAppointment. SUPER_ADMIN, ADMIN and MANAGER receive
     * the full action set; ADMINISTRATIVE and LEAD receive lead read/write only.
     *
     * @var list<string>
     */
    private const array LEAD_APPOINTMENT_MODULES = [
        'LEAD',
        'APPOINTMENT',
        'AVAILABILITY_RULE',
        'AVAILABILITY_EXCEPTION',
    ];

    /**
     * The public contact form inbox. Staff read and triage what visitors sent;
     * there is no create or edit capability. ADMIN holds the same set.
     *
     * @var list<string>
     */
    private const array INBOX_ACTIONS = [
        'VIEW_ANY',
        'VIEW',
        'UPDATE',
        'DELETE',
        'RESTORE',
        'BULK_DELETE',
        'BULK_RESTORE',
    ];

    /**
     * Access-management permissions on the USERS module.
     *
     * @var list<string>
     */
    private const array USER_ACCESS_ACTIONS = ['ASSIGN_ROLES', 'ASSIGN_PERMISSIONS'];

    /**
     * Publishing AI-born social media content is a deliberate action,
     * separate from UPDATE_SOCIAL_MEDIA (editing the draft). Keeping it in
     * its own action prevents an editor from bypassing human confirmation.
     *
     * @var list<string>
     */
    private const array SOCIAL_MEDIA_PUBLISH_ACTIONS = ['PUBLISH'];

    /**
     * Same separation for Campaigns: an editor with UPDATE_CAMPAIGNS may
     * review and rewrite a draft, but moving a campaign live (now or on a
     * schedule) is PUBLISH_CAMPAIGNS only.
     *
     * @var list<string>
     */
    private const array CAMPAIGN_PUBLISH_ACTIONS = ['PUBLISH'];

    /**
     * Expensive asset/video/assembly work is a separate capability. An editor
     * who can rewrite the script should not automatically be able to spend the
     * media budget.
     *
     * @var list<string>
     */
    private const array CAMPAIGN_GENERATE_ACTIONS = ['GENERATE'];

    /**
     * Read-only modules (immutable audit logs).
     *
     * @var list<string>
     */
    private const array READ_ONLY_MODULES = ['ACTIVITY_LOGS'];

    /** @var list<string> */
    private const array READ_ONLY_ACTIONS = ['VIEW_ANY', 'VIEW', 'EXPORT'];

    /**
     * Self-service modules for signed-in users.
     *
     * @var list<string>
     */
    private const array SELF_SERVICE_MODULES = ['AUTH_SESSIONS'];

    /** @var list<string> */
    private const array SELF_SERVICE_ACTIONS = ['VIEW_ANY', 'DELETE', 'BULK_DELETE'];

    /**
     * Roles receiving self-service session management.
     *
     * @var list<string>
     */
    private const array SELF_SERVICE_ROLES = [RoleName::Admin->value, 'MANAGER', 'USER', 'MODERATOR'];

    /**
     * Backups panel actions.
     *
     * @var list<string>
     */
    private const array BACKUP_ACTIONS = ['VIEW_ANY', 'VIEW', 'DOWNLOAD', 'CREATE', 'DELETE', 'RESTORE', 'BULK_DELETE', 'BULK_RESTORE', 'EXPORT'];

    /**
     * System monitoring tools (Horizon, Telescope).
     *
     * @var list<string>
     */
    private const array SYSTEM_MONITORING_MODULES = ['HORIZON', 'TELESCOPE'];

    /** @var list<string> */
    private const array SYSTEM_MONITORING_ACTIONS = ['VIEW'];

    /**
     * Seed foundation roles and permissions (web guard).
     *
     * Grants are **first-install only** for permissions that already existed:
     * re-seeding an existing installation must not silently restore a
     * permission an operator deliberately removed from ADMIN or SUPER_ADMIN,
     * and must not overwrite a role matrix that was edited through the
     * AccessControl UI. Permissions **introduced by this run** (a module added
     * after the install) are granted to SUPER_ADMIN, so the bootstrap account
     * can reach the new surface without a manual matrix edit; new contact
     * inbox permissions also go to ADMIN. Existing grants are never restored.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $isFreshInstall = Permission::query()->doesntExist()
            && Role::query()->doesntExist();

        $this->ensureRoles();
        $newPermissions = $this->ensurePermissions($this->permissionNames());
        $this->pruneObsoleteCompanyDataPermissions();

        if ($isFreshInstall) {
            $this->grantAllToSuperAdmin();
            $this->grantModulesToAdmin();
            $this->grantLeadAppointmentMatrix();
            $this->grantSelfServiceModules();

            foreach ($this->catalogGrants() as $role => $names) {
                $this->grant($role, $names);
            }
        } else {
            $this->grantNewPermissionsToSuperAdmin($newPermissions);
            $this->grant(
                RoleName::Admin->value,
                array_values(array_intersect($newPermissions, $this->inboxPermissionNames())),
            );

            foreach ($this->catalogGrants() as $role => $names) {
                $this->grant($role, array_values(array_intersect($newPermissions, $names)));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * The catalogue permission matrix by role. SUPER_ADMIN is not listed: it
     * holds everything.
     *
     * @return array<string, list<string>>
     */
    public function catalogGrants(): array
    {
        return [
            RoleName::Admin->value => [
                ...$this->matrix(
                    [...self::CATALOG_MODULES, ...self::ADMIN_CATALOG_MODULES],
                    self::CATALOG_MANAGE_ACTIONS,
                ),
                ...$this->matrix(self::DOCUMENT_MODULES, self::MODULES_ACTIONS),
                // PROPERTY replaces the legacy PROPERTIES name, so an existing install has no grant yet.
                ...$this->matrix(['PROPERTY'], self::MODULES_ACTIONS),
                ...$this->matrix(['CLAIM'], self::CLAIM_MANAGER_ACTIONS),
                ...$this->matrix(['ESTIMATE'], [...self::MODULES_ACTIONS, ...self::ESTIMATE_APPROVER_ACTIONS]),
                // Listed here too, so `CatalogRoleGrantsSeeder` reaches an install that already had them.
                ...$this->matrix(['INVOICE'], self::MODULES_ACTIONS),
                ...$this->matrix(['ESX_FILE'], [...self::MODULES_ACTIONS, ...self::ESX_FILE_MANAGER_ACTIONS]),
                ...$this->matrix(['TAX_DOCUMENT'], array_values(array_diff(self::TAX_DOCUMENT_ACTIONS, ['VIEW_TAX_ID', 'SIGN']))),
            ],
            // Signs off other people's estimates: the author never approves their own, so a manager
            // limited to the claims they referred would have nothing to approve. `MANAGE_ALL_CLAIM`
            // widens which claims they reach for every claim-bound right they hold, and today those
            // are the estimate ones only (no claim screen permission is granted here).
            'MANAGER' => [
                ...$this->matrix(['ESTIMATE'], [...self::INSPECTOR_CLAIM_ACTIONS, 'EXPORT', ...self::ESTIMATE_APPROVER_ACTIONS]),
                ...$this->matrix(['CLAIM'], self::CLAIM_MANAGER_ACTIONS),
            ],
            // View and download only; the rows are limited to the adjuster's own.
            RoleName::PublicAdjuster->value => [
                ...$this->matrix(['DOCUMENT_TEMPLATE_ADJUSTER'], self::CATALOG_READ_ACTIONS),
                ...$this->matrix(['ESX_FILE'], self::ESX_FILE_ADJUSTER_ACTIONS),
            ],
            self::INSPECTOR_ROLE => [
                ...$this->matrix(self::CATALOG_MODULES, self::CATALOG_READ_ACTIONS),
                ...$this->matrix(['CLAIM', 'SCOPE_SHEET', 'ESTIMATE'], self::INSPECTOR_CLAIM_ACTIONS),
            ],
        ];
    }

    private function ensureRoles(): void
    {
        foreach (self::ROLES as $role) {
            Role::firstOrCreate(
                ['name' => $role, 'guard_name' => self::GUARD],
            );
        }
    }

    /**
     * All permission names to seed, de-duplicated.
     *
     * @return list<string>
     */
    private function permissionNames(): array
    {
        $names = [
            ...$this->matrix(self::MODULES, self::MODULES_ACTIONS),
            ...$this->matrix(self::SINGLETON_MODULES, self::SINGLETON_ACTIONS),
            ...$this->inboxPermissionNames(),
            ...$this->matrix(['USER'], self::USER_ACCESS_ACTIONS),
            ...$this->matrix(['CLAIM'], self::CLAIM_MANAGER_ACTIONS),
            ...$this->matrix(['ESTIMATE'], self::ESTIMATE_APPROVER_ACTIONS),
            ...$this->matrix(['SOCIAL_MEDIA'], self::SOCIAL_MEDIA_PUBLISH_ACTIONS),
            ...$this->matrix(['CAMPAIGNS'], self::CAMPAIGN_PUBLISH_ACTIONS),
            ...$this->matrix(['CAMPAIGNS'], self::CAMPAIGN_GENERATE_ACTIONS),
            ...$this->matrix(self::READ_ONLY_MODULES, self::READ_ONLY_ACTIONS),
            ...$this->matrix(['BACKUPS'], self::BACKUP_ACTIONS),
            ...$this->matrix(['ESX_FILE'], self::ESX_FILE_MANAGER_ACTIONS),
            ...$this->matrix(['TAX_DOCUMENT'], self::TAX_DOCUMENT_ACTIONS),
            ...$this->matrix(self::SYSTEM_MONITORING_MODULES, self::SYSTEM_MONITORING_ACTIONS),
            ...$this->matrix(self::SELF_SERVICE_MODULES, self::SELF_SERVICE_ACTIONS),
        ];

        return array_values(array_unique($names));
    }

    /** @return list<string> */
    private function inboxPermissionNames(): array
    {
        return $this->matrix(['CONTACT_SUPPORT'], self::INBOX_ACTIONS);
    }

    /**
     * Older runs seeded COMPANY_DATA through the full CRUD matrix. Those
     * capabilities have no route and contradict the singleton contract; remove
     * them so least privilege is real, not only aspirational.
     */
    private function pruneObsoleteCompanyDataPermissions(): void
    {
        Permission::query()
            ->whereIn('name', [
                'VIEW_ANY_COMPANY_DATA',
                'CREATE_COMPANY_DATA',
                'DELETE_COMPANY_DATA',
                'RESTORE_COMPANY_DATA',
                'BULK_DELETE_COMPANY_DATA',
                'BULK_RESTORE_COMPANY_DATA',
                'EXPORT_COMPANY_DATA',
            ])
            ->delete();
    }

    /**
     * Cartesian product of modules × actions → "{ACTION}_{MODULE}".
     *
     * @param list<string> $modules
     * @param list<string> $actions
     * @return list<string>
     */
    private function matrix(array $modules, array $actions): array
    {
        $names = [];

        foreach ($modules as $module) {
            foreach ($actions as $action) {
                $names[] = "{$action}_{$module}";
            }
        }

        return $names;
    }

    /**
     * @param list<string> $names
     * @return list<string> Names created by this run.
     */
    private function ensurePermissions(array $names): array
    {
        $existing = Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $names)
            ->pluck('name')
            ->all();

        $missing = array_values(array_diff($names, $existing));

        /*
         * The catalogue is the system set: re-protect a name that a human may
         * have created through the AccessControl module before it was added to
         * the matrix. One statement, because Spatie flushes its permission
         * cache on every model save.
         */
        Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $names)
            ->where('is_system', false)
            ->update(['is_system' => true]);

        if ($missing !== []) {
            $now = now();

            Permission::query()->insert(array_map(static fn (string $name): array => [
                'name' => $name,
                'guard_name' => self::GUARD,
                'is_system' => true,
                'uuid' => (string) Str::uuid7(),
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing));
        }

        return $missing;
    }

    /**
     * A module added after the install creates permissions that no role holds
     * yet. Grant exactly those to SUPER_ADMIN; existing grants (including any
     * an operator removed) are left untouched.
     *
     * @param list<string> $names
     */
    private function grantNewPermissionsToSuperAdmin(array $names): void
    {
        if ($names === []) {
            return;
        }

        $permissions = Permission::query()
            ->whereIn('name', $names)
            ->where('guard_name', self::GUARD)
            ->get();

        Role::query()
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', self::GUARD)
            ->first()
            ?->givePermissionTo($permissions);
    }

    /**
     * SUPER_ADMIN holds every active permission.
     */
    private function grantAllToSuperAdmin(): void
    {
        $role = Role::query()
            ->with('permissions')
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', self::GUARD)
            ->first();

        $role?->syncPermissions(
            Permission::query()->where('guard_name', self::GUARD)->get(),
        );
    }

    /**
     * ADMIN manages day-to-day operations and CRM modules.
     */
    private function grantModulesToAdmin(): void
    {
        $names = [
            ...$this->matrix(self::ADMIN_MODULES, self::MODULES_ACTIONS),
            ...$this->matrix(['SOCIAL_MEDIA'], self::SOCIAL_MEDIA_PUBLISH_ACTIONS),
            ...$this->matrix(['CAMPAIGNS'], self::CAMPAIGN_PUBLISH_ACTIONS),
            ...$this->matrix(['CAMPAIGNS'], self::CAMPAIGN_GENERATE_ACTIONS),
            ...$this->matrix(['USER'], ['VIEW_ANY', 'VIEW']),
            ...$this->inboxPermissionNames(),
            // Least privilege for the operational panels: ADMIN can inspect and
            // export backup metadata and the audit trail, but cannot download a
            // full database copy, quarantine/restore an archive, or start a dump.
            ...$this->matrix(['BACKUPS'], ['VIEW_ANY', 'VIEW', 'EXPORT']),
            ...$this->matrix(['ACTIVITY_LOGS'], ['VIEW_ANY', 'VIEW', 'EXPORT']),
        ];

        Role::query()
            ->with('permissions')
            ->where('name', RoleName::Admin->value)
            ->where('guard_name', self::GUARD)
            ->first()
            ?->givePermissionTo($names);
    }

    /**
     * LeadAppointment role matrix.
     *
     * All five roles can read, create and update leads. Only SUPER_ADMIN,
     * ADMIN and MANAGER receive delete, restore, bulk and export. ADMIN and
     * MANAGER also receive the full appointment/technician/availability
     * action set; ADMINISTRATIVE and LEAD stay on the lead read/write slice.
     */
    private function grantLeadAppointmentMatrix(): void
    {
        $leadReadWrite = [
            PermissionName::ViewAnyLead->value,
            PermissionName::ViewLead->value,
            PermissionName::CreateLead->value,
            PermissionName::UpdateLead->value,
        ];

        $leadFull = [
            ...$leadReadWrite,
            PermissionName::DeleteLead->value,
            PermissionName::RestoreLead->value,
            PermissionName::BulkDeleteLead->value,
            PermissionName::BulkRestoreLead->value,
            PermissionName::ExportLead->value,
        ];

        $this->grant('ADMINISTRATIVE', $leadReadWrite);
        $this->grant('LEAD', $leadReadWrite);

        $this->grant('MANAGER', [
            ...$this->matrix(self::LEAD_APPOINTMENT_MODULES, self::MODULES_ACTIONS),
            ...$leadFull,
        ]);

        $this->grant(RoleName::Admin->value, $leadFull);
    }

    /**
     * @param list<string> $names
     */
    private function grant(string $roleName, array $names): void
    {
        Role::query()
            ->where('name', $roleName)
            ->where('guard_name', self::GUARD)
            ->first()
            ?->givePermissionTo(array_values(array_unique($names)));
    }

    /**
     * Self-service session management for users.
     */
    private function grantSelfServiceModules(): void
    {
        $names = $this->matrix(self::SELF_SERVICE_MODULES, self::SELF_SERVICE_ACTIONS);

        Role::query()
            ->with('permissions')
            ->whereIn('name', self::SELF_SERVICE_ROLES)
            ->where('guard_name', self::GUARD)
            ->get()
            ->each(static fn (Role $role) => $role->givePermissionTo($names));
    }
}
