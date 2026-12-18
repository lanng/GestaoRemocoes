<?php

namespace App\Http\Controllers\App\System;

use App\Http\Controllers\Controller;
use App\Models\MicrosoftGraphConnection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MicrosoftGraphSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->user()?->email !== config('authuser.user')) {
            abort(403, 'Acesso restrito ao administrador do sistema.');
        }

        $connection = MicrosoftGraphConnection::query()->first();

        return Inertia::render('System/MicrosoftGraph/Index', [
            'connection' => $connection ? [
                'is_active' => (bool) $connection->is_active,
                'account_email' => $connection->account_email,
                'last_synced_at' => $connection->last_synced_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'last_error' => $connection->last_error,
            ] : null,
            'connect_url' => url('/microsoft/graph/connect'),
        ]);
    }
}
