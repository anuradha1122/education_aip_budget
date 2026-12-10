<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EstimateOfficeAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateOfficeAccessTest extends TestCase
{
    use RefreshDatabase;

    private function office(
        string $code,
        string $type,
        bool $active = true
    ): int {
        return DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => $type,
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignedUser(
        string $role,
        ?int $officeId
    ): User {
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'office_id' => $officeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_provincial_admin_can_access_only_active_provincial_offices(): void
    {
        $province = $this->office('PDE', 'provincial');
        $zone = $this->office('ZONE-A', 'zonal');
        $inactiveProvince = $this->office(
            'INACTIVE-PROVINCE',
            'provincial',
            false
        );

        $user = $this->assignedUser('provincial_admin', null);
        $access = app(EstimateOfficeAccess::class);

        $this->assertTrue($access->allows($user, $province));
        $this->assertFalse($access->allows($user, $zone));
        $this->assertFalse($access->allows($user, $inactiveProvince));

        $visibleIds = $access
            ->apply(DB::table('offices as o'), $user, 'o.id')
            ->pluck('o.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$province], $visibleIds);
    }

    public function test_zonal_admin_can_access_only_own_active_office(): void
    {
        $ownOffice = $this->office('ZONE-A', 'zonal');
        $otherOffice = $this->office('ZONE-B', 'zonal');
        $province = $this->office('PDE', 'provincial');

        $user = $this->assignedUser('zonal_admin', $ownOffice);
        $access = app(EstimateOfficeAccess::class);

        $this->assertTrue($access->allows($user, $ownOffice));
        $this->assertFalse($access->allows($user, $otherOffice));
        $this->assertFalse($access->allows($user, $province));

        $visibleIds = $access
            ->apply(DB::table('offices as o'), $user, 'o.id')
            ->pluck('o.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$ownOffice], $visibleIds);
    }

    public function test_system_admin_can_access_all_offices(): void
    {
        $province = $this->office('PDE', 'provincial');
        $zone = $this->office('ZONE-A', 'zonal');

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $access = app(EstimateOfficeAccess::class);

        $this->assertTrue($access->allows($admin, $province));
        $this->assertTrue($access->allows($admin, $zone));

        $visibleIds = $access
            ->apply(DB::table('offices as o'), $admin, 'o.id')
            ->orderBy('o.id')
            ->pluck('o.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertSame([$province, $zone], $visibleIds);
    }

    public function test_regular_user_has_no_estimate_office_access(): void
    {
        $province = $this->office('PDE', 'provincial');
        $user = User::factory()->create();
        $access = app(EstimateOfficeAccess::class);

        $this->assertFalse($access->allows($user, $province));

        $this->assertSame(
            0,
            $access
                ->apply(DB::table('offices as o'), $user, 'o.id')
                ->count()
        );
    }
}