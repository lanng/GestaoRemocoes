<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\RegisterResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_guests_cannot_start_temporary_uploads_from_the_login_page(): void
    {
        Storage::fake('local');
        config()->set('livewire.temporary_file_upload.disk', 'local');

        Livewire::test(Login::class)
            ->call('_startUpload', 'data.email', [
                ['name' => 'document.pdf', 'size' => 1024, 'type' => 'application/pdf'],
            ], false)
            ->assertForbidden();

        $this->assertGuest();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_users_can_still_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secure-test-password')]);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'secure-test-password'])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect(RegisterResource::getUrl());

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_do_not_authenticate_the_user(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secure-test-password')]);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'incorrect-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }
}
