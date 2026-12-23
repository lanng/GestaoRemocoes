<?php

namespace App\Filament\Resources\PaymentBatchResource\RelationManagers;

use App\Enums\PaymentBatchStatusEnum;
use App\Filament\Actions\ViewRegisterAction;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\Register;
use App\Services\Payments\AddPaymentBatchItems;
use App\Services\Payments\RemovePaymentBatchItem;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Itens do lote';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('register'))
            ->columns([
                Tables\Columns\TextColumn::make('vehicle_plate')->label('Placa'),
                Tables\Columns\TextColumn::make('amount')->label('Valor')->money('BRL'),
                Tables\Columns\TextColumn::make('cte_number')->label('Número do CT-e')->placeholder('CT-e ausente'),
                Tables\Columns\TextColumn::make('delivery_confirmed_at')->label('Data da entrega')->dateTime('d/m/Y H:i')->timezone('America/Sao_Paulo'),
            ])
            ->defaultPaginationPageOption(25)
            ->headerActions([
                Tables\Actions\Action::make('addItems')
                    ->label('Adicionar placas')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->visible(fn (): bool => $this->getOwnerRecord() instanceof PaymentBatch
                        && $this->getOwnerRecord()->status === PaymentBatchStatusEnum::PENDING)
                    ->modalHeading('Adicionar placas ao lote')
                    ->modalDescription('Apenas registros da Copart já entregues, com CT-e autorizado emitido e fora de outros lotes podem ser adicionados.')
                    ->modalSubmitActionLabel('Adicionar placas')
                    ->form([
                        Select::make('register_ids')
                            ->label('Placas elegíveis')
                            ->multiple()
                            ->searchable()
                            ->required()
                            ->getSearchResultsUsing(fn (string $search): array => app(AddPaymentBatchItems::class)
                                ->eligibleRegistersQuery($search)
                                ->orderByDesc('delivery_confirmed_at')
                                ->orderByDesc('id')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(fn (Register $register): array => [
                                    $register->id => self::registerOptionLabel($register),
                                ])
                                ->all())
                            ->getOptionLabelsUsing(fn (array $values): array => Register::query()
                                ->with('latestAuthorizedCteDocument')
                                ->whereIn('id', $values)
                                ->get()
                                ->mapWithKeys(fn (Register $register): array => [
                                    $register->id => self::registerOptionLabel($register),
                                ])
                                ->all()),
                    ])
                    ->action(function (array $data): void {
                        $batch = $this->getOwnerRecord();

                        if (! $batch instanceof PaymentBatch) {
                            return;
                        }

                        try {
                            app(AddPaymentBatchItems::class)->handle($batch, $data['register_ids'] ?? []);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->title('Não foi possível adicionar as placas')
                                ->body(implode("\n", array_merge(...array_values($exception->errors()))))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Placas adicionadas ao lote.')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                ViewRegisterAction::make(fn (PaymentBatchItem $record): ?\App\Models\Register => $record->register),
                Tables\Actions\Action::make('remove')
                    ->label('Retirar do lote')
                    ->icon('heroicon-o-minus-circle')
                    ->color('warning')
                    ->visible(fn (PaymentBatchItem $record): bool => $record->batch?->status === PaymentBatchStatusEnum::PENDING)
                    ->requiresConfirmation()
                    ->modalHeading('Retirar item do lote')
                    ->modalDescription('O registro continuará entregue e será incluído na próxima geração de pagamentos.')
                    ->action(function (PaymentBatchItem $record): void {
                        app(RemovePaymentBatchItem::class)->handle($record);
                    })
                    ->successNotificationTitle('Item retirado do lote.'),
            ])
            ->bulkActions([]);
    }

    private static function registerOptionLabel(Register $register): string
    {
        $cteNumber = $register->latestAuthorizedCteDocument?->cte_number ?? '—';
        $amount = number_format((float) ($register->value ?? 0), 2, ',', '.');

        return "{$register->vehicle_plate} · CT-e {$cteNumber} · R$ {$amount}";
    }
}
