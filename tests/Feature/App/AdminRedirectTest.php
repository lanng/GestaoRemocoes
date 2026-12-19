<?php

namespace Tests\Feature\App;

use App\Http\Middleware\RedirectAdminToNewUi;
use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_new_ui(): void
    {
        $this->get('/')
            ->assertRedirect('/app');
    }

    public function test_guest_accessing_admin_is_redirected_to_new_ui_login(): void
    {
        $this->get('/admin')
            ->assertRedirect(route('app.login'));

        $this->get('/admin/login')
            ->assertRedirect(route('app.login'));
    }

    public function test_authenticated_user_accessing_admin_directly_is_redirected_to_new_ui(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect('/app');

        $this->actingAs($user)
            ->get('/admin/registers')
            ->assertRedirect('/app');
    }

    public function test_legacy_query_flag_allows_admin_access_until_returning_to_new_ui(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin?legacy=1')
            ->assertRedirect(url('/admin'))
            ->assertSessionHas(RedirectAdminToNewUi::SESSION_KEY, true);

        $this->actingAs($user)
            ->withoutMiddleware(Authenticate::class)
            ->get('/admin')
            ->assertOk();

        $this->actingAs($user)
            ->get('/app/emissoes/mdfe')
            ->assertOk()
            ->assertSessionMissing(RedirectAdminToNewUi::SESSION_KEY);

        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect('/app');
    }
}
