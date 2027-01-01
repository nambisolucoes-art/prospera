<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\PaymentMethods\AddPaymentMethodSuggestionsAction;
use App\Domains\Finance\Application\Actions\PaymentMethods\ChangePaymentMethodStatusAction;
use App\Domains\Finance\Application\Actions\PaymentMethods\CreatePaymentMethodAction;
use App\Domains\Finance\Application\Actions\PaymentMethods\DeletePaymentMethodAction;
use App\Domains\Finance\Application\Actions\PaymentMethods\UpdatePaymentMethodAction;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Data\PaymentMethods\CreatePaymentMethodData;
use App\Domains\Finance\Application\Data\PaymentMethods\UpdatePaymentMethodData;
use App\Domains\Finance\Application\Queries\PaymentMethods\ListPaymentMethodsQuery;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class PaymentMethodController
{
    public function index(Request $request, OrganizationContext $context, ListPaymentMethodsQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.payment-methods.list', $node);
        $filters = ListCatalogData::fromInput($request->query());
        $option = fn (SettlementBehavior $behavior): array => [
            'value' => $behavior->value, 'label' => $behavior->label(), 'settles' => $behavior->settles(),
        ];

        return ApiPage::respond([
            'rows' => $list->execute($node->accountId, $filters),
            'filters' => $filters->filters(),
            'behaviors' => [
                'receipt' => array_map($option, SettlementBehavior::forReceipt()),
                'payment' => array_map($option, SettlementBehavior::forPayment()),
            ],
            'suggestions' => array_column(CatalogSuggestions::paymentMethods(), 'name'),
            'abilities' => [
                'create' => Gate::allows('account.payment-methods.create', $node),
                'update' => Gate::allows('account.payment-methods.update', $node),
                'activate' => Gate::allows('account.payment-methods.activate', $node),
                'deactivate' => Gate::allows('account.payment-methods.deactivate', $node),
                'delete' => Gate::allows('account.payment-methods.delete', $node),
            ],
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CreatePaymentMethodAction $create): JsonResponse
    {
        $record = $create->execute(
            CreatePaymentMethodData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        ApiPage::toast('Forma cadastrada.');

        return response()->json(['option' => ['value' => (string) $record->id, 'label' => $record->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdatePaymentMethodAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdatePaymentMethodData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        ApiPage::toast('Forma salva.');

        return response()->json([]);
    }

    public function activate(OrganizationContext $context, ChangePaymentMethodStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Forma ativada.');

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangePaymentMethodStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Forma inativada.');

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeletePaymentMethodAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Forma excluída.');

        return response()->json([]);
    }

    public function suggest(
        Request $request,
        OrganizationContext $context,
        AddPaymentMethodSuggestionsAction $add,
    ): JsonResponse {
        $names = $request->validate([
            'names' => ['required', 'array', 'max:20'],
            'names.*' => ['string', 'max:80'],
        ], ['names.required' => 'Marque ao menos uma sugestão.']);
        $added = $add->execute(AccessNode::tenant($context->accountId()), array_values($names['names']));
        ApiPage::toast($added === 1 ? '1 cadastro adicionado.' : $added.' cadastros adicionados.');

        return response()->json([]);
    }
}
