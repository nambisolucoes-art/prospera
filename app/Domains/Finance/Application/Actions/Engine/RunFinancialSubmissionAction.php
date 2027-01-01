<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Platform\Domain\Models\Client;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Repetição de envio: a mesma chave com o mesmo conteúdo devolve o resultado já gravado; conteúdo diferente é conflito.
 * Recusa por validação desfaz a transação e não gasta a chave.
 */
final readonly class RunFinancialSubmissionAction
{
    /**
     * @param  array<string,mixed>  $payload
     * @param  Closure(int): array<string,mixed>  $work
     * @return array<string,mixed>
     */
    public function execute(int $accountId, string $key, string $action, array $payload, Closure $work): array
    {
        return AuditLog::transaction(function () use ($accountId, $key, $action, $payload, $work): array {
            Client::query()->sharedLock()->findOrFail($accountId);
            unset($payload['_method'], $payload['_token']);
            $hash = hash('sha256', $action.'|'.json_encode($payload, JSON_THROW_ON_ERROR));
            $inserted = DB::table('financial_submissions')->insertOrIgnore([
                'account_id' => $accountId, 'key' => $key, 'action' => $action, 'request_hash' => $hash,
                'user_id' => Auth::id(), 'created_at' => now(),
            ]);
            $submission = DB::table('financial_submissions')->where('account_id', $accountId)->where('key', $key)
                ->lockForUpdate()->first();

            if ($submission === null || ($inserted === 0 && $submission->request_hash !== $hash)) {
                throw new ConflictHttpException('O envio anterior já foi registrado. Atualize e confira antes de enviar de novo.');
            }
            if ($inserted === 0) {
                return (array) json_decode((string) $submission->result, true);
            }

            $result = $work((int) $submission->id);
            DB::table('financial_submissions')->where('id', $submission->id)
                ->update(['result' => json_encode($result, JSON_THROW_ON_ERROR)]);

            return $result;
        });
    }
}
