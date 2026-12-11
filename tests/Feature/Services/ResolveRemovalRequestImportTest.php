<?php

namespace Tests\Feature\Services;

use App\Models\IntegrationInboxItem;
use App\Models\Register;
use App\Models\User;
use App\Services\MicrosoftGraph\RemovalRequests\ResolveRemovalRequestImport;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResolveRemovalRequestImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_applies_selected_fields_and_replaces_the_candidate_pdf(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $register = Register::factory()->create([
            'destination_city' => 'Pirapora',
            'value' => '500.00',
            'pdf_path' => 'current/CartaDeRemoção ABC1D23.pdf',
            'pdf_sha256' => str_repeat('a', 64),
        ]);
        $oldPath = $register->pdf_path;
        $candidatePath = 'candidate/CartaDeRemoção ABC1D23.pdf';
        Storage::disk('s3')->put($oldPath, '%PDF-old');
        Storage::disk('s3')->put($candidatePath, '%PDF-new');
        $item = $this->pendingItem($register, [
            'destination_city' => ['current' => 'Pirapora', 'proposed' => 'Jundiaí'],
            'value' => ['current' => '500.00', 'proposed' => '600.00'],
        ], $candidatePath);

        $result = app(ResolveRemovalRequestImport::class)->apply(
            $item,
            $user,
            ['destination_city'],
            true,
        );

        $register->refresh();
        $this->assertSame('Jundiaí', $register->destination_city);
        $this->assertSame('500.00', $register->value);
        $this->assertSame($candidatePath, $register->pdf_path);
        $this->assertSame('processed', $result->status);
        $this->assertSame($user->id, $result->resolved_by);
        $this->assertNull($result->candidate_pdf_path);
        $this->assertFalse(Storage::disk('s3')->exists($oldPath));
        $this->assertTrue(Storage::disk('s3')->exists($candidatePath));
    }

    public function test_it_can_apply_a_field_without_replacing_the_candidate_pdf(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $register = Register::factory()->create(['destination_city' => 'Pirapora']);
        $candidatePath = 'candidate/CartaDeRemoção ABC1D23.pdf';
        Storage::disk('s3')->put($candidatePath, '%PDF-candidate');
        $item = $this->pendingItem($register, [
            'destination_city' => ['current' => 'Pirapora', 'proposed' => 'Jundiaí'],
        ], $candidatePath);

        $result = app(ResolveRemovalRequestImport::class)->apply(
            $item,
            $user,
            ['destination_city'],
            false,
        );

        $this->assertSame('Jundiaí', $register->refresh()->destination_city);
        $this->assertSame('processed', $result->status);
        $this->assertFalse(Storage::disk('s3')->exists($candidatePath));
    }

    public function test_it_applies_a_withdrawal_deadline_after_the_delivery_deadline(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $register = Register::factory()->create([
            'deadline_withdraw' => '2026-08-26',
            'deadline_delivery' => '2026-09-03',
        ]);
        $candidatePath = 'candidate/CartaDeRemoção ABC1D23.pdf';
        Storage::disk('s3')->put($candidatePath, '%PDF-candidate');
        $item = $this->pendingItem($register, [
            'deadline_withdraw' => ['current' => '2026-08-26', 'proposed' => '2026-09-04'],
        ], $candidatePath);

        $result = app(ResolveRemovalRequestImport::class)->apply(
            $item,
            $user,
            ['deadline_withdraw'],
            false,
        );

        $this->assertSame('2026-09-04', $register->refresh()->deadline_withdraw->toDateString());
        $this->assertSame('2026-09-03', $register->deadline_delivery->toDateString());
        $this->assertSame('processed', $result->status);
    }

    public function test_it_rejects_a_pending_import_and_deletes_its_candidate(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $register = Register::factory()->create();
        $candidatePath = 'candidate/CartaDeRemoção ABC1D23.pdf';
        Storage::disk('s3')->put($candidatePath, '%PDF-candidate');
        $item = $this->pendingItem($register, [], $candidatePath);

        $result = app(ResolveRemovalRequestImport::class)->reject($item, $user, 'Dados incorretos');

        $this->assertSame('rejected', $result->status);
        $this->assertSame('Dados incorretos', $result->failure_reason);
        $this->assertSame($user->id, $result->resolved_by);
        $this->assertFalse(Storage::disk('s3')->exists($candidatePath));
    }

    public function test_it_acknowledges_an_alert_without_changing_the_register(): void
    {
        $user = User::factory()->create();
        $register = Register::factory()->create(['value' => '600.00']);
        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'removal_request',
            'status' => 'alert',
            'register_id' => $register->id,
            'alerts' => ['freight_changed'],
        ]);

        $result = app(ResolveRemovalRequestImport::class)->acknowledge($item, $user);

        $this->assertSame('processed', $result->status);
        $this->assertSame('600.00', $register->refresh()->value);
        $this->assertSame($user->id, $result->resolved_by);
        $this->assertNotNull($result->resolved_at);
    }

    public function test_it_rejects_review_for_non_pending_or_wrong_message_type(): void
    {
        $user = User::factory()->create();
        $register = Register::factory()->create();
        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'checklist',
            'status' => 'pending',
            'register_id' => $register->id,
        ]);

        $this->expectException(DomainException::class);
        app(ResolveRemovalRequestImport::class)->apply($item, $user, [], false);
    }

    public function test_it_does_not_resolve_a_pending_import_without_a_selection(): void
    {
        $user = User::factory()->create();
        $register = Register::factory()->create();
        $item = $this->pendingItem($register, [
            'destination_city' => ['current' => 'Pirapora', 'proposed' => 'Jundiaí'],
        ], 'candidate/CartaDeRemoção ABC1D23.pdf');

        $this->expectException(DomainException::class);
        app(ResolveRemovalRequestImport::class)->apply($item, $user, [], false);
    }

    public function test_it_creates_a_register_from_a_pending_removal_request_with_completed_fields(): void
    {
        $user = User::factory()->create();
        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'removal_request',
            'status' => 'pending',
            'failure_reason' => 'missing_body_fields',
            'extracted_vehicle_id' => '1156340',
            'extracted_vehicle_plate' => 'ABC1D23',
            'extracted_data' => [
                'subject' => ['vehicle_id' => '1156340', 'vehicle_plate' => 'ABC1D23', 'insurance' => 'ALLIANZ SEGUROS'],
                'body' => ['vehicle_id' => '1156340', 'destination_city' => 'Pirapora', 'deadline_withdraw' => '26/08/2026', 'deadline_delivery' => '03/09/2026'],
                'pdf' => ['vehicle_model' => 'FIAT ARGO 1.3', 'vehicle_plate' => 'ABC1D23', 'origin_city' => 'São Paulo', 'origin_phones' => ['11 99999 1111']],
            ],
        ]);

        $prefill = app(ResolveRemovalRequestImport::class)->prefillData($item);
        $this->assertSame('1156340', $prefill['vehicle_id']);
        $this->assertSame('ABC1D23', $prefill['vehicle_plate']);
        $this->assertSame('FIAT ARGO 1.3', $prefill['vehicle_model']);
        $this->assertNull($prefill['value']);

        $result = app(ResolveRemovalRequestImport::class)->createFromPending($item, $user, [
            ...$prefill,
            'value' => '550.00',
        ]);

        $register = Register::query()->sole();
        $this->assertSame('processed', $result->status);
        $this->assertSame($register->id, $result->register_id);
        $this->assertSame($user->id, $result->resolved_by);
        $this->assertNotNull($result->resolved_at);
        $this->assertNotNull($result->acknowledged_at);
        $this->assertSame('550.00', $register->value);
        $this->assertSame('FIAT ARGO 1.3', $register->vehicle_model);
        $this->assertSame('Telefones Origem: 11 99999 1111', $register->notes);
        $this->assertNull($register->fipe_value);
        $this->assertNull($register->payment_code);
    }

    public function test_it_rejects_creating_from_pending_when_vehicle_id_already_exists(): void
    {
        $user = User::factory()->create();
        Register::factory()->create(['company' => 'copart', 'vehicle_id' => '1156340']);
        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'removal_request',
            'status' => 'pending',
            'failure_reason' => 'missing_body_fields',
        ]);

        $this->expectException(DomainException::class);
        app(ResolveRemovalRequestImport::class)->createFromPending($item, $user, [
            'vehicle_id' => '1156340',
            'vehicle_plate' => 'ABC1D23',
            'vehicle_model' => 'FIAT ARGO 1.3',
            'origin_city' => 'São Paulo',
            'destination_city' => 'Pirapora',
            'deadline_withdraw' => '2026-08-26',
            'deadline_delivery' => '2026-09-03',
            'value' => '550.00',
        ]);
    }

    public function test_it_acknowledges_a_pending_removal_request_and_cleans_up_candidate_pdf(): void
    {
        Storage::fake('s3');
        $user = User::factory()->create();
        $candidatePath = 'candidate/CartaDeRemoção ABC1D23.pdf';
        Storage::disk('s3')->put($candidatePath, '%PDF-candidate');
        $item = IntegrationInboxItem::factory()->create([
            'message_type' => 'removal_request',
            'status' => 'pending',
            'failure_reason' => 'missing_body_fields',
            'candidate_pdf_path' => $candidatePath,
            'candidate_pdf_sha256' => str_repeat('b', 64),
        ]);

        $result = app(ResolveRemovalRequestImport::class)->acknowledge($item, $user);

        $this->assertSame('processed', $result->status);
        $this->assertSame($user->id, $result->resolved_by);
        $this->assertSame($user->id, $result->acknowledged_by);
        $this->assertNotNull($result->resolved_at);
        $this->assertNotNull($result->acknowledged_at);
        $this->assertFalse(Storage::disk('s3')->exists($candidatePath));
    }

    /** @param array<string, array{current: mixed, proposed: mixed}> $changes */
    private function pendingItem(Register $register, array $changes, string $candidatePath): IntegrationInboxItem
    {
        return IntegrationInboxItem::factory()->create([
            'message_type' => 'removal_request',
            'status' => 'pending',
            'register_id' => $register->id,
            'proposed_changes' => $changes,
            'candidate_pdf_path' => $candidatePath,
            'candidate_pdf_sha256' => str_repeat('b', 64),
        ]);
    }
}
