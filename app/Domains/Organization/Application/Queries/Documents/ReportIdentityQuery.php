<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Queries\Documents;

use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Pdf\ReportHeader;
use App\Support\Pdf\ReportIdentity;
use App\Support\TaxDocument;
use Illuminate\Support\Facades\Storage;

/** Cabeçalho de todo PDF da conta: o personalizado ou, sem ele, os dados da empresa principal. */
final readonly class ReportIdentityQuery
{
    public function execute(int $accountId): ReportIdentity
    {
        $settings = DocumentSettings::query()->where('account_id', $accountId)->first();
        $default = $this->standard($accountId);
        $disk = Storage::disk(DocumentSettings::DISK);

        return new ReportIdentity(
            $settings?->header === null ? $default->lines : explode("\n", $settings->header),
            $settings?->logo_path !== null && $disk->exists($settings->logo_path) ? $disk->path($settings->logo_path) : null,
            $default->name,
            $default->document,
            $default->city,
        );
    }

    /** Dados da empresa principal e do estabelecimento dela. Conta sem empresa usa os próprios dados. */
    public function standard(int $accountId): ReportIdentity
    {
        $company = Company::query()->where('account_id', $accountId)->where('is_primary', true)->first();
        $place = $company?->primaryEstablishment()->first();
        if ($company === null) {
            $account = Client::query()->findOrFail($accountId);
            $name = (string) $account->getAttribute('name');
            $number = (string) $account->getAttribute('document');
            $address = $account->details['address'] ?? null;
            $contacts = $account->details['contacts'] ?? null;
        } else {
            $name = $company->name;
            $number = (string) ($place?->getAttribute('tax_document') ?? $company->individual_document ?? $company->tax_root);
            $address = $place?->getAttribute('address');
            $contacts = $place?->getAttribute('contacts');
        }
        $address = is_array($address) ? $address : [];

        return new ReportIdentity(
            ReportHeader::identification($name, $number, $address, is_array($contacts) ? $contacts : []),
            null,
            $name,
            (TaxDocument::cnpj($number) ?? TaxDocument::cpf($number))?->formatted(),
            filled($address['city'] ?? null) ? (string) $address['city'] : null,
        );
    }
}
