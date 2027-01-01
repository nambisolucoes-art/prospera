<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Support\Pdf\Helvetica;
use App\Support\Pdf\PdfDocument;
use Closure;

/** Escreve um documento de cima para baixo. Ao faltar espaço, abre outra página; sem limite, só mede a altura. */
final class DocumentCanvas
{
    public const LEFT = 20;

    private const LINE = 11;

    /** @param Closure():float|null $break Abre a página seguinte e devolve onde continuar. Nulo não quebra. */
    public function __construct(
        public readonly PdfDocument $pdf,
        public float $top,
        private readonly float $bottom = 0,
        private readonly ?Closure $break = null,
    ) {}

    public function right(): float
    {
        return $this->pdf->width - self::LEFT;
    }

    public function ensure(float $height): bool
    {
        if ($this->break === null || $this->top + $height <= $this->bottom) {
            return false;
        }
        $this->top = ($this->break)();

        return true;
    }

    public function text(float $x, string $text, float $size = 9, bool $bold = false, bool $right = false): void
    {
        $this->pdf->text($x, $this->top, PdfDocument::encode($text), $size, $bold, $right);
    }

    public function paragraph(string $text, float $size = 9, bool $bold = false, bool $centered = false, float $x = self::LEFT, ?float $width = null): void
    {
        $width ??= $this->right() - $x;
        foreach (PdfDocument::wrap(PdfDocument::encode($text), $width, $size, $bold) as $line) {
            $this->ensure($size + 3);
            $left = $centered ? $x + ($width - Helvetica::width($line, $size, $bold)) / 2 : $x;
            $this->pdf->text($left, $this->top, $line, $size, $bold);
            $this->top += $size + 3;
        }
    }

    /**
     * Tabela com o título das colunas repetido em cada página. Linha nunca se divide.
     *
     * @param  list<array{string,float,bool}>  $columns  Título, parte da largura e alinhamento à direita.
     * @param  array<array-key,non-empty-list<string>>  $rows
     * @param  float  $keep  Altura do que vem depois e não pode ficar em outra página longe da última linha.
     */
    public function table(array $columns, array $rows, float $keep = 0): void
    {
        $last = count($rows) - 1;
        $this->ensure(36 + ($last < 1 ? $keep : 0));
        $this->heading($columns);
        $share = $this->right() - self::LEFT;
        foreach (array_values($rows) as $index => $row) {
            $cells = [];
            foreach ($row as $position => $value) {
                $cells[] = PdfDocument::wrap(PdfDocument::encode($value), $columns[$position][1] * $share - 10, 8);
            }
            $height = 4 + max(array_map(count(...), $cells)) * self::LINE;
            if ($this->ensure($height + ($index === $last && $last > 0 ? $keep : 0))) {
                $this->heading($columns);
            }
            if ($index % 2 === 1) {
                $this->pdf->band(self::LEFT, $this->top, $share, $height);
            }
            $x = (float) self::LEFT;
            foreach ($cells as $position => $lines) {
                [, $part, $right] = $columns[$position];
                foreach ($lines as $line => $text) {
                    $this->pdf->text($right ? $x + $part * $share - 3 : $x + 3, $this->top + 10 + $line * self::LINE, $text, 8, false, $right);
                }
                $x += $part * $share;
            }
            $this->top += $height;
        }
        $this->top += 12;
    }

    /** @param list<array{string,float,bool}> $columns */
    private function heading(array $columns): void
    {
        $x = (float) self::LEFT;
        $share = $this->right() - self::LEFT;
        foreach ($columns as [$label, $part, $right]) {
            $this->pdf->text($right ? $x + $part * $share - 3 : $x + 3, $this->top + 10, PdfDocument::encode($label), 8, true, $right);
            $x += $part * $share;
        }
        $this->top += 14;
        $this->pdf->line(self::LEFT, $this->top, $this->right(), $this->top);
    }
}
