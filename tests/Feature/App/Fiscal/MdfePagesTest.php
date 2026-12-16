<?php

namespace Tests\Feature\App\Fiscal;

use App\Enums\CteDocumentStatusEnum;
use App\Models\MdfeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MdfePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_filament_admin_login(): void
    {
        $this->get(route('app.home'))
            ->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_authenticated_user_can_view_mdfe_index_create_and_show(): void
    {
        $user = User::factory()->create();
        $mdfe = MdfeDocument::factory()->create([
            'status' => CteDocumentStatusEnum::DRAFT,
            'emitter' => 'direct',
        ]);

        $this->actingAs($user)
            ->get(route('app.home'))
            ->assertRedirect(route('app.fiscal.mdfe.index'));

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Index')
                ->has('documents.data', 1)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Form')
                ->has('line_options', 3)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.show', $mdfe))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Show')
                ->where('document.id', $mdfe->id)
            );
    }
}
