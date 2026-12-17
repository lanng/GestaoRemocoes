<?php

namespace Tests\Feature\App\System;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuthAndSystemPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_login_and_authenticate_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'operador@example.com',
            'password' => bcrypt('secret123'),
        ]);

        $this->get(route('app.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

        $this->post(route('app.login.store'), [
            'email' => 'operador@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->post(route('app.login.store'), [
            'email' => 'operador@example.com',
            'password' => 'secret123',
        ])->assertRedirect(route('app.operations.registers.index'));

        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)
            ->get(route('app.operations.registers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('alerts.inbox_pending')
                ->has('alerts.inbox_alert')
                ->has('alerts.open_ciots')
                ->has('alerts.open_mdfes')
                ->has('alerts.certificate')
            );

        $this->actingAs($user)
            ->post(route('app.logout'))
            ->assertRedirect(route('app.login'));

        $this->assertGuest();
    }

    public function test_only_configured_system_user_can_access_activity_logs_and_outlook_settings(): void
    {
        config()->set('authuser.user', 'admin@example.com');

        $regularUser = User::factory()->create(['email' => 'operador@example.com']);
        $adminUser = User::factory()->create(['email' => 'admin@example.com']);

        $this->actingAs($regularUser)
            ->get(route('app.system.activity-logs.index'))
            ->assertForbidden();

        $this->actingAs($regularUser)
            ->get(route('app.system.microsoft-graph.index'))
            ->assertForbidden();

        $activity = Activity::query()->create([
            'log_name' => 'RegisterLog',
            'description' => 'O registro foi criado',
            'properties' => ['attributes' => ['vehicle_plate' => 'AAA1B23']],
        ]);

        $this->actingAs($adminUser)
            ->get(route('app.system.activity-logs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/ActivityLogs/Index')
                ->has('activities.data', 1)
            );

        $this->actingAs($adminUser)
            ->get(route('app.system.activity-logs.show', $activity))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/ActivityLogs/Show')
                ->where('activity.id', $activity->id)
            );

        $this->actingAs($adminUser)
            ->get(route('app.system.microsoft-graph.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('System/MicrosoftGraph/Index')
                ->has('connect_url')
            );
    }
}
