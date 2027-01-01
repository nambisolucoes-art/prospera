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
            $table->boolean('protected_root')->default(false);
        });

        DB::table('clients')->select('id')->chunkById(100, function ($accounts): void {
            foreach ($accounts as $account) {
                $plan = DB::table('item_financial_references')->where('account_id', $account->id)->where('kind', 'plan');
                $roots = (clone $plan)->whereNull('parent_id')->orderBy('code')->get();

                $signature = $roots->map(fn ($root) => [
                    $root->code, $root->name, $root->nature, (bool) $root->analytical, $root->result_classification,
                ])->all();

                if ($signature !== [
                    ['1', 'ATIVO', 'asset', false, null],
                    ['2', 'PASSIVO', 'liability', false, null],
                    ['3', 'PATRIMÔNIO LÍQUIDO', 'equity', false, null],
                    ['4', 'RESULTADO', 'result', false, null],
                ]) {
                    continue;
                }

                $groups = (clone $plan)->where('parent_id', $roots->last()->id)
                    ->whereIn('code', ['4.1', '4.2', '4.3'])->orderBy('code')->get();
                if ($groups->map(fn ($group) => [
                    $group->code, $group->nature, (bool) $group->analytical, $group->result_classification,
                ])->all() === [
                    ['4.1', 'result', false, 'revenue'],
                    ['4.2', 'result', false, 'expense'],
                    ['4.3', 'result', false, 'cost'],
                ]) {
                    (clone $plan)->whereIn('id', $roots->pluck('id'))->update(['protected_root' => true]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->dropColumn('protected_root');
        });
    }
};
