<?php

declare(strict_types=1);

namespace App\Domains\Organization\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Organization\Application\Actions\Documents\ChangeReportLogoAction;
use App\Domains\Organization\Application\Actions\Documents\UpdateDocumentSettingsAction;
use App\Domains\Organization\Application\Data\Documents\ReportLogoData;
use App\Domains\Organization\Application\Data\Documents\UpdateDocumentSettingsData;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Organization\Domain\ValueObjects\ReceiptText;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Recibos e documentos: cabeçalho e logo de todos os PDFs e o texto do recibo. */
final readonly class DocumentSettingsController
{
    public function show(OrganizationContext $context, ReportIdentityQuery $identity): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.document-settings.view', $node);
        $settings = DocumentSettings::query()->where('account_id', $node->accountId)->first();
        $standard = $identity->standard($node->accountId);

        return ApiPage::respond([
            'header' => $settings?->header, 'default_header' => implode("\n", $standard->lines),
            'receipt_text' => $settings?->receipt_text, 'default_receipt_text' => ReceiptText::DEFAULT,
            'logo' => $settings?->logo_path === null ? null : ['name' => $settings->logo_name, 'version' => md5($settings->logo_path)],
            'can_update' => Gate::allows('account.document-settings.update', $node),
        ]);
    }

    public function update(Request $request, OrganizationContext $context, UpdateDocumentSettingsAction $update): JsonResponse
    {
        $update->execute(UpdateDocumentSettingsData::fromInput($request->all()), AccessNode::tenant($context->accountId()));
        ApiPage::toast('Recibos e documentos atualizados.');

        return response()->json([]);
    }

    public function logo(OrganizationContext $context, ReportIdentityQuery $identity): BinaryFileResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.document-settings.view', $node);

        return response()->file($identity->execute($node->accountId)->logo ?? resource_path('reports/prospera.png'), [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storeLogo(Request $request, OrganizationContext $context, ChangeReportLogoAction $change): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.document-settings.update', $node);
        $file = $request->file('file');
        $change->execute($node, ReportLogoData::fromFile(is_array($file) ? null : $file));
        ApiPage::toast('Logo dos PDFs atualizado.');

        return response()->json([]);
    }

    public function destroyLogo(OrganizationContext $context, ChangeReportLogoAction $change): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), null);
        ApiPage::toast('Os PDFs voltam a usar o logo do Prospera.');

        return response()->json([]);
    }
}
