<?php

namespace Tests\Feature\Pak;

use App\Models\User;
use Database\Seeders\PakPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerPermissionBaselineTest extends TestCase
{
    use LedgerFixtures, RefreshDatabase;

    private const LEDGER = ['pak.ledger.view', 'pak.ledger.calculate'];

    private const PHASE_TWO = ['pak.skp.view', 'pak.skp.manage', 'pak.skp.provisional', 'pak.conversion.view', 'pak.conversion.calculate'];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertLedgerTestDatabaseIsDisposable();
    }

    public function test_only_frozen_ledger_permissions_and_baseline_grants_are_registered(): void
    {
        foreach (['Admin SDM', 'Internal Viewer', 'Pegawai', 'Custom Role'] as $name) {
            Role::findOrCreate($name, 'web');
        }
        $this->seed(PakPermissionSeeder::class);
        $this->assertSame(['pak.ledger.calculate', 'pak.ledger.view'], Permission::where('name', 'like', 'pak.ledger.%')->orderBy('name')->pluck('name')->all());
        $this->assertSame(self::PHASE_TWO, PakPermissionSeeder::PHASE_TWO_PERMISSIONS);
        foreach (self::LEDGER as $name) {
            $this->assertSame(1, Permission::where('name', $name)->where('guard_name', 'web')->count());
        }
        foreach (['Admin PAK', 'Super Admin'] as $name) {
            foreach ([...self::LEDGER, ...self::PHASE_TWO] as $permission) {
                $this->assertTrue(Role::findByName($name)->hasPermissionTo($permission));
            }
        }
        foreach (['Admin SDM', 'Internal Viewer', 'Pegawai', 'Custom Role'] as $name) {
            foreach ([...self::LEDGER, ...self::PHASE_TWO] as $permission) {
                $this->assertFalse(Role::findByName($name)->hasPermissionTo($permission));
            }
        }
    }

    public function test_existing_roles_direct_user_grants_and_phase_two_assignments_are_preserved(): void
    {
        foreach (['custom.report', 'pak.custom.report', 'pak.access', ...self::LEDGER, ...self::PHASE_TWO] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (['Admin PAK', 'Super Admin', 'Admin SDM', 'Internal Viewer', 'Pegawai', 'Custom Role'] as $name) {
            Role::findOrCreate($name, 'web')->givePermissionTo(['custom.report', 'pak.custom.report']);
        }
        // Explicit non-baseline assignments must survive; they are not automatic grants.
        Role::findByName('Admin SDM')->givePermissionTo(['pak.ledger.view', 'pak.skp.view']);
        Role::findByName('Custom Role')->givePermissionTo(['pak.access', ...self::LEDGER]);
        $actor = User::factory()->create(['is_active' => false])->assignRole('Custom Role');
        $actor->givePermissionTo(['custom.report', 'pak.ledger.calculate', 'pak.conversion.view']);
        $actorBefore = $this->persistedLedgerTestSnapshot($actor);
        $memberships = DB::table('model_has_roles')->orderBy('role_id')->orderBy('model_type')->orderBy('model_id')->get()->toArray();
        $direct = DB::table('model_has_permissions')->orderBy('permission_id')->orderBy('model_type')->orderBy('model_id')->get()->toArray();
        $roleGrants = DB::table('role_has_permissions')->get();

        $this->seed(PakPermissionSeeder::class);
        foreach ($roleGrants as $grant) {
            $this->assertDatabaseHas('role_has_permissions', (array) $grant);
        }
        $this->assertSame($actorBefore, $this->persistedLedgerTestSnapshot($actor));
        $this->assertEquals($memberships, DB::table('model_has_roles')->orderBy('role_id')->orderBy('model_type')->orderBy('model_id')->get()->toArray());
        $this->assertEquals($direct, DB::table('model_has_permissions')->orderBy('permission_id')->orderBy('model_type')->orderBy('model_id')->get()->toArray());
        foreach (['Admin PAK', 'Super Admin'] as $name) {
            foreach ([...self::LEDGER, ...self::PHASE_TWO] as $permission) {
                $this->assertTrue(Role::findByName($name)->hasPermissionTo($permission));
            }
        }
        // Existing Admin PAK foundation grants are not silently reset by this addition.
        $this->assertFalse(Role::findByName('Admin PAK')->hasPermissionTo('pak.access'));
        $this->assertTrue(Role::findByName('Admin SDM')->hasPermissionTo('pak.ledger.view'));
        $this->assertFalse(Role::findByName('Admin SDM')->hasPermissionTo('pak.ledger.calculate'));
    }

    public function test_rerun_is_additive_and_restores_only_approved_ledger_baseline_assignments(): void
    {
        $this->seed(PakPermissionSeeder::class);
        $permissionCount = Permission::count();
        $roleCount = Role::count();
        $grantCount = DB::table('role_has_permissions')->count();
        $this->seed(PakPermissionSeeder::class);
        $this->assertSame($permissionCount, Permission::count());
        $this->assertSame($roleCount, Role::count());
        $this->assertSame($grantCount, DB::table('role_has_permissions')->count());

        foreach (['Admin PAK', 'Super Admin'] as $name) {
            Role::findByName($name)->revokePermissionTo(self::LEDGER);
        }
        $this->assertSame($grantCount - 4, DB::table('role_has_permissions')->count());
        $this->seed(PakPermissionSeeder::class);
        $this->assertSame($permissionCount, Permission::count());
        $this->assertSame($roleCount, Role::count());
        $this->assertSame($grantCount, DB::table('role_has_permissions')->count());
        foreach (['Admin PAK', 'Super Admin'] as $name) {
            foreach (self::LEDGER as $permission) {
                $this->assertTrue(Role::findByName($name)->hasPermissionTo($permission));
            }
        }
        $this->assertDatabaseCount('pak_ledger_revisions', 0);
        $this->assertDatabaseCount('pak_credit_entries', 0);
        $this->assertDatabaseCount('pak_events', 0);
    }
}
