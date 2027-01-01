<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Dinheiro só entra e sai pelo motor, e o valor baixado de uma parcela só muda pela baixa. */
final class FinancialEngineArchitectureTest extends TestCase
{
    private const string WRITES = '(?:insert\w*|update\w*|upsert|delete|increment|decrement|forceDelete)\(';

    /** @return array<string, array{string, string}> */
    public static function doors(): array
    {
        $model = '(?:FinancialOperation|FinancialMovement)::(?:create|query\(\)[^;]*->'.self::WRITES.')';

        return [
            'operações e movimentos' => ['Engine', "/table\('financial_(?:operations|movements)'\)[^;]*->".self::WRITES."|$model/s"],
            'totais do dia' => ['Engine', "/table\('financial_daily_totals'\)[^;]*->".self::WRITES.'/s'],
            'criação de operação' => ['Engine', '/new Financial(?:Operation|Movement)\b/'],
            'baixas' => ['Settlements', "/table\('financial_settlement\w*'\)[^;]*->".self::WRITES.'/s'],
            'valor baixado' => ['Settlements', "/table\('financial_installments'\)[^;]*->update\([^;]*'settled_amount'/s"],
        ];
    }

    #[DataProvider('doors')]
    public function test_only_the_owner_folder_writes(string $folder, string $pattern): void
    {
        $inside = [];
        $outside = [];
        $root = dirname(__DIR__, 2).'/app';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php' || ! preg_match($pattern, (string) file_get_contents($file->getPathname()))) {
                continue;
            }

            $path = str_replace($root.'/', '', $file->getPathname());
            str_starts_with($path, "Domains/Finance/Application/Actions/$folder/") ? $inside[] = $path : $outside[] = $path;
        }

        $this->assertSame([], $outside);
        $this->assertNotEmpty($inside, 'O padrão não encontra mais a própria porta. Atualize o teste.');
    }
}
