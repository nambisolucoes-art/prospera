<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\CardBrands\AddCardBrandSuggestionsAction;
use App\Domains\Finance\Application\Actions\CardBrands\ChangeCardBrandStatusAction;
use App\Domains\Finance\Application\Actions\CardBrands\CreateCardBrandAction;
use App\Domains\Finance\Application\Actions\CardBrands\UpdateCardBrandAction;
use App\Domains\Finance\Application\Data\CardBrands\CreateCardBrandData;
use App\Domains\Finance\Application\Data\CardBrands\UpdateCardBrandData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\CardBrands\ListCardBrandsQuery;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class CardBrandController
{
    public function index(Request $request, OrganizationContext $context, ListCardBrandsQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-brands.list', $node);
        $filters = ListCatalogData::fromInput($request->query());

        return ApiPage::respond([
            'rows' => $list->execute($node->accountId, $filters),
            'filters' => $filters->filters(),
            'suggestions' => CatalogSuggestions::cardBrands(),
            'abilities' => [
                'create' => Gate::allows('account.card-brands.create', $node),
                'update' => Gate::allows('account.card-brands.update', $node),
                'activate' => Gate::allows('account.card-brands.activate', $node),
                'deactivate' => Gate::allows('account.card-brands.deactivate', $node),
                'delete' => false,
            ],
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CreateCardBrandAction $create): JsonResponse
    {
        $record = $create->execute(
            CreateCardBrandData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        ApiPage::toast('Bandeira cadastrada.');

        return response()->json(['option' => ['value' => (string) $record->id, 'label' => $record->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateCardBrandAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdateCardBrandData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        ApiPage::toast('Bandeira salva.');

        return response()->json([]);
    }

    public function activate(OrganizationContext $context, ChangeCardBrandStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Bandeira ativada.');

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeCardBrandStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Bandeira inativada.');

        return response()->json([]);
    }

    public function suggest(
        Request $request,
        OrganizationContext $context,
        AddCardBrandSuggestionsAction $add,
    ): JsonResponse {
        $names = $request->validate([
            'names' => ['required', 'array', 'max:20'],
            'names.*' => ['string', 'max:80'],
        ], ['names.required' => 'Marque ao menos uma sugestão.']);
        $added = $add->execute(AccessNode::tenant($context->accountId()), array_values($names['names']));
        ApiPage::toast($added === 1 ? '1 bandeira adicionada.' : $added.' bandeiras adicionadas.');

        return response()->json([]);
    }
}
