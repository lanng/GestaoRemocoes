<?php

namespace App\Filament\Support;

use App\Models\IntegrationInboxItem;
use App\Services\MicrosoftGraph\AcknowledgeIntegrationAlert;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;

class AcknowledgeChecklistPendencyAction
{
    public static function make(): Action
    {
        return Action::make('acknowledgeChecklistPendency')
            ->label('Reconhecer pendência')
            ->icon('heroicon-o-check')
            ->color('gray')
            ->visible(fn (IntegrationInboxItem $record): bool => $record->message_type === 'checklist'
                && $record->status === 'pending'
                && $record->delivery_alert === null
                && $record->acknowledged_at === null)
            ->requiresConfirmation()
            ->modalHeading('Reconhecer pendência de baixa')
            ->modalDescription('Confirme para registrar ciência e encerrar esta pendência sem alterar nenhum registro.')
            ->action(function (IntegrationInboxItem $record): void {
                app(AcknowledgeIntegrationAlert::class)->handle($record, auth()->user());

                Notification::make()
                    ->title('Pendência reconhecida')
                    ->success()
                    ->send();
            });
    }
}
