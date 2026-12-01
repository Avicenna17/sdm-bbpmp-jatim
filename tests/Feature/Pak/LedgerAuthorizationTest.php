<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\Authorization\PakLedgerAuthorization as Access;
use App\Models\User;
use Database\Seeders\PakPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerAuthorizationTest extends TestCase
{
    use LedgerFixtures, RefreshDatabase;

    private const READ = ['pak.access', 'pak.case.view', 'pak.ledger.view', 'pak.conversion.view'];

    private const ASSESS = [...self::READ, 'pak.conversion.calculate', 'pak.case.update', 'pak.skp.view', 'pak.employee.view', 'pak.rule-set.view'];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertLedgerTestDatabaseIsDisposable();
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([...self::ASSESS, 'pak.ledger.calculate'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    private function assertDenied(?User $actor, bool $assessment): void
    {
        $this->assertFalse($assessment ? Access::allowsAssessment($actor) : Access::allowsRead($actor));
        try {
            $assessment ? Access::authorizeAssessment($actor) : Access::authorizeRead($actor);
            $this->fail('Direct authorization call must reject missing access.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }

    public static function missingPermissions(): iterable
    {
        foreach ([false, true] as $assessment) {
            foreach ($assessment ? self::ASSESS : self::READ as $permission) {
                yield ($assessment ? 'assessment ' : 'read ').$permission => [$assessment, $permission];
            }
        }
    }

    #[DataProvider('missingPermissions')]
    public function test_every_required_permission_is_enforced_by_direct_calls(bool $assessment, string $missing): void
    {
        $actor = User::factory()->create();
        // Calculate cannot substitute for any read or assessment permission.
        $actor->givePermissionTo([...array_diff($assessment ? self::ASSESS : self::READ, [$missing]), 'pak.ledger.calculate']);
        $this->assertDenied($actor, $assessment);
    }

    public function test_read_bundle_does_not_grant_assessment_and_neither_requires_ledger_calculate(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo(self::READ);
        $this->assertTrue(Access::allowsRead($actor));
        Access::authorizeRead($actor);
        $this->assertDenied($actor, true);

        $actor->givePermissionTo(self::ASSESS);
        $this->assertFalse($actor->hasPermissionTo('pak.ledger.calculate'));
        $this->assertTrue(Access::allowsAssessment($actor));
        Access::authorizeAssessment($actor);
    }

    public function test_null_unsaved_deleted_and_inactive_actors_fail_closed(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo(self::ASSESS);
        $this->assertTrue(Access::allowsAssessment($actor));
        // Keep the caller's active instance stale, as in an already mounted component.
        User::whereKey($actor->id)->update(['is_active' => false]);
        foreach ([false, true] as $assessment) {
            $this->assertDenied(null, $assessment);
            $this->assertDenied(new User, $assessment);
            $this->assertDenied($actor, $assessment);
        }
        $actor->delete();
        $this->assertDenied($actor, false);
        $this->assertDenied($actor, true);
    }

    public static function grantKinds(): array
    {
        return [['direct'], ['role permission'], ['role membership']];
    }

    #[DataProvider('grantKinds')]
    public function test_revocation_is_observed_even_with_preloaded_actor_relations(string $kind): void
    {
        $actor = User::factory()->create();
        $role = Role::findOrCreate('Explicit Ledger Reader', 'web');
        if ($kind === 'direct') {
            $actor->givePermissionTo(self::ASSESS);
        } else {
            $role->givePermissionTo(self::ASSESS);
            $actor->assignRole($role);
        }
        $actor->load(['permissions', 'roles.permissions']);
        $this->assertTrue(Access::allowsAssessment($actor));
        if ($kind === 'direct') {
            $actor->fresh()->revokePermissionTo('pak.ledger.view');
        } elseif ($kind === 'role permission') {
            $role->fresh()->revokePermissionTo('pak.ledger.view');
        } else {
            $actor->fresh()->removeRole($role);
        }
        $this->assertDenied($actor, false);
        $this->assertDenied($actor, true);
    }

    public static function baselineRoles(): array
    {
        return [['Admin PAK'], ['Super Admin'], ['Admin SDM'], ['Internal Viewer'], ['Pegawai']];
    }

    #[DataProvider('baselineRoles')]
    public function test_role_name_alone_never_bypasses_permissions(string $name): void
    {
        $actor = User::factory()->create()->assignRole(Role::findOrCreate($name, 'web'));
        $this->assertDenied($actor, false);
        $this->assertDenied($actor, true);
    }

    public function test_baseline_role_loses_access_when_explicit_ledger_grant_is_revoked(): void
    {
        $this->seed(PakPermissionSeeder::class);
        foreach (['Admin PAK', 'Super Admin'] as $name) {
            $role = Role::findByName($name);
            $actor = User::factory()->create()->assignRole($role);
            $actor->load(['permissions', 'roles.permissions']);
            $this->assertTrue(Access::allowsAssessment($actor));
            $role->revokePermissionTo('pak.ledger.view');
            $this->assertDenied($actor, false);
            $this->assertDenied($actor, true);
        }
    }

    public function test_custom_role_grants_work_and_authorization_does_not_write(): void
    {
        $role = Role::findOrCreate('Custom Ledger Assessor', 'web')->givePermissionTo(self::ASSESS);
        $actor = User::factory()->create()->assignRole($role);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->assertTrue(Access::allowsRead($actor));
            $this->assertTrue(Access::allowsAssessment($actor));
            Access::authorizeRead($actor);
            Access::authorizeAssessment($actor);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(insert|update|delete|replace)\b/i', $query['query']);
        }
    }
}
