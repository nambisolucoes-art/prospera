<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class JsonNavigation
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->expectsJson()) {
            if (str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        }

        if ($response instanceof RedirectResponse) {
            return $this->redirect($response->getTargetUrl());
        }

        if ($request->routeIs('security.edit') && $response->getStatusCode() === 423) {
            $request->session()->put('url.intended', $request->fullUrl());

            return $this->redirect(route('password.confirm'));
        }

        if ($request->isMethodSafe() || ! $response->isSuccessful()) {
            return $response;
        }

        $status = match ($request->route()?->getName()) {
            'password.email' => 'password-reset-link-sent',
            'verification.send' => 'verification-link-sent',
            'password.update' => 'Senha redefinida.',
            default => null,
        };
        if ($status !== null) {
            $request->session()->flash('status', $status);
        }

        $needsTwoFactor = $response instanceof JsonResponse
            && data_get($response->getData(true), 'two_factor') === true;
        $redirect = match ($request->route()?->getName()) {
            'login.store' => $needsTwoFactor
                ? route('two-factor.login') : $request->session()->pull('url.intended', route('dashboard')),
            'two-factor.login.store' => $request->session()->pull('url.intended', route('dashboard')),
            'password.confirm.store' => $request->session()->pull('url.intended', route('security.edit')),
            'password.update', 'logout' => route('login'),
            default => null,
        };

        return $redirect ? $this->redirect($redirect) : $this->confirm($request, $response);
    }

    // Sem troca de página, a confirmação vai na resposta da gravação. Na sessão, outra consulta poderia repeti-la ou apagá-la.
    private function confirm(Request $request, Response $response): Response
    {
        // Só a confirmação criada nesta gravação. A de uma gravação anterior continua esperando a página.
        if (! $response instanceof JsonResponse || ! $request->hasSession()
            || ! in_array('toast', (array) $request->session()->get('_flash.new'), true)) {
            return $response;
        }

        $data = $response->getData(true);
        if (! is_array($data) || isset($data['redirect']) || isset($data['toast'])) {
            return $response;
        }

        $toast = $request->session()->pull('toast');

        return $toast === null ? $response : $response->setData([...$data, 'toast' => $toast]);
    }

    private function redirect(string $location): JsonResponse
    {
        return response()->json(['redirect' => $location], headers: ['Cache-Control' => 'private, no-store']);
    }
}
