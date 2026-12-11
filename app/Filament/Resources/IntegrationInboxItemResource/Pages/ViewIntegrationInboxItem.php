<?php

namespace App\Filament\Resources\IntegrationInboxItemResource\Pages;

use App\Filament\Resources\IntegrationInboxItemResource;
use App\Models\IntegrationInboxItem;
use App\Services\MicrosoftGraph\AcknowledgeIntegrationAlert;
use App\Services\MicrosoftGraph\RemovalRequests\ResolveRemovalRequestImport;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewIntegrationInboxItem extends ViewRecord
{
    protected static string $resource = IntegrationInboxItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('completeRemovalRequest')
                ->label('Importar / Completar dados')
                ->icon('heroicon-o-document-plus')
                ->color('primary')
                ->visible(fn (): bool => $this->record instanceof IntegrationInboxItem
                    && $this->record->isRemovalRequest()
                    && $this->record->status === 'pending'
                    && $this->record->register_id === null
                    && $this->record->proposed_changes === null)
                ->modalHeading(fn (): string => 'Importar registro - '.($this->record->extracted_vehicle_id ?? $this->record->extracted_vehicle_plate ?? "#{$this->record->id}"))
                ->modalDescription(fn (): string => ($this->record->failureReasonLabel() ? "Motivo: {$this->record->failureReasonLabel()}. " : '')
                    .'Revise os dados extraídos do e-mail/PDF e complete os campos obrigatórios para criar o registro.')
                ->modalSubmitActionLabel('Importar registro')
                ->fillForm(fn (): array => app(ResolveRemovalRequestImport::class)->prefillData($this->record))
                ->form([
                    Grid::make(2)->schema([
                        TextInput::make('vehicle_id')->label('ID do veículo')->required()->maxLength(10),
                        TextInput::make('vehicle_plate')->label('Placa')->required()->maxLength(7),
                        TextInput::make('vehicle_model')->label('Veículo')->required()->maxLength(30),
                        TextInput::make('value')->label('Frete (R$)')->numeric()->required(),
                        TextInput::make('origin_city')->label('Cidade de origem')->required()->maxLength(50),
                        TextInput::make('destination_city')->label('Cidade de destino')->required()->maxLength(50),
                        DatePicker::make('deadline_withdraw')->label('Data limite de retirada')->required(),
                        DatePicker::make('deadline_delivery')->label('Data limite de entrega')->required(),
                        TextInput::make('insurance')->label('Seguradora')->nullable(),
                        TextInput::make('fipe_value')->label('FIPE (R$)')->numeric()->nullable(),
                        TextInput::make('payment_code')->label('Código de pagamento')->nullable(),
                    ]),
                    Textarea::make('notes')->label('Observações')->maxLength(1500)->rows(3),
                ])
                ->action(function (array $data): void {
                    try {
                        app(ResolveRemovalRequestImport::class)->createFromPending($this->record, auth()->user(), $data);
                        $this->record->refresh();

                        Notification::make()->title('Registro importado com sucesso')->success()->send();
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->title('Não foi possível importar o registro')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('acknowledgeChecklistPendency')
                ->label('Reconhecer pendência')
                ->icon('heroicon-o-check')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof IntegrationInboxItem
                    && $this->record->message_type === 'checklist'
                    && $this->record->acknowledged_at === null
                    && ($this->record->status === 'pending' || $this->record->delivery_alert !== null))
                ->requiresConfirmation()
                ->modalHeading('Reconhecer pendência de baixa')
                ->modalDescription('Confirme para registrar ciência e encerrar esta pendência.')
                ->action(function (): void {
                    app(AcknowledgeIntegrationAlert::class)->handle($this->record, auth()->user());
                    $this->record->refresh();

                    Notification::make()->title('Pendência reconhecida')->success()->send();
                }),
            Action::make('acknowledgeRemovalAlert')
                ->label('Reconhecer')
                ->icon('heroicon-o-check')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof IntegrationInboxItem
                    && $this->record->isRemovalRequest()
                    && $this->record->requiresAttention())
                ->requiresConfirmation()
                ->modalHeading('Reconhecer pendência de importação')
                ->modalDescription('Confirme para registrar ciência e encerrar esta pendência.')
                ->action(function (): void {
                    app(ResolveRemovalRequestImport::class)->acknowledge($this->record, auth()->user());
                    $this->record->refresh();

                    Notification::make()->title('Pendência reconhecida')->success()->send();
                }),
        ];
    }
}
