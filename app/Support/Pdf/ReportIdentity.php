<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/** Quem emite o PDF: as linhas ao lado do logotipo e a imagem, já pronta para o motor. Sem imagem, vale a do Prospera. */
final readonly class ReportIdentity
{
    /** @param list<string> $lines */
    public function __construct(
        public array $lines,
        public ?string $logo = null,
        public string $name = '',
        public ?string $document = null,
        public ?string $city = null,
    ) {}
}
