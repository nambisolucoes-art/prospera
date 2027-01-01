<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\FinancialRegistryExistsQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\ValueObjects\FinancialRegistryTemplate;
use Illuminate\Support\Facades\Gate;

final readonly class ApplyFinancialRegistryTemplateAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FinancialRegistryExistsQuery $exists,
        private CreateItemFinancialReferenceAction $create,
    ) {}

    public function execute(AccessNode $node, FinancialReferenceKind $kind): int
    {
        Gate::authorize('account.financial-registry.create', $node);

        return AuditLog::transaction(function () use ($node, $kind): int {
            $this->lockAccount->execute($node->accountId);
            if ($this->exists->execute($node, $kind)) {
                return 0;
            }

            $ids = [];
            $roots = [];
            foreach (FinancialRegistryTemplate::entries($kind) as $key => $fields) {
                $code = (string) $key;
                $separator = strrpos($code, '.');
                $data = CreateItemFinancialReferenceData::fromInput([
                    ...$fields, 'code' => $code,
                    'parent_id' => $separator === false ? null : $ids[substr($code, 0, $separator)],
                ]);
                $reference = $this->create->execute($data, $node, $kind);
                $ids[$code] = $reference->id;
                $purpose = $kind === FinancialReferenceKind::Plan
                    ? (FinancialRegistryTemplate::PURPOSES[$code] ?? null) : null;
                if ($purpose !== null) {
                    $reference->assignPurpose($purpose);
                    $reference->saveOrFail();
                }
                if ($kind === FinancialReferenceKind::Plan && $separator === false) {
                    $roots[] = $reference;
                }
            }

            foreach ($roots as $root) {
                $root->protectTemplateRoot();
                $root->saveOrFail();
            }

            return count($ids);
        });
    }
}
