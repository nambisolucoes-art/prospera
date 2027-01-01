<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Reports;

use App\Domains\Items\Domain\Enums\AccountNature;
use App\Domains\Items\Domain\Enums\ResultClassification;
use stdClass;

final readonly class FinancialRegistryRow
{
    private function __construct(
        public string $code,
        public string $name,
        public int $level,
        public bool $analytical,
        public bool $active,
        public ?AccountNature $nature,
        public ?ResultClassification $classification,
    ) {}

    public static function fromRecord(stdClass $record): self
    {
        return new self(
            code: (string) $record->code,
            name: (string) $record->name,
            level: (int) $record->level,
            analytical: (bool) $record->analytical,
            active: (bool) $record->active,
            nature: $record->nature === null ? null : AccountNature::from($record->nature),
            classification: $record->result_classification === null
                ? null : ResultClassification::from($record->result_classification),
        );
    }

    public function type(): string
    {
        return $this->analytical ? 'Analítico' : 'Sintético';
    }

    public function situation(): string
    {
        return $this->active ? 'Ativa' : 'Inativa';
    }

    public function natureLabel(): string
    {
        return $this->nature?->label() ?? 'Configuração pendente';
    }
}
