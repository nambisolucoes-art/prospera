<?php

use App\Http\Middleware\EnforceAccountInspection;
use App\Http\Middleware\EnforceAudit;
use App\Http\Middleware\EnsureFinanceEnabled;
use App\Http\Middleware\EnsureIdentitySessionCurrent;
use App\Http\Middleware\EnsureUserAccessEnabled;
use App\Http\Middleware\JsonNavigation;
use App\Http\Middleware\ResolveAccountContext;
use App\Http\Middleware\ResolveOrganizationContext;
use App\Http\Middleware\SelfServicePermissions;
use App\Http\Middleware\SetReferrerPolicy;
use App\Http\Middleware\ThrottleAccessRecovery;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'account' => ResolveAccountContext::class,
            'organization' => ResolveOrganizationContext::class,
            'finance' => EnsureFinanceEnabled::class,
        ]);

        // Global, para cobrir também as respostas de exceção (redirecionamento de login, 403, 404, 419 e 429).
        $middleware->append(SetReferrerPolicy::class);

        $middleware->web(append: [
            JsonNavigation::class,
            EnforceAccountInspection::class,
            EnsureUserAccessEnabled::class,
            EnsureIdentitySessionCurrent::class,
            EnforceAudit::class,
            SelfServicePermissions::class,
            ThrottleAccessRecovery::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['administrator.password', 'administrator.password_confirmation']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
                || $request->routeIs('account.company.*.find-person'),
        );
        $exceptions->render(fn (AccessDeniedHttpException $exception, Request $request): ?Response => $request->expectsJson() && $exception->getMessage() === 'This action is unauthorized.'
                ? response()->json(['message' => 'Seu cargo não permite esta ação.'], 403) : null);

        // Bloqueio mútuo entre duas gravações: nada foi gravado, e a tela pode reenviar com a mesma chave.
        // Em transação aninhada, o Laravel troca a QueryException por DeadlockException.
        $exceptions->render(fn (PDOException $exception): ?Response => $exception instanceof DeadlockException || in_array(
            (string) ($exception->errorInfo[0] ?? ''),
            ['40001', '40P01'],
            true,
        ) ? response()->json(
            ['message' => 'Outra gravação estava em andamento. Nada foi registrado. Tente salvar de novo.'],
            503,
            ['Retry-After' => '1'],
        ) : null);

        // Endereço com filtro inválido: voltar para ele mesmo nunca terminaria. A aplicação repete o pedido sem o filtro recusado.
        $exceptions->render(fn (ValidationException $exception, Request $request): ?Response => $request->isMethodSafe() && ! $request->expectsJson()
            ? response()->view('app', [], 422, ['Cache-Control' => 'no-store, private']) : null);

        // Limite de requisições: mensagem em português, mantendo o 429 e os cabeçalhos de espera.
        // A abertura direta recebe a aplicação, que repete o pedido em JSON e mostra a mensagem no layout.
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request): ?Response {
            $headers = $exception->getHeaders();

            if ($request->expectsJson()) {
                return response()->json(
                    ['message' => 'Muitas tentativas em pouco tempo. Aguarde um minuto e tente novamente.'],
                    429,
                    $headers,
                );
            }

            if ($request->isMethodSafe()) {
                return response()->view('app', [], 429, $headers);
            }

            return null;
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            // Erros de navegação (404, 403, 419, 500, manutenção) recebem a aplicação, que repete o pedido em JSON
            // e mostra a tela de erro única, no mesmo visual de qualquer outra tela. O 429 já é tratado acima.
            $status = $response->getStatusCode();
            $navigationErrors = [400, 403, 404, 419, 500, 503];

            if (
                $request->isMethodSafe()
                && ! $request->expectsJson()
                && in_array($status, $navigationErrors, true)
                && ($status !== 500 || ! config('app.debug'))
            ) {
                $headers = ['Cache-Control' => 'no-store, private'];

                if ($response->headers->has('Retry-After')) {
                    $headers['Retry-After'] = $response->headers->get('Retry-After');
                }

                return response()->view('app', [], $status, $headers);
            }

            if ($request->routeIs('account.company.*.find-person')) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        });
    })->create();
