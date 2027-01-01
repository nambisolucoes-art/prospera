<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\AccountTypes\AddFinancialAccountTypeSuggestionsAction;
use App\Domains\Finance\Application\Actions\AccountTypes\ChangeFinancialAccountTypeStatusAction;
use App\Domains\Finance\Application\Actions\AccountTypes\CreateFinancialAccountTypeAction;
use App\Domains\Finance\Application\Actions\AccountTypes\DeleteFinancialAccountTypeAction;
use App\Domains\Finance\Application\Actions\AccountTypes\UpdateFinancialAccountTypeAction;
use App\Domains\Finance\Application\Data\AccountTypes\CreateFinancialAccountTypeData;
use App\Domains\Finance\Application\Data\AccountTypes\UpdateFinancialAccountTypeData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\AccountTypes\ListFinancialAccountTypesQuery;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialAccountTypeController
{
    public function index(Request $request, OrganizationContext $context, ListFinancialAccountTypesQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-account-types.list', $node);
        $filters = ListCatalogData::fromInput($request->query());

        return ApiPage::respond([
            'rows' => $list->execute($node->accountId, $filters),
            'filters' => $filters->filters(),
            'natures' => array_map(
                fn (FinancialAccountNature $nature): array => ['value' => $nature->value, 'label' => $nature->label()],
                FinancialAccountNature::selectable(),
            ),
            'suggestions' => array_column(CatalogSuggestions::accountTypes(), 'name'),
            'abilities' => [
                'create' => Gate::allows('account.financial-account-types.create', $node),
                'update' => Gate::allows('account.financial-account-types.update', $node),
                'activate' => Gate::allows('account.financial-account-types.activate', $node),
                'deactivate' => Gate::allows('account.financial-account-types.deactivate', $node),
                'delete' => Gate::allows('account.financial-account-types.delete', $node),
            ],
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CreateFinancialAccountTypeAction $create): JsonResponse
    {
        $record = $create->execute(
            CreateFinancialAccountTypeData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        ApiPage::toast('Tipo de conta cadastrado.');

        return response()->json(['option' => ['value' => (string) $record->id, 'label' => $record->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateFinancialAccountTypeAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdateFinancialAccountTypeData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        ApiPage::toast('Tipo de conta salvo.');

        return response()->json([]);
    }

    public function activate(OrganizationContext $context, ChangeFinancialAccountTypeStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Tipo de conta ativado.');

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeFinancialAccountTypeStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Tipo de conta inativado.');

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeleteFinancialAccountTypeAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Tipo de conta excluído.');

        return response()->json([]);
    }

    public function suggest(
        Request $request,
        OrganizationContext $context,
        AddFinancialAccountTypeSuggestionsAction $add,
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
