<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Com a chave do financeiro desligada, as telas dele deixam de existir. */
final class EnsureFinanceEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('finance.enabled'), 404);

        return $next($request);
    }
}
