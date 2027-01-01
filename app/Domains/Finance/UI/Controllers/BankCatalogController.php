<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Finance\Application\Actions\Banks\SyncBankCatalogAction;
use App\Domains\Finance\Application\Data\Banks\SyncBankCatalogData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\Banks\ListBankCatalogQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Catálogo de bancos no painel da plataforma. Ela só sincroniza: os bancos próprios são de cada conta. */
final readonly class BankCatalogController
{
    public function index(Request $request, ListBankCatalogQuery $list): JsonResponse|View
    {
        Gate::authorize('platform.banks.list');
        $filters = ListCatalogData::fromInput($request->query());
        $date = $list->synchronizedAt();

        return ApiPage::respond([
            'rows' => $list->execute($filters),
            'filters' => $filters->filters(),
            'synchronized_at' => $date === null ? null : Carbon::parse($date)->toIso8601ZuluString(),
            'can_sync' => Gate::allows('platform.banks.sync'),
        ]);
    }

    public function sync(Request $request, SyncBankCatalogAction $sync): JsonResponse
    {
        Gate::authorize('platform.banks.sync');
        $file = $request->file('file');
        $report = $sync->execute(SyncBankCatalogData::fromFile(is_array($file) ? null : $file)->contents);
        ApiPage::toast(array_sum($report) === 0 ? 'A lista já estava atualizada.'
            : "{$report['created']} incluídos, {$report['updated']} atualizados e {$report['missing']} fora da lista.");

        return response()->json([]);
    }
}
