<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->string('code', 240)->nullable();
            $table->unsignedInteger('level')->nullable();
            $table->string('nature', 12)->nullable();
            $table->string('result_classification', 12)->nullable();
            $table->boolean('transitory')->default(false);
            $table->boolean('pass_through')->default(false);
            $table->boolean('active')->default(true);
            $table->unique(['account_id', 'kind', 'code'], 'financial_reference_code_unique');
        });

        DB::table('clients')->select('id')->chunkById(100, function ($accounts): void {
            foreach ($accounts as $account) {
                foreach (['plan', 'center'] as $kind) {
                    $this->numberTree((int) $account->id, $kind);
                }
            }
        });
    }

    private function numberTree(int $accountId, string $kind): void
    {
        $tree = DB::table('item_financial_references')->where('account_id', $accountId)->where('kind', $kind);
        $rows = (clone $tree)->orderBy('id')->get(['id', 'parent_id', 'analytical']);
        $children = $rows->groupBy(fn (object $row) => (int) $row->parent_id);
        $branches = [[0, '', 1]];
        $numbered = 0;

        while ($branches !== []) {
            [$parent, $prefix, $level] = array_pop($branches);
            foreach ($children->get($parent, collect())->values() as $index => $row) {
                $code = $prefix.($index + 1);
                if (strlen($code) > 240 || ($row->analytical && $children->has($row->id))) {
                    throw new RuntimeException(
                        "Hierarquia financeira inválida na conta {$accountId}, registro {$row->id}.",
                    );
                }
                (clone $tree)->where('id', $row->id)->update(['code' => $code, 'level' => $level]);
                $branches[] = [$row->id, $code.'.', $level + 1];
                $numbered++;
            }
        }

        if ($numbered !== $rows->count()) {
            throw new RuntimeException("Hierarquia financeira desconectada na conta {$accountId}, cadastro {$kind}.");
        }
    }

    public function down(): void
    {
        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->dropUnique('financial_reference_code_unique');
            $table->dropColumn([
                'code', 'level', 'nature', 'result_classification', 'transitory', 'pass_through', 'active',
            ]);
        });
    }
};
