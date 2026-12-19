<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectAdminToNewUi
{
    public const SESSION_KEY = 'prefer_legacy_ui';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        if ($request->boolean('legacy')) {
            $request->session()->put(self::SESSION_KEY, true);

            $query = $request->query();
            unset($query['legacy']);

            $target = $request->url();
            if ($query !== []) {
                $target .= '?'.http_build_query($query);
            }

            return redirect()->to($target);
        }

        if ($request->session()->get(self::SESSION_KEY, false) === true) {
            return $next($request);
        }

        return redirect()->to($request->user() ? '/app' : route('app.login'));
    }
}
