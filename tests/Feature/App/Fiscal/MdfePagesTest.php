<?php

namespace Tests\Feature\App\Fiscal;

use App\Enums\CiotLineEnum;
use App\Enums\CteDocumentStatusEnum;
use App\Models\CteDocument;
use App\Models\MdfeDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MdfePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_app_login(): void
    {
        $this->get(route('app.home'))
            ->assertRedirect(route('app.login'));
    }

    public function test_authenticated_user_can_view_mdfe_index_create_and_show(): void
    {
        $user = User::factory()->create();
        $mdfe = MdfeDocument::factory()->create([
            'status' => CteDocumentStatusEnum::AUTHORIZED,
            'emitter' => 'direct',
            'access_key' => str_repeat('3', 44),
            'protocol' => '935260000000001',
            'fiscal_status_code' => '100',
        ]);

        $this->actingAs($user)
            ->get(route('app.home'))
            ->assertRedirect(route('app.operations.registers.index'));

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Index')
                ->has('documents.data', 1)
                ->where('documents.data.0.can_close', true)
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Form')
                ->has('line_options', 3)
                ->has('defaults.today')
                ->has('defaults.tomorrow')
                ->has('defaults.ind_alto_desempenho')
                ->has('defaults.ind_retorno_vazio')
                ->has('defaults.composicao_veicular')
            );

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.show', $mdfe))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Show')
                ->where('document.id', $mdfe->id)
            );
    }

    public function test_prefill_new_ciot_returns_consolidated_form_data_for_selected_ctes(): void
    {
        $user = User::factory()->create();
        $cte = CteDocument::factory()->create([
            'status' => CteDocumentStatusEnum::AUTHORIZED,
            'snapshot' => [
                'line' => CiotLineEnum::TankAlcohol->value,
                'value' => 3536.69,
                'cargo_weight_kg' => 30000,
                'origin' => [
                    'ibge' => '3541406',
                    'xMun' => 'Presidente Prudente',
                    'UF' => 'SP',
                    'cep' => '19010000',
                ],
                'destination' => [
                    'ibge' => '3508504',
                    'xMun' => 'Caçapava',
                    'UF' => 'SP',
                    'cep' => '12280000',
                ],
            ],
        ]);

        $this->actingAs($user)
            ->postJson(route('app.fiscal.mdfe.prefill-ciot'), [
                'cte_document_ids' => [$cte->id],
            ])
            ->assertOk()
            ->assertJsonStructure([
                'ranking',
                'warnings',
                'form' => [
                    'operation_type',
                    'payer_id',
                    'delivery_payer_id',
                    'additional_payers',
                    'origin' => ['cep', 'cidade', 'uf', 'ibge'],
                    'destination' => ['cep', 'cidade', 'uf', 'ibge'],
                    'distance_km',
                    'freight_value',
                    'cargo_weight_kg',
                ],
            ])
            ->assertJsonPath('form.freight_value', '3.536,69');
    }

    public function test_rejected_live_direct_mdfe_can_open_edit_screen_preserving_number(): void
    {
        $user = User::factory()->create();

        $rejectedMdfe = MdfeDocument::factory()->create([
            'status' => CteDocumentStatusEnum::REJECTED,
            'fiscal_status' => \App\Enums\FiscalDocumentStatusEnum::NOT_AUTHORIZED,
            'emitter' => 'direct',
            'execution_mode' => 'live',
            'protocol' => null,
            'authorized_at' => null,
            'issued_at' => null,
            'xml_path' => null,
            'fiscal_status_code' => '686',
            'response_xml' => '<retEnviMDFe><cStat>686</cStat></retEnviMDFe>',
            'mdfe_number' => '42',
            'series' => '1',
            'snapshot' => [
                'line' => CiotLineEnum::VehicleRemoval->value,
                'insurance' => ['endorsements' => ['AVERB-001']],
                'route_ufs' => [],
            ],
        ]);

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.edit', $rejectedMdfe))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Fiscal/Mdfe/Form')
                ->where('editing.id', $rejectedMdfe->id)
                ->where('editing.mdfe_number', '42')
            );

        $authorizedMdfe = MdfeDocument::factory()->create([
            'status' => CteDocumentStatusEnum::AUTHORIZED,
            'emitter' => 'direct',
        ]);

        $this->actingAs($user)
            ->get(route('app.fiscal.mdfe.edit', $authorizedMdfe))
            ->assertRedirect(route('app.fiscal.mdfe.show', $authorizedMdfe));
    }
}
