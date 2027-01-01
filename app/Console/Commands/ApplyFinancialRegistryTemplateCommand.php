<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Access\Application\Context\AccountContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\ApplyFinancialRegistryTemplateAction;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ApplyFinancialRegistryTemplateCommand extends Command
{
    protected $signature = 'accounting:apply-template
        {account : Código da conta}
        {kind : plan ou center}
        {--actor= : E-mail do operador responsável}';

    protected $description = 'Aplica um modelo contábil opcional em um cadastro vazio da conta indicada';

    public function handle(AccountContext $context, ApplyFinancialRegistryTemplateAction $apply): int
    {
        $kind = FinancialReferenceKind::tryFrom((string) $this->argument('kind'));
        $actor = User::where('email', (string) $this->option('actor'))->first();
        if ($kind === null || $actor === null) {
            $this->error('Informe o tipo plan ou center e o e-mail de um operador válido.');

            return self::FAILURE;
        }

        Auth::guard('web')->setUser($actor);
        try {
            $account = $context->enter($actor, (string) $this->argument('account'));
            $count = $apply->execute(AccessNode::tenant($account->id), $kind);
        } catch (AuthorizationException|HttpExceptionInterface) {
            $this->error('O operador precisa de acesso à conta e permissão para cadastrar classificações.');

            return self::FAILURE;
        } finally {
            $context->forget();
            Auth::forgetGuards();
        }

        $this->info($count === 0 ? 'O cadastro já contém registros.' : "Registros incluídos: {$count}.");

        return self::SUCCESS;
    }
}
