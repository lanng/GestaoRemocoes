<?php

namespace App\Filament\Support;

use App\Models\IntegrationInboxItem;
use App\Services\MicrosoftGraph\RemovalRequests\ResolveRemovalRequestImport;
use DomainException;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;

class CompleteRemovalRequestAction
{
    public static function make(): Action
    {
        return Action::make('completeRemovalRequest')
            ->label('Importar / Completar dados')
            ->icon('heroicon-o-document-plus')
            ->color('primary')
            ->visible(fn (IntegrationInboxItem $record): bool => $record->isRemovalRequest()
                && $record->status === 'pending'
                && $record->register_id === null
                && $record->proposed_changes === null)
            ->modalHeading(fn (IntegrationInboxItem $record): string => 'Importar registro - '.($record->extracted_vehicle_id ?? $record->extracted_vehicle_plate ?? "#{$record->id}"))
            ->modalDescription(fn (IntegrationInboxItem $record): string => ($record->failureReasonLabel() ? "Motivo: {$record->failureReasonLabel()}. " : '')
                .'Revise os dados extraídos do e-mail/PDF e complete os campos obrigatórios para criar o registro. Campos opcionais podem ficar em branco para preencher depois.')
            ->modalSubmitActionLabel('Importar registro')
            ->fillForm(fn (IntegrationInboxItem $record): array => app(ResolveRemovalRequestImport::class)->prefillData($record))
            ->form([
                Grid::make(2)->schema([
                    TextInput::make('vehicle_id')
                        ->label('ID do veículo')
                        ->required()
                        ->maxLength(10),
                    TextInput::make('vehicle_plate')
                        ->label('Placa')
                        ->required()
                        ->maxLength(7),
                    TextInput::make('vehicle_model')
                        ->label('Veículo')
                        ->required()
                        ->maxLength(30),
                    TextInput::make('value')
                        ->label('Frete (R$)')
                        ->numeric()
                        ->required(),
                    TextInput::make('origin_city')
                        ->label('Cidade de origem')
                        ->required()
                        ->maxLength(50),
                    TextInput::make('destination_city')
                        ->label('Cidade de destino')
                        ->required()
                        ->maxLength(50),
                    DatePicker::make('deadline_withdraw')
                        ->label('Data limite de retirada')
                        ->required(),
                    DatePicker::make('deadline_delivery')
                        ->label('Data limite de entrega')
                        ->required(),
                    TextInput::make('insurance')
                        ->label('Seguradora')
                        ->nullable(),
                    TextInput::make('fipe_value')
                        ->label('FIPE (R$)')
                        ->numeric()
                        ->nullable(),
                    TextInput::make('payment_code')
                        ->label('Código de pagamento')
                        ->nullable(),
                ]),
                Textarea::make('notes')
                    ->label('Observações')
                    ->maxLength(1500)
                    ->rows(3),
            ])
            ->action(function (IntegrationInboxItem $record, array $data): void {
                try {
                    app(ResolveRemovalRequestImport::class)->createFromPending($record, auth()->user(), $data);

                    Notification::make()
                        ->title('Registro importado com sucesso')
                        ->success()
                        ->send();
                } catch (DomainException $exception) {
                    Notification::make()
                        ->title('Não foi possível importar o registro')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}
