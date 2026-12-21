<?php

namespace Tests\Feature\App;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CsrfExpirationHandlingTest extends TestCase
{
    public function test_inertia_419_redirects_back_with_friendly_flash_message(): void
    {
        Route::middleware('web')->post('/_test/csrf-419', static function (): never {
            throw new TokenMismatchException('CSRF token mismatch.');
        });

        $this->from('/app/operacional/registros')
            ->withHeader('X-Inertia', 'true')
            ->post('/_test/csrf-419')
            ->assertRedirect('/app/operacional/registros')
            ->assertSessionHas('error', 'Sua sessão expirou. A página foi atualizada — tente novamente.');
    }

    public function test_json_419_returns_friendly_portuguese_message(): void
    {
        Route::middleware('web')->post('/_test/csrf-419-json', static function (): never {
            throw new TokenMismatchException('CSRF token mismatch.');
        });

        $this->postJson('/_test/csrf-419-json')
            ->assertStatus(419)
            ->assertJson([
                'message' => 'Sua sessão expirou. Recarregue a página e tente novamente.',
            ]);
    }
}
