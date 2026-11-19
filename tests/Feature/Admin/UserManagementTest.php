<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Officer',
            'username' => '10234',
            'email' => 'newofficer@example.com',
            'is_active' => '1',
            'roles' => [Role::findByName('it-officer')->id],
        ], $overrides);
    }

    public function test_users_index_only_lists_users_in_the_actors_units(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $this->makeUser('it-officer', [$unitA], attributes: ['name' => 'Visible Colleague']);
        $this->makeUser('it-officer', [$unitB], attributes: ['name' => 'Hidden Stranger']);
        $this->makeUser('super-admin', attributes: ['name' => 'Hidden Super Admin']);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Visible Colleague')
            ->assertDontSee('Hidden Stranger')
            ->assertDontSee('Hidden Super Admin');
    }

    public function test_viewing_a_user_from_another_unit_is_forbidden(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $stranger = $this->makeUser('it-officer', [$unitB]);

        $this->actingAs($admin)->get(route('admin.users.show', $stranger))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.edit', $stranger))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.users.reset-password', $stranger))->assertForbidden();
    }

    public function test_username_must_be_a_numeric_staff_id(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['username' => 'jdoe']))
            ->assertSessionHasErrors('username');
        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['password' => 'abc', 'password_confirmation' => 'abc']))
            ->assertSessionHasErrors('password');
    }

    public function test_unit_admin_creates_user_in_own_unit_with_one_time_temporary_password(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['units' => [$unitA->id]]));

        $user = User::where('username', '10234')->firstOrFail();
        $response->assertRedirect(route('admin.users.show', $user))->assertSessionHas('temporary_password');
        $this->assertSame(6, strlen(session('temporary_password')));
        $this->assertTrue($user->hasRole('it-officer'));
        $this->assertTrue($user->must_change_password);
        $this->assertSame([$unitA->id], $user->units->pluck('id')->all());
        $this->assertDatabaseHas('user_unit_access', ['user_id' => $user->id, 'unit_id' => $unitA->id, 'granted_by' => $admin->id]);
        $this->assertTrue(Activity::where('event', 'user_created')->where('subject_id', $user->id)->exists());
    }

    public function test_unit_admin_cannot_assign_a_role_at_or_above_their_level(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        foreach (['organization-admin', 'unit-admin', 'super-admin'] as $role) {
            $this->actingAs($admin)->post(route('admin.users.store'), $this->payload([
                'units' => [$unitA->id],
                'roles' => [Role::findByName($role)->id],
            ]))->assertSessionHasErrors('roles');
        }

        $this->assertDatabaseMissing('users', ['username' => '10234']);
    }

    public function test_unit_admin_cannot_grant_access_to_another_unit_or_an_organization(): void
    {
        [$org, $unitA, $unitB] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['units' => [$unitA->id, $unitB->id]]))
            ->assertSessionHasErrors('units');

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['units' => [$unitA->id], 'organizations' => [$org->id]]))
            ->assertSessionHasErrors('organizations');

        $this->assertDatabaseMissing('users', ['username' => '10234']);
    }

    public function test_non_super_admin_must_grant_at_least_one_unit_in_scope(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload())->assertSessionHasErrors('units');
    }

    public function test_user_cannot_edit_themselves_or_a_peer_of_the_same_level(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $peer = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.edit', $peer))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.users.update', $peer), $this->payload(['units' => [$unitA->id]]))->assertForbidden();
    }

    public function test_update_preserves_access_the_actor_cannot_see(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $officer = $this->makeUser('it-officer', [$unitA, $unitB]);

        $this->actingAs($admin)->put(route('admin.users.update', $officer), [
            'name' => 'Renamed', 'username' => $officer->username, 'email' => $officer->email,
            'is_active' => '1', 'roles' => [Role::findByName('it-officer')->id],
            'units' => [], // admin removes unit A; unit B is outside their scope and must stay
        ])->assertSessionHasErrors('units'); // removing the last in-scope unit would orphan the user from the admin

        $this->actingAs($admin)->put(route('admin.users.update', $officer), [
            'name' => 'Renamed', 'username' => $officer->username, 'email' => $officer->email,
            'is_active' => '1', 'roles' => [Role::findByName('it-officer')->id], 'units' => [$unitA->id],
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing([$unitA->id, $unitB->id], $officer->fresh()->units->pluck('id')->all());
    }

    public function test_deactivating_a_user_signs_them_out_everywhere(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $officer = $this->makeUser('it-officer', [$unitA]);
        DB::table('sessions')->insert(['id' => 'sess1', 'user_id' => $officer->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)->patch(route('admin.users.status', $officer))->assertRedirect();

        $this->assertFalse($officer->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['user_id' => $officer->id]);
    }

    public function test_password_reset_forces_change_and_shows_password_once(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);
        $officer = $this->makeUser('it-officer', [$unitA]);

        $this->actingAs($admin)->post(route('admin.users.reset-password', $officer))
            ->assertSessionHas('temporary_password');

        $this->assertTrue($officer->fresh()->must_change_password);
    }

    public function test_users_without_user_permission_are_forbidden(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('employee', [$unitA]))->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->makeUser('it-officer', [$unitA]))->get(route('admin.users.create'))->assertForbidden();
    }

    public function test_mass_assignment_of_protected_columns_is_ignored(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload([
            'units' => [$unitA->id],
            'must_change_password' => '0',
            'remember_token' => 'injected',
        ]));

        $user = User::where('username', '10234')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertNotSame('injected', $user->remember_token);
    }

    public function test_super_admin_can_manage_all_pages(): void
    {
        $admin = $this->makeUser('super-admin');
        [, $unit] = $this->orgWithTwoUnits();
        $officer = $this->makeUser('it-officer', [$unit]);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.show', $officer))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.edit', $officer))->assertOk();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.activity-logs.index'))->assertOk();
    }
}
