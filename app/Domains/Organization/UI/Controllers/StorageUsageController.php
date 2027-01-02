<?php

declare(strict_types=1);

namespace App\Domains\Organization\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Organization\Application\Data\Storage\ListStorageFilesData;
use App\Domains\Organization\Application\Queries\Storage\ListStorageFilesQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Consumo: espaço ocupado pelos arquivos da conta. */
final readonly class StorageUsageController
{
    public function __invoke(Request $request, OrganizationContext $context, ListStorageFilesQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.storage.view', $node);

        $filters = ListStorageFilesData::fromInput($request->query());

        return ApiPage::respond([...$list->execute($node->accountId, $filters), 'filters' => $filters->filters()]);
    }
}
