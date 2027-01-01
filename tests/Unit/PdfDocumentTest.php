<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Pdf\Helvetica;
use App\Support\Pdf\PdfDocument;
use PHPUnit\Framework\TestCase;

final class PdfDocumentTest extends TestCase
{
    public function test_offsets_pages_and_escaped_text_form_a_valid_document(): void
    {
        $pdf = new PdfDocument('Título (teste)');
        $pdf->addPage();
        $pdf->band(20, 20, 100, 14);
        $pdf->band(20, 48, 100, 14);
        $pdf->text(20, 30, PdfDocument::encode('Ação (1) \\ fim'), 8);
        $pdf->text(20, 44, 'Mesma fonte', 8);
        $pdf->addPage();
        $output = $pdf->output(PdfDocument::encode('Rodapé'));

        preg_match('/startxref\n(\d+)\n/', $output, $start);
        $this->assertStringStartsWith('xref', substr($output, (int) $start[1]));
        preg_match_all('/^(\d{10}) 00000 n $/m', $output, $offsets);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertStringStartsWith(($index + 1).' 0 obj', substr($output, (int) $offset));
        }

        $this->assertStringContainsString('/Count 2', $output);
        $streams = $this->streams($output);
        $this->assertStringContainsString(mb_convert_encoding('(Ação \\(1\\) \\\\ fim) Tj', 'Windows-1252'), $streams[0]);
        $this->assertSame(1, substr_count($streams[0], ' Tf'), 'A fonte só é declarada quando muda.');
        $this->assertSame(1, substr_count($streams[0], "f\n0 g"), 'As faixas da página saem num preenchimento.');
        $this->assertStringContainsString(mb_convert_encoding('(Página 2 de 2)', 'Windows-1252'), implode($streams));
    }

    public function test_wrapped_lines_fit_the_width_and_keep_the_text(): void
    {
        $text = 'Descrição comprida com umapalavraenormequenaocabenalinha e fim';
        $lines = PdfDocument::wrap(PdfDocument::encode($text), 60, 8);

        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(60, Helvetica::width($line, 8));
        }
        $this->assertSame(
            str_replace(' ', '', PdfDocument::encode($text)),
            str_replace(' ', '', implode('', $lines)),
        );
        $this->assertSame(['Curta'], PdfDocument::wrap('Curta', 60, 8));
    }

    /** @return list<string> */
    private function streams(string $pdf): array
    {
        preg_match_all('/Length (\d+)>>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $streams = [];
        foreach ($matches[0] as $index => $match) {
            $data = substr($pdf, $match[1] + strlen($match[0]), (int) $matches[1][$index][0]);
            $streams[] = (string) gzuncompress($data);
        }

        return $streams;
    }
}
