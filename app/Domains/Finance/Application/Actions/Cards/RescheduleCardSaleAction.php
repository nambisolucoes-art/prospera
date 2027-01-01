<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Cards\RescheduleCardSaleData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\ValueObjects\CardSchedule;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Ajustar agenda: muda data e valor dos repasses ainda intocados, sem mudar a soma nem gerar movimento. */
final readonly class RescheduleCardSaleAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(RescheduleCardSaleData $data, AccessNode $node, int $saleId): void
    {
        Gate::authorize('account.card-receivables.reschedule', $node);

        AuditLog::transaction(function () use ($data, $node, $saleId): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $sale = DB::table('card_transactions')->where('company_id', $context->companyId)->where('id', $saleId)
                ->lockForUpdate()->first();
            abort_if($sale === null, 404);
            if ((int) $sale->version !== $data->version) {
                throw new ConflictHttpException('A agenda mudou depois que você a abriu. Carregue a versão atual para continuar.');
            }
            if ($sale->reversal_operation_id !== null) {
                throw ValidationException::withMessages(['_form' => 'Esta venda foi estornada.']);
            }

            $saved = DB::table('card_receivables')->where('transaction_id', $saleId)->where('cleared_amount', 0)
                ->where('cancelled_amount', 0)->orderBy('sequence')->lockForUpdate()->get();
            if ($saved->pluck('id')->map(intval(...))->all() !== array_map(intval(...), array_column($data->schedule, 'id'))) {
                throw ValidationException::withMessages(['_form' => 'Os repasses em aberto mudaram depois que você abriu a agenda. Feche e abra de novo para continuar.']);
            }
            $sum = static fn (string $column): Money => Money::sum($saved
                ->map(static fn (\stdClass $row): Money => Money::of($row->{$column}))->all());
            $rows = CardSchedule::edited(
                $data->schedule,
                $sum('gross'),
                CarbonImmutable::parse($sale->sold_on),
                'schedule',
            );
            $fixed = $sum('fixed_fee');
            $fees = CardSchedule::distribute(array_column($rows, 'amount'), $sum('fee')->minus($fixed), $fixed);
            if ($fees === null) {
                throw ValidationException::withMessages([
                    'schedule' => 'A taxa fixa, de '.$fixed->formatted().', não cabe em nenhum repasse.',
                ]);
            }

            $before = $saved->map(static fn (\stdClass $row): array => [
                'sequence' => $row->sequence, 'due_on' => substr((string) $row->due_on, 0, 10), 'gross' => $row->gross,
            ])->all();
            $after = [];
            foreach ($rows as $index => $row) {
                $after[] = [
                    'sequence' => $before[$index]['sequence'], 'due_on' => $row['due_on']->toDateString(),
                    'gross' => $row['amount']->decimal(),
                ];
            }
            if (self::describe($before) === self::describe($after)) {
                throw ValidationException::withMessages(['_form' => 'Nada mudou na agenda.']);
            }
            foreach ($after as $index => $row) {
                DB::table('card_receivables')->where('id', $saved[$index]->id)->update([
                    'due_on' => $row['due_on'], 'gross' => $row['gross'], 'fee' => $fees[$index]['fee']->decimal(),
                    'fixed_fee' => $fees[$index]['fixed']->decimal(),
                ]);
            }
            DB::table('card_receivable_revisions')->insert([
                'transaction_id' => $saleId, 'account_id' => $context->accountId, 'company_id' => $context->companyId,
                'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($after, JSON_THROW_ON_ERROR),
                'reason' => $data->reason, 'user_id' => Auth::id(), 'created_at' => now(),
            ]);
            DB::table('card_transactions')->where('id', $saleId)
                ->update(['version' => $data->version + 1, 'updated_at' => now()]);
            AuditLog::record('card-sale', $saleId, $context->accountId, 'schedule-adjusted', 'Venda no cartão em '.$sale->terminal_name, [
                'schedule' => ['label' => 'Agenda', 'before' => self::describe($before), 'after' => self::describe($after)],
                'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
            ], $context->companyId);
        });
    }

    /**
     * @param  array<int,array{sequence:int,due_on:string,gross:string}>  $rows
     * @return list<string>
     */
    private static function describe(array $rows): array
    {
        return array_values(array_map(static fn (array $row): string => $row['sequence'].': '
            .CarbonImmutable::parse($row['due_on'])->format('d/m/Y').', '.Money::of($row['gross'])->formatted(), $rows));
    }
}
