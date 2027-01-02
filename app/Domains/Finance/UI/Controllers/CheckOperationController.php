<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Checks\ClearChecksAction;
use App\Domains\Finance\Application\Actions\Checks\CreateCheckAction;
use App\Domains\Finance\Application\Actions\Checks\DeleteCheckAction;
use App\Domains\Finance\Application\Actions\Checks\DepositChecksAction;
use App\Domains\Finance\Application\Actions\Checks\LoseChecksAction;
use App\Domains\Finance\Application\Actions\Checks\ReturnChecksAction;
use App\Domains\Finance\Application\Actions\Checks\ReverseChecksAction;
use App\Domains\Finance\Application\Actions\Checks\TransferChecksAction;
use App\Domains\Finance\Application\Actions\Checks\UpdateCheckAction;
use App\Domains\Finance\Application\Data\Checks\ClearChecksData;
use App\Domains\Finance\Application\Data\Checks\CreateCheckData;
use App\Domains\Finance\Application\Data\Checks\DepositChecksData;
use App\Domains\Finance\Application\Data\Checks\LoseChecksData;
use App\Domains\Finance\Application\Data\Checks\ReturnChecksData;
use App\Domains\Finance\Application\Data\Checks\ReverseChecksData;
use App\Domains\Finance\Application\Data\Checks\TransferChecksData;
use App\Domains\Finance\Application\Data\Checks\UpdateCheckData;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Escritas do Controle de cheques. A autorização mora em cada Action. */
final readonly class CheckOperationController
{
    public function store(Request $request, OrganizationContext $context, CreateCheckAction $create): JsonResponse
    {
        $check = $create->execute(CreateCheckData::fromInput($request->all()), AccessNode::tenant($context->accountId()));
        ApiPage::toast('Cheque cadastrado.');

        return response()->json(['id' => $check->id]);
    }

    public function update(Request $request, OrganizationContext $context, UpdateCheckAction $update, int $id): JsonResponse
    {
        $check = $update->execute(UpdateCheckData::fromInput($request->all()), AccessNode::tenant($context->accountId()), $id);
        ApiPage::toast('Cheque atualizado.');

        return response()->json(['id' => $check->id]);
    }

    public function delete(OrganizationContext $context, DeleteCheckAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);
        ApiPage::toast('Cheque excluído.');

        return response()->json([]);
    }

    public function deposit(Request $request, OrganizationContext $context, DepositChecksAction $deposit): JsonResponse
    {
        $data = DepositChecksData::fromInput($request->all());

        return self::done($deposit->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'depositado');
    }

    public function clear(Request $request, OrganizationContext $context, ClearChecksAction $clear): JsonResponse
    {
        $data = ClearChecksData::fromInput($request->all());

        return self::done($clear->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'compensado');
    }

    public function transfer(Request $request, OrganizationContext $context, TransferChecksAction $transfer): JsonResponse
    {
        $data = TransferChecksData::fromInput($request->all());

        return self::done($transfer->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'transferido');
    }

    public function giveBack(Request $request, OrganizationContext $context, ReturnChecksAction $return): JsonResponse
    {
        $data = ReturnChecksData::fromInput($request->all());

        return self::done($return->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'devolvido');
    }

    public function lose(Request $request, OrganizationContext $context, LoseChecksAction $lose): JsonResponse
    {
        $data = LoseChecksData::fromInput($request->all());

        return self::done($lose->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'marcado como perdido');
    }

    public function reverse(Request $request, OrganizationContext $context, ReverseChecksAction $reverse): JsonResponse
    {
        $data = ReverseChecksData::fromInput($request->all());

        return self::done($reverse->execute($data, AccessNode::tenant($context->accountId()), $request->all()), 'estornado');
    }

    /** @param array<string,mixed> $result */
    private static function done(array $result, string $participle): JsonResponse
    {
        $count = (int) $result['count'];
        $words = explode(' ', $participle, 2);
        ApiPage::toast($count === 1 ? 'Cheque '.$participle.'.'
            : $count.' cheques '.$words[0].'s'.(isset($words[1]) ? ' '.str_replace('perdido', 'perdidos', $words[1]) : '').'.');

        return response()->json($result);
    }
}
