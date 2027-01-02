<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cheques próprios e de terceiros, com o histórico de ocorrências (plano 008, seção 2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_checks', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->string('kind', 12);
            $table->string('status', 12)->default('registered');
            $table->date('status_on');
            $table->date('registered_on');
            $table->date('good_on');
            // Próprio: a conta bancária dele. De terceiro: o caixa onde o papel está.
            $table->unsignedBigInteger('financial_account_id')->index();
            $table->foreignId('bank_id')->nullable()->index()->constrained('banks')->restrictOnDelete();
            $table->string('branch', 12)->nullable();
            $table->string('account_number', 24)->nullable();
            $table->string('number', 20);
            $table->string('holder', 120);
            $table->decimal('amount', 14, 2);
            $table->string('identity_key', 120);
            // Só o que está valendo. O que foi estornado fica nas ocorrências.
            $table->foreignId('receipt_payment_id')->nullable()->unique()->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->foreignId('issue_payment_id')->nullable()->unique()->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->unsignedBigInteger('deposit_account_id')->nullable()->index();
            $table->foreignId('deposit_operation_id')->nullable()->unique()->constrained('financial_operations')->restrictOnDelete();
            $table->foreignId('clearing_operation_id')->nullable()->unique()->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['company_id', 'identity_key']);
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['company_id', 'status', 'good_on']);
            $table->index(['company_id', 'good_on', 'id']);
            foreach (['financial_account_id', 'deposit_account_id'] as $column) {
                $table->foreign([$column, 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                    ->on('financial_accounts')->restrictOnDelete();
            }
        });

        Schema::create('financial_check_occurrences', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->unsignedBigInteger('check_id');
            $table->string('kind', 12);
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->date('effective_on');
            $table->foreignId('operation_id')->nullable()->index()->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedBigInteger('from_account_id')->nullable()->index();
            $table->unsignedBigInteger('to_account_id')->nullable()->index();
            $table->string('reason', 500)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['check_id', 'id']);
            $table->foreign(['check_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('financial_checks')->cascadeOnDelete();
            foreach (['from_account_id', 'to_account_id'] as $column) {
                $table->foreign([$column, 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                    ->on('financial_accounts')->restrictOnDelete();
            }
        });

        $this->protect();
    }

    public function down(): void
    {
        if (DB::table('financial_check_occurrences')->where('kind', '<>', 'registered')->exists()) {
            throw new RuntimeException('Há cheques com histórico financeiro. Restaure um backup para reverter.');
        }
        Schema::drop('financial_check_occurrences');
        Schema::drop('financial_checks');
    }

    private function scope(Blueprint $table): void
    {
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
            ->restrictOnDelete();
    }

    /** Ocorrência não muda nem sai. Só a do cadastro acompanha a exclusão de um cheque nunca usado. */
    private function protect(): void
    {
        $name = 'financial_check_occurrences';
        if (DB::getDriverName() !== 'pgsql') {
            DB::unprepared("CREATE TRIGGER {$name}_immutable_UPDATE BEFORE UPDATE ON {$name}
                BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");
            DB::unprepared("CREATE TRIGGER {$name}_immutable_DELETE BEFORE DELETE ON {$name} WHEN OLD.kind <> 'registered'
                BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");

            return;
        }
        DB::unprepared("CREATE TRIGGER {$name}_immutable_update BEFORE UPDATE ON {$name}
            FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()");
        DB::unprepared("CREATE TRIGGER {$name}_immutable_delete BEFORE DELETE ON {$name}
            FOR EACH ROW WHEN (OLD.kind <> 'registered') EXECUTE FUNCTION refuse_financial_change()");

        $receipt = 'receipt_payment_id IS NOT NULL';
        $noReceipt = 'receipt_payment_id IS NULL';
        $issue = 'issue_payment_id IS NOT NULL';
        $noIssue = 'issue_payment_id IS NULL';
        $deposit = 'deposit_operation_id IS NOT NULL AND deposit_account_id IS NOT NULL';
        $noDeposit = 'deposit_operation_id IS NULL AND deposit_account_id IS NULL';
        $clearing = 'clearing_operation_id IS NOT NULL';
        $noClearing = 'clearing_operation_id IS NULL';
        foreach ([
            'amount' => 'amount > 0',
            'kind' => "(kind = 'own' AND bank_id IS NULL AND branch IS NULL AND account_number IS NULL)
                OR (kind = 'third_party' AND bank_id IS NOT NULL AND branch IS NOT NULL AND account_number IS NOT NULL)",
            'status' => "(status IN ('registered', 'returned', 'lost') AND {$noReceipt} AND {$noIssue} AND {$noDeposit} AND {$noClearing})
                OR (kind = 'third_party' AND status = 'in_hand' AND {$receipt} AND {$noIssue} AND {$noDeposit} AND {$noClearing})
                OR (kind = 'third_party' AND status = 'deposited' AND {$receipt} AND {$noIssue} AND {$deposit} AND {$noClearing})
                OR (kind = 'third_party' AND status = 'endorsed' AND {$receipt} AND {$issue} AND {$noDeposit} AND {$noClearing})
                OR (kind = 'third_party' AND status = 'cleared' AND {$receipt} AND {$noIssue} AND {$deposit} AND {$clearing})
                OR (kind = 'own' AND status = 'issued' AND {$noReceipt} AND {$issue} AND {$noDeposit} AND {$noClearing})
                OR (kind = 'own' AND status = 'cleared' AND {$noReceipt} AND {$issue} AND {$noDeposit} AND {$clearing})",
        ] as $check => $rule) {
            DB::statement("ALTER TABLE financial_checks ADD CONSTRAINT financial_checks_{$check}_check CHECK ({$rule})");
        }
    }
};
