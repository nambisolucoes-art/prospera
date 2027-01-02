<?php

use App\Domains\Access\UI\Controllers\AccessController;
use App\Domains\Access\UI\Controllers\AccountInvitationController;
use App\Domains\Access\UI\Controllers\AccountSelectionController;
use App\Domains\Accounting\UI\Controllers\AccountingRequirementsController;
use App\Domains\Audit\UI\Controllers\AuditController;
use App\Domains\Employees\UI\Controllers\DepartmentController;
use App\Domains\Employees\UI\Controllers\EmployeeAssignmentController;
use App\Domains\Employees\UI\Controllers\EmployeeController;
use App\Domains\Employees\UI\Controllers\JobTitleController;
use App\Domains\Finance\UI\Controllers\BankController;
use App\Domains\Finance\UI\Controllers\CardBillController;
use App\Domains\Finance\UI\Controllers\CardBrandController;
use App\Domains\Finance\UI\Controllers\CardReceivableController;
use App\Domains\Finance\UI\Controllers\CardSaleController;
use App\Domains\Finance\UI\Controllers\CardTerminalController;
use App\Domains\Finance\UI\Controllers\CheckController;
use App\Domains\Finance\UI\Controllers\CheckOperationController;
use App\Domains\Finance\UI\Controllers\CorporateCardController;
use App\Domains\Finance\UI\Controllers\CorporatePurchaseController;
use App\Domains\Finance\UI\Controllers\EntryAttachmentController;
use App\Domains\Finance\UI\Controllers\EntryController;
use App\Domains\Finance\UI\Controllers\FinancialAccountController;
use App\Domains\Finance\UI\Controllers\FinancialAccountTypeController;
use App\Domains\Finance\UI\Controllers\FinancialMovementController;
use App\Domains\Finance\UI\Controllers\FinancialSettingsController;
use App\Domains\Finance\UI\Controllers\FinancialStatementController;
use App\Domains\Finance\UI\Controllers\PaymentMethodController;
use App\Domains\Help\UI\Controllers\HelpController;
use App\Domains\Institutional\UI\Controllers\InstitutionalHoursController;
use App\Domains\Institutional\UI\Controllers\InstitutionalProfileController;
use App\Domains\Items\UI\Controllers\FinancialRegistryController;
use App\Domains\Items\UI\Controllers\ItemController;
use App\Domains\Items\UI\Controllers\ItemUnitController;
use App\Domains\Media\UI\Controllers\MediaController;
use App\Domains\Organization\Domain\ValueObjects\OrganizationCode;
use App\Domains\Organization\UI\Controllers\CompanyController;
use App\Domains\Organization\UI\Controllers\DocumentSettingsController;
use App\Domains\Organization\UI\Controllers\EstablishmentContextController;
use App\Domains\Organization\UI\Controllers\EstablishmentController;
use App\Domains\Organization\UI\Controllers\OrganizationController;
use App\Domains\Organization\UI\Controllers\StorageUsageController;
use App\Domains\People\UI\Controllers\CommercialRelationController;
use App\Domains\Platform\Domain\ValueObjects\AccountCode;
use App\Domains\Platform\UI\Controllers\AccountInspectionController;
use App\Domains\Platform\UI\Controllers\ClientController;
use App\Domains\Tags\UI\Controllers\TagController;
use App\Domains\Users\UI\Controllers\Settings\ProfilePhotoController;
use App\Domains\Users\UI\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// E09: a conta vem da URL e é validada pelo vínculo ativo em cada requisição (middleware account).
Route::middleware('auth')->group(function () {
    Route::post('/inspecao/encerrar', [AccountInspectionController::class, 'end'])
        ->block()
        ->name('inspection.end');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/contas', [AccountSelectionController::class, 'index'])
        ->name('accounts.select');

    Route::get('/convites/{token}', [AccountInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:account-invitations-view')
        ->name('invitations.show');

    Route::post('/convites/{token}', [AccountInvitationController::class, 'accept'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:account-invitations-accept')
        ->name('invitations.accept');

    // Endereços anteriores à E09: só leitura segura, sem escolher uma conta ambígua pela pessoa.
    Route::get('/conta/{caminho?}', [AccountSelectionController::class, 'legacy'])
        ->where('caminho', '.*')
        ->name('accounts.legacy');
});

Route::middleware(['auth', 'verified', 'account'])
    ->prefix('contas/{conta}')
    ->where(['conta' => AccountCode::ROUTE_PATTERN])
    ->name('account.')
    ->group(function () {
        Route::get('/', [ClientController::class, 'accountDashboard'])
            ->name('dashboard');

        foreach (['plano-de-contas' => 'plan', 'centros-de-custo' => 'center'] as $segment => $registry) {
            Route::prefix($segment)->name('financial-registry.'.$registry.'.')->group(function () use ($registry) {
                Route::get('/', [FinancialRegistryController::class, 'index'])
                    ->defaults('registry', $registry)->name('index');
                Route::get('registros', [FinancialRegistryController::class, 'branch'])
                    ->defaults('registry', $registry)->name('branch');
                Route::get('exportar/{format}', [FinancialRegistryController::class, 'export'])
                    ->whereIn('format', ['csv', 'pdf'])
                    ->defaults('registry', $registry)->name('export');
                Route::get('cadastrar', [FinancialRegistryController::class, 'create'])
                    ->defaults('registry', $registry)->name('create');
                Route::get('{id}/codigo-filho/{segment}', [FinancialRegistryController::class, 'childCode'])
                    ->whereNumber('id')->where('segment', '[1-9][0-9]{0,14}')
                    ->defaults('registry', $registry)->name('child-code');
                Route::get('{id}/editar', [FinancialRegistryController::class, 'edit'])
                    ->whereNumber('id')->defaults('registry', $registry)->name('edit');
                Route::post('/', [FinancialRegistryController::class, 'store'])
                    ->defaults('registry', $registry)->name('store');
                Route::patch('{id}', [FinancialRegistryController::class, 'update'])
                    ->whereNumber('id')->defaults('registry', $registry)->name('update');
                Route::delete('{id}', [FinancialRegistryController::class, 'delete'])
                    ->whereNumber('id')->defaults('registry', $registry)->name('delete');
            });
        }

        Route::prefix('itens')->name('items.')->group(function () {
            Route::get('/', [ItemController::class, 'index'])->name('index');
            Route::get('cadastrar', [ItemController::class, 'create'])->name('create');
            Route::post('/', [ItemController::class, 'store'])->name('store');
            Route::get('{id}/visualizar', [ItemController::class, 'show'])->whereNumber('id')->name('view');
            Route::get('{id}/editar', [ItemController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::patch('{id}', [ItemController::class, 'update'])->whereNumber('id')->name('update');
            Route::patch('{id}/ativar', [ItemController::class, 'activate'])->whereNumber('id')->name('activate');
            Route::patch('{id}/inativar', [ItemController::class, 'deactivate'])
                ->whereNumber('id')->name('deactivate');
        });

        Route::prefix('unidades-de-medida')->name('item-units.')->group(function () {
            Route::get('/', [ItemUnitController::class, 'index'])->name('index');
            Route::post('/', [ItemUnitController::class, 'store'])->name('store');
            Route::patch('{id}', [ItemUnitController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('{id}', [ItemUnitController::class, 'delete'])->whereNumber('id')->name('delete');
        });

        Route::prefix('financeiro')->name('finance.')->middleware('finance')->group(function () {
            foreach (['contas-a-receber' => 'receivable', 'contas-a-pagar' => 'payable'] as $segment => $direction) {
                Route::prefix($segment)->name($direction.'s.')->controller(EntryController::class)
                    ->group(function () use ($direction): void {
                        Route::get('/', 'index')->name('index')->defaults('direction', $direction);
                        Route::post('/', 'store')->name('store')->defaults('direction', $direction);
                        Route::get('contrapartes', 'counterparties')->name('counterparties')
                            ->middleware('throttle:120,1')->defaults('direction', $direction);
                        Route::post('contrapartes', 'counterparty')->name('counterparty')->defaults('direction', $direction);
                        Route::get('itens', 'items')->name('items')->defaults('direction', $direction);
                        Route::get('documentos', 'duplicates')->name('duplicates')->defaults('direction', $direction);
                        Route::get('exportar/{layout}', 'export')->name('export')->middleware('throttle:30,1')
                            ->whereIn('layout', ['retrato', 'paisagem', 'sintetico', 'csv'])->defaults('direction', $direction);
                        Route::get('filtros/{kind}', 'filterOptions')->name('filter-options')->middleware('throttle:120,1')
                            ->whereIn('kind', ['contrapartes', 'itens'])->defaults('direction', $direction);
                        Route::get('imprimir/{document}', 'print')->name('print')->middleware('throttle:30,1')
                            ->whereIn('document', ['recibo', 'demonstrativo', 'demonstrativo-duas-vias'])->defaults('direction', $direction);
                        Route::get('lote/quitacao', 'batch')->name('batch')->defaults('direction', $direction);
                        Route::post('lote/quitacao', 'settleBatch')->name('settle-batch')->defaults('direction', $direction);
                        Route::get('lote/estorno', 'batchSettlements')->name('batch-settlements')->defaults('direction', $direction);
                        Route::post('lote/estorno', 'reverseBatch')->name('reverse-batch')->defaults('direction', $direction);
                        Route::get('{id}', 'show')->whereNumber('id')->name('show')->defaults('direction', $direction);
                        Route::patch('{id}', 'update')->whereNumber('id')->name('update')->defaults('direction', $direction);
                        Route::post('{id}/cancelar', 'cancel')->whereNumber('id')->name('cancel')
                            ->defaults('direction', $direction);
                        Route::get('{id}/renegociacao', 'renegotiation')->whereNumber('id')->name('renegotiation')
                            ->defaults('direction', $direction);
                        Route::post('{id}/renegociacao', 'renegotiate')->whereNumber('id')->name('renegotiate')
                            ->defaults('direction', $direction);
                        Route::post('{id}/renegociacao/{renegotiation}/estornar', 'undoRenegotiation')->whereNumber(['id', 'renegotiation'])
                            ->name('undo-renegotiation')->defaults('direction', $direction);
                        Route::post('{id}/baixas', 'settle')->whereNumber('id')->name('settle')
                            ->defaults('direction', $direction);
                        Route::post('{id}/baixas/{operation}/estornar', 'reverse')->whereNumber(['id', 'operation'])
                            ->name('reverse')->defaults('direction', $direction);
                    });
                Route::prefix($segment.'/{id}/anexos')->name($direction.'s.attachments.')->whereNumber(['id', 'attachment'])
                    ->controller(EntryAttachmentController::class)->group(function () use ($direction): void {
                        Route::post('/', 'store')->name('store')->middleware('throttle:60,1')->defaults('direction', $direction);
                        Route::get('{attachment}', 'show')->name('show')->defaults('direction', $direction);
                        Route::delete('{attachment}', 'destroy')->name('destroy')->defaults('direction', $direction);
                    });
            }

            Route::prefix('contas')->name('accounts.')->group(function () {
                Route::get('/', [FinancialAccountController::class, 'index'])->name('index');
                Route::get('opcoes', [FinancialAccountController::class, 'options'])->name('options');
                Route::get('exportar/{format}', [FinancialAccountController::class, 'export'])->name('export')
                    ->whereIn('format', ['pdf', 'csv'])->middleware('throttle:30,1');
                Route::get('{id}/saldo', [FinancialAccountController::class, 'balance'])
                    ->whereNumber('id')->name('balance');
                Route::post('/', [FinancialAccountController::class, 'store'])->name('store');
                Route::patch('{id}', [FinancialAccountController::class, 'update'])->whereNumber('id')->name('update');
                Route::patch('{id}/ativar', [FinancialAccountController::class, 'activate'])
                    ->whereNumber('id')->name('activate');
                Route::patch('{id}/inativar', [FinancialAccountController::class, 'deactivate'])
                    ->whereNumber('id')->name('deactivate');
                Route::delete('{id}', [FinancialAccountController::class, 'delete'])->whereNumber('id')->name('delete');
            });

            Route::prefix('movimentacoes')->name('movements.')->group(function () {
                Route::get('/', [FinancialMovementController::class, 'index'])->name('index');
                Route::get('{id}', [FinancialMovementController::class, 'show'])->whereNumber('id')->name('show');
                Route::get('exportar/{layout}', [FinancialMovementController::class, 'export'])->name('export')
                    ->whereIn('layout', ['padrao', 'analitico', 'sintetico', 'csv'])->middleware('throttle:30,1');
                Route::post('transferencias', [FinancialMovementController::class, 'transfer'])->name('transfer');
                Route::post('lancamentos', [FinancialMovementController::class, 'entry'])->name('entry');
                Route::post('{id}/estornar', [FinancialMovementController::class, 'reverse'])
                    ->whereNumber('id')->name('reverse');
            });

            Route::get('extrato', [FinancialStatementController::class, 'show'])->name('statement.show');
            Route::get('extrato/{layout}', [FinancialStatementController::class, 'export'])->whereIn('layout', ['retrato', 'paisagem', 'csv'])
                ->middleware('throttle:30,1')->name('statement.export');

            Route::prefix('formas-de-pagamento')->name('payment-methods.')->group(function () {
                Route::get('/', [PaymentMethodController::class, 'index'])->name('index');
                Route::post('/', [PaymentMethodController::class, 'store'])->name('store');
                Route::post('sugestoes', [PaymentMethodController::class, 'suggest'])->name('suggest');
                Route::patch('{id}', [PaymentMethodController::class, 'update'])->whereNumber('id')->name('update');
                Route::patch('{id}/ativar', [PaymentMethodController::class, 'activate'])->whereNumber('id')->name('activate');
                Route::patch('{id}/inativar', [PaymentMethodController::class, 'deactivate'])->whereNumber('id')->name('deactivate');
                Route::delete('{id}', [PaymentMethodController::class, 'delete'])->whereNumber('id')->name('delete');
            });

            Route::prefix('maquinetas')->name('card-terminals.')->controller(CardTerminalController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('operadoras', 'suppliers')->name('suppliers')->middleware('throttle:60,1');
                    Route::post('/', 'store')->name('store');
                    Route::patch('{id}', 'update')->whereNumber('id')->name('update');
                    Route::post('{id}/conta-de-deposito', 'settlement')->whereNumber('id')->name('settlement');
                    Route::patch('{id}/ativar', 'activate')->whereNumber('id')->name('activate');
                    Route::patch('{id}/inativar', 'deactivate')->whereNumber('id')->name('deactivate');
                });

            Route::prefix('cartoes-de-credito')->name('corporate-cards.')->controller(CorporateCardController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('fornecedores', 'suppliers')->name('suppliers')->middleware('throttle:60,1');
                    Route::get('itens', 'items')->name('items')->middleware('throttle:60,1');
                    Route::post('/', 'store')->name('store');
                    Route::patch('{id}', 'update')->whereNumber('id')->name('update');
                    Route::patch('{id}/ativar', 'activate')->whereNumber('id')->name('activate');
                    Route::patch('{id}/inativar', 'deactivate')->whereNumber('id')->name('deactivate');
                });

            Route::prefix('bandeiras')->name('card-brands.')->controller(CardBrandController::class)
                ->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'store')->name('store');
                    Route::post('sugestoes', 'suggest')->name('suggest');
                    Route::patch('{id}', 'update')->whereNumber('id')->name('update');
                    Route::patch('{id}/ativar', 'activate')->whereNumber('id')->name('activate');
                    Route::patch('{id}/inativar', 'deactivate')->whereNumber('id')->name('deactivate');
                });

            Route::prefix('cartoes-a-pagar')->name('card-bills.')->group(function () {
                Route::controller(CardBillController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::post('preparar', 'prepare')->name('prepare')->middleware('throttle:60,1');
                    Route::get('exportar/{format}', 'export')->name('export')->whereIn('format', ['pdf', 'csv'])->middleware('throttle:30,1');
                    Route::get('faturas/{id}', 'show')->whereNumber('id')->name('show');
                    Route::post('faturas', 'store')->name('store');
                    Route::post('faturas/{id}/desfazer', 'reopen')->whereNumber('id')->name('reopen');
                });
                Route::controller(CorporatePurchaseController::class)->group(function () {
                    Route::post('simular', 'simulate')->name('simulate');
                    Route::get('compras/{id}', 'show')->whereNumber('id')->name('purchase');
                    Route::post('compras/{id}/agenda', 'reschedule')->whereNumber('id')->name('reschedule');
                });
            });

            Route::prefix('cartoes-a-receber')->name('card-receivables.')->group(function () {
                Route::get('/', [CardReceivableController::class, 'index'])->name('index');
                Route::get('{id}', [CardReceivableController::class, 'show'])->whereNumber('id')->name('show');
                Route::post('preparar', [CardReceivableController::class, 'prepare'])->name('prepare');
                Route::post('compensar', [CardReceivableController::class, 'compensate'])->name('compensate');
                Route::post('depositos', [CardReceivableController::class, 'clear'])->name('clear');
                Route::get('depositos/{operation}', [CardReceivableController::class, 'deposit'])
                    ->whereNumber('operation')->name('deposit');
                Route::get('depositos/{operation}/corrigir', [CardReceivableController::class, 'correction'])
                    ->whereNumber('operation')->name('correction');
                Route::post('depositos/{operation}/estornar', [CardReceivableController::class, 'reverse'])
                    ->whereNumber('operation')->name('reverse');
                Route::post('simular', [CardSaleController::class, 'simulate'])->name('simulate');
                Route::post('{id}/agenda', [CardSaleController::class, 'reschedule'])->whereNumber('id')->name('reschedule');
            });

            Route::prefix('cheques')->name('checks.')->group(function () {
                Route::controller(CheckController::class)->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('opcoes', 'options')->name('options');
                    Route::get('disponiveis', 'available')->name('available')->middleware('throttle:60,1');
                    Route::get('exportar/{format}', 'export')->name('export')->whereIn('format', ['pdf', 'csv'])->middleware('throttle:30,1');
                    Route::get('{id}', 'show')->whereNumber('id')->name('show');
                });
                Route::controller(CheckOperationController::class)->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::post('depositar', 'deposit')->name('deposit');
                    Route::post('compensar', 'clear')->name('clear');
                    Route::post('transferir', 'transfer')->name('transfer');
                    Route::post('devolver', 'giveBack')->name('return');
                    Route::post('extraviar', 'lose')->name('lose');
                    Route::post('estornar', 'reverse')->name('reverse');
                    Route::patch('{id}', 'update')->whereNumber('id')->name('update');
                    Route::delete('{id}', 'delete')->whereNumber('id')->name('delete');
                });
            });

            Route::prefix('bancos')->name('banks.')->group(function () {
                Route::get('/', [BankController::class, 'index'])->name('index');
                Route::post('/', [BankController::class, 'store'])->name('store');
                Route::patch('{id}', [BankController::class, 'update'])->whereNumber('id')->name('update');
                Route::patch('{id}/ativar', [BankController::class, 'activate'])->whereNumber('id')->name('activate');
                Route::patch('{id}/inativar', [BankController::class, 'deactivate'])->whereNumber('id')->name('deactivate');
                Route::delete('{id}', [BankController::class, 'delete'])->whereNumber('id')->name('delete');
            });

            Route::prefix('tipos-de-conta')->name('account-types.')->group(function () {
                Route::get('/', [FinancialAccountTypeController::class, 'index'])->name('index');
                Route::post('/', [FinancialAccountTypeController::class, 'store'])->name('store');
                Route::post('sugestoes', [FinancialAccountTypeController::class, 'suggest'])->name('suggest');
                Route::patch('{id}', [FinancialAccountTypeController::class, 'update'])->whereNumber('id')->name('update');
                Route::patch('{id}/ativar', [FinancialAccountTypeController::class, 'activate'])->whereNumber('id')->name('activate');
                Route::patch('{id}/inativar', [FinancialAccountTypeController::class, 'deactivate'])->whereNumber('id')->name('deactivate');
                Route::delete('{id}', [FinancialAccountTypeController::class, 'delete'])->whereNumber('id')->name('delete');
            });
        });

        Route::get('configuracoes/financeiro', [FinancialSettingsController::class, 'show'])
            ->middleware('finance')->name('financial-settings.show');
        Route::patch('configuracoes/financeiro', [FinancialSettingsController::class, 'update'])
            ->middleware('finance')->name('financial-settings.update');
        Route::post('configuracoes/financeiro/bloqueio', [FinancialSettingsController::class, 'lock'])
            ->middleware('finance')->name('financial-settings.lock');

        Route::get('configuracoes/documentos', [DocumentSettingsController::class, 'show'])
            ->name('document-settings.show');
        Route::patch('configuracoes/documentos', [DocumentSettingsController::class, 'update'])
            ->name('document-settings.update');
        Route::get('configuracoes/documentos/logo', [DocumentSettingsController::class, 'logo'])
            ->name('document-settings.logo');
        Route::post('configuracoes/documentos/logo', [DocumentSettingsController::class, 'storeLogo'])
            ->name('document-settings.store-logo');
        Route::delete('configuracoes/documentos/logo', [DocumentSettingsController::class, 'destroyLogo'])
            ->name('document-settings.destroy-logo');

        Route::get('configuracoes/organizacao', OrganizationController::class)
            ->name('organization');

        Route::get('configuracoes/contabil', [AccountingRequirementsController::class, 'show'])
            ->name('accounting.show');
        Route::patch('configuracoes/contabil/{module}', [AccountingRequirementsController::class, 'update'])
            ->name('accounting.update');

        Route::get('editar', [ClientController::class, 'editTenant'])
            ->name('edit')
            ->middleware('can:account.account-data.update');

        Route::patch('/', [ClientController::class, 'updateTenant'])
            ->name('update')
            ->middleware('can:account.account-data.update');

        // Central de Ajuda com os artigos permitidos nesta conta; /ajuda segue para a identidade.
        Route::get('ajuda', [HelpController::class, 'index'])
            ->middleware('can:self.help.list')
            ->name('help.index');

        Route::get('ajuda/{slug}', [HelpController::class, 'show'])
            ->where('slug', '[a-z0-9-]+')
            ->middleware('can:self.help.view')
            ->name('help.show');

        Route::get('sistema/consumo', StorageUsageController::class)
            ->name('storage.show');

        Route::get('auditoria', [AuditController::class, 'index'])
            ->name('audit.index');

        Route::get('auditoria/{recordId}/visualizar', [AuditController::class, 'show'])
            ->whereNumber('recordId')
            ->name('audit.show');

        Route::prefix('usuarios')->name('users.')->group(function () {
            Route::get('/', [UserController::class, 'tenantIndex'])
                ->name('index');

            Route::get('cadastrar', [UserController::class, 'create'])
                ->name('create');

            Route::get('pessoas', [UserController::class, 'peopleForAccess'])->name('people');

            Route::get('{userId}/foto/{version}', [ProfilePhotoController::class, 'showDirectory'])
                ->whereNumber('userId')
                ->whereUuid('version')
                ->name('photo');

            Route::post('/', [UserController::class, 'store'])
                ->name('store');

            Route::get('{membershipId}/atribuicoes', [UserController::class, 'assignments'])
                ->whereNumber('membershipId')
                ->name('assignments');

            Route::patch('{membershipId}/atribuicoes', [UserController::class, 'saveAssignments'])
                ->whereNumber('membershipId')
                ->name('assignments.update');

            Route::patch('{membershipId}/suspender', [UserController::class, 'suspend'])
                ->whereNumber('membershipId')
                ->middleware('can:account.users.revoke')
                ->name('suspend');

            Route::patch('{membershipId}/reativar', [UserController::class, 'reactivate'])
                ->whereNumber('membershipId')
                ->middleware('can:account.users.reactivate')
                ->name('reactivate');

            Route::post('{membershipId}/recuperacao', [UserController::class, 'sendPasswordReset'])
                ->whereNumber('membershipId')
                ->middleware(['can:account.users.send-password-reset', 'throttle:5,1'])
                ->name('send-password-reset');

            Route::post('{membershipId}/convite', [UserController::class, 'resendInvitation'])
                ->whereNumber('membershipId')
                ->middleware(['can:account.users.invite', 'throttle:5,1'])
                ->name('invite');

            Route::patch('convites/{invitationId}/revogar', [AccountInvitationController::class, 'revoke'])
                ->whereNumber('invitationId')
                ->middleware('can:account.users.revoke-invitation')
                ->name('invitations.revoke');
        });

        Route::name('directory.')->group(function () {
            $tags = TagController::class;

            // Listar e visualizar valem para qualquer atribuição com a permissão (8.2.1): conferido no controller.
            Route::get('etiquetas', [$tags, 'index'])
                ->name('tags.index');

            Route::get('etiquetas/cadastrar', [$tags, 'create'])
                ->name('tags.create')
                ->middleware('can:account.tags.create');

            Route::get('etiquetas/{tagId}/visualizar', [$tags, 'show'])
                ->whereNumber('tagId')
                ->name('tags.view');

            Route::get('etiquetas/{tagId}/editar', [$tags, 'edit'])
                ->whereNumber('tagId')
                ->name('tags.edit')
                ->middleware('can:account.tags.update');

            Route::post('etiquetas', [$tags, 'store'])
                ->name('tags.store')
                ->middleware('can:account.tags.create');

            Route::delete('etiquetas/{tagId}', [$tags, 'destroy'])
                ->whereNumber('tagId')
                ->name('tags.destroy')
                ->middleware('can:account.tags.delete');

            Route::patch('etiquetas/{tagId}', [$tags, 'update'])
                ->whereNumber('tagId')
                ->name('tags.update')
                ->middleware('can:account.tags.update');
        });

        Route::name('access.')->group(function () {
            $access = AccessController::class;

            Route::get('cargos', [$access, 'index'])
                ->name('roles.index');

            Route::get('cargos/cadastrar', [$access, 'create'])
                ->middleware('can:account.roles.create')
                ->name('roles.create');

            Route::get('cargos/{roleId}/editar', [$access, 'edit'])
                ->whereNumber('roleId')
                ->middleware('can:account.roles.update')
                ->name('roles.edit');

            Route::get('cargos/{roleId}/visualizar', [$access, 'show'])
                ->whereNumber('roleId')
                ->name('roles.view');

            Route::post('cargos', [$access, 'store'])
                ->middleware('can:account.roles.create')
                ->name('roles.store');

            Route::get('cargos/{roleId}/impacto-abrangencia', [AccessController::class, 'roleImpact'])
                ->whereNumber('roleId')
                ->middleware('can:account.roles.update')
                ->name('roles.availability-impact');

            Route::patch('cargos/{roleId}', [$access, 'update'])
                ->whereNumber('roleId')
                ->middleware('can:account.roles.update')
                ->name('roles.update');
        });

        Route::name('companies.')->group(function () {
            Route::get('empresas', [CompanyController::class, 'index'])
                ->name('index');

            Route::get('empresas/cadastrar', [CompanyController::class, 'create'])
                ->name('create')
                ->middleware('can:account.companies.create');

            Route::get('empresas/{companyId}/editar', [CompanyController::class, 'edit'])
                ->whereNumber('companyId')
                ->name('edit');

            Route::get('empresas/{companyId}/visualizar', [CompanyController::class, 'show'])
                ->whereNumber('companyId')
                ->name('view');

            Route::post('empresas', [CompanyController::class, 'store'])
                ->name('store')
                ->middleware('can:account.companies.create');

            Route::patch('empresas/{companyId}', [CompanyController::class, 'update'])
                ->whereNumber('companyId')
                ->name('update');

            Route::post('empresas/{companyId}/principal', [CompanyController::class, 'promote'])
                ->whereNumber('companyId')
                ->name('promote');
        });

        Route::name('establishments.')->group(function () {
            Route::get('estabelecimentos', [EstablishmentController::class, 'index'])
                ->name('index');

            Route::get('estabelecimentos/cadastrar', [EstablishmentController::class, 'create'])
                ->name('create');

            Route::get('estabelecimentos/{establishmentId}/editar', [EstablishmentController::class, 'edit'])
                ->whereNumber('establishmentId')
                ->name('edit');

            Route::get('estabelecimentos/{establishmentId}/visualizar', [EstablishmentController::class, 'show'])
                ->whereNumber('establishmentId')
                ->name('view');

            Route::post('estabelecimentos', [EstablishmentController::class, 'store'])
                ->name('store');

            Route::patch('estabelecimentos/{establishmentId}', [EstablishmentController::class, 'update'])
                ->whereNumber('establishmentId')
                ->name('update');

            Route::post('estabelecimentos/{establishmentId}/principal', [EstablishmentController::class, 'promote'])
                ->whereNumber('establishmentId')
                ->name('promote');
        });

        // Rotas com contexto organizacional na URL (E06, DA-28), dentro da conta da URL (E09).
        Route::get('estabelecimento', [EstablishmentContextController::class, 'enter'])
            ->name('establishment.enter');

        Route::get('area-de-trabalho/padrao', [EstablishmentContextController::class, 'showDefault'])
            ->name('workspace.show-default');

        Route::put('area-de-trabalho/padrao', [EstablishmentContextController::class, 'saveDefault'])
            ->name('workspace.default');

        // S03: departamentos e funções na mesma tela para todas as empresas do acesso. A autorização de cada
        // operação é conferida no servidor sobre a empresa do registro ou as empresas escolhidas no cadastro.
        foreach ([
            'departamentos' => [DepartmentController::class, 'departments'],
            'funcoes' => [JobTitleController::class, 'job-titles'],
        ] as $segment => [$controller, $name]) {
            Route::get($segment, [$controller, 'index'])
                ->name($name.'.index');

            Route::get($segment.'/cadastrar', [$controller, 'create'])
                ->name($name.'.create');

            Route::get($segment.'/{itemId}/visualizar', [$controller, 'show'])
                ->whereNumber('itemId')
                ->name($name.'.view');

            Route::get($segment.'/{itemId}/editar', [$controller, 'edit'])
                ->whereNumber('itemId')
                ->name($name.'.edit');

            Route::post($segment, [$controller, 'store'])
                ->name($name.'.store');

            Route::patch($segment.'/{itemId}', [$controller, 'update'])
                ->whereNumber('itemId')
                ->name($name.'.update');
        }

        // S06: o perfil institucional pertence a uma empresa ou a um estabelecimento. A lista leva a cada dono.
        Route::get('institucional', [InstitutionalProfileController::class, 'index'])
            ->name('institutional.index');

        // S08: entrada da biblioteca de mídia: as empresas e unidades que o acesso alcança.
        Route::get('midia', [MediaController::class, 'owners'])->name('media.owners');

        // S04: colaboradores de todas as empresas do acesso, numa só tela, com uma linha por pessoa. Cada operação
        // confere a permissão sobre a empresa do vínculo ou sobre as empresas escolhidas no cadastro.
        Route::get('colaboradores', [EmployeeController::class, 'index'])
            ->name('employees.index');

        Route::get('colaboradores/cadastrar', [EmployeeController::class, 'create'])
            ->name('employees.create');

        Route::post('colaboradores/pessoa', [EmployeeController::class, 'findPerson'])
            ->name('employees.find-person');

        Route::post('colaboradores', [EmployeeController::class, 'store'])
            ->name('employees.store');

        Route::get('colaboradores/{personId}/visualizar', [EmployeeController::class, 'show'])
            ->whereNumber('personId')
            ->name('employees.view');

        Route::get('colaboradores/{personId}/editar', [EmployeeController::class, 'edit'])
            ->whereNumber('personId')
            ->name('employees.edit');

        Route::patch('colaboradores/{personId}', [EmployeeController::class, 'updatePerson'])
            ->whereNumber('personId')
            ->name('employees.update-person');

        Route::post('colaboradores/{personId}/vinculos', [EmployeeController::class, 'addLinks'])
            ->whereNumber('personId')
            ->name('employees.add-links');

        Route::patch('colaboradores/{personId}/vinculos/{employeeId}', [EmployeeController::class, 'updateLink'])
            ->whereNumber('personId')
            ->whereNumber('employeeId')
            ->name('employees.update-link');

        // S05: lotações do vínculo. A unidade vem do corpo e é validada no servidor contra o escopo de `assign`.
        $assignmentUrl = 'colaboradores/{personId}/vinculos/{employeeId}/lotacoes';

        Route::post($assignmentUrl, [EmployeeAssignmentController::class, 'store'])
            ->whereNumber(['personId', 'employeeId'])
            ->name('employees.assignments.store');

        foreach ([
            ['patch', '', 'update', 'update'],
            ['post', '/trocar', 'change', 'change'],
            ['patch', '/encerrar', 'end', 'end'],
            ['patch', '/principal', 'primary', 'primary'],
        ] as [$method, $suffix, $action, $name]) {
            Route::$method($assignmentUrl.'/{assignmentId}'.$suffix, [EmployeeAssignmentController::class, $action])
                ->whereNumber(['personId', 'employeeId', 'assignmentId'])
                ->name('employees.assignments.'.$name);
        }

        Route::prefix('estabelecimento/{estabelecimento}')
            ->where(['estabelecimento' => OrganizationCode::ROUTE_PATTERN])
            ->middleware('organization:establishment,consolidated')
            ->name('establishment.')
            ->group(function () {
                Route::get('/', [EstablishmentContextController::class, 'home'])
                    ->name('home');

                // E07: relações comerciais das empresas das unidades da URL, sem repetir a empresa.
                Route::get('clientes', [CommercialRelationController::class, 'index'])
                    ->defaults('role', 'customer')
                    ->name('customers.index');

                Route::get('fornecedores', [CommercialRelationController::class, 'index'])
                    ->defaults('role', 'supplier')
                    ->name('suppliers.index');

                Route::get('clientes/cadastrar', [CommercialRelationController::class, 'create'])
                    ->defaults('role', 'customer')
                    ->name('customers.create');

                Route::get('fornecedores/cadastrar', [CommercialRelationController::class, 'create'])
                    ->defaults('role', 'supplier')
                    ->name('suppliers.create');

                foreach (['clientes' => 'customer', 'fornecedores' => 'supplier'] as $segment => $role) {
                    Route::get($segment.'/{companyCode}/{relationId}/editar', [CommercialRelationController::class, 'edit'])
                        ->where('companyCode', OrganizationCode::ROUTE_PATTERN)
                        ->whereNumber('relationId')
                        ->defaults('role', $role)
                        ->name(($role === 'customer' ? 'customers' : 'suppliers').'.edit');
                }

                // S06: perfil institucional do estabelecimento. O consolidado `todos` nunca escreve nem lê aqui.
                Route::get('institucional', [InstitutionalProfileController::class, 'show'])->name('institutional.show');
                Route::get('institucional/impacto', [InstitutionalProfileController::class, 'impact'])
                    ->name('institutional.impact');
                Route::patch('institucional/secoes/{secao}', [InstitutionalProfileController::class, 'saveSection'])
                    ->name('institutional.section');
                Route::post('institucional/publicar', [InstitutionalProfileController::class, 'publish'])
                    ->name('institutional.publish');
                Route::patch('institucional/endereco-publico', [InstitutionalProfileController::class, 'setAddress'])
                    ->name('institutional.address');
                // S07: exceções de horário e fuso da unidade.
                Route::post('institucional/excecoes', [InstitutionalHoursController::class, 'store'])
                    ->name('institutional.exceptions.store');
                Route::patch('institucional/excecoes/{excecao}', [InstitutionalHoursController::class, 'update'])
                    ->name('institutional.exceptions.update');
                Route::delete('institucional/excecoes/{excecao}', [InstitutionalHoursController::class, 'destroy'])
                    ->name('institutional.exceptions.destroy');
                Route::patch('institucional/fuso', [InstitutionalHoursController::class, 'setTimezone'])
                    ->name('institutional.timezone');
                // S08: biblioteca de mídia. Os arquivos só saem por estas rotas autenticadas e autorizadas.
                Route::get('midia', [MediaController::class, 'index'])->name('media.index');
                Route::post('midia', [MediaController::class, 'store'])->name('media.store');
                Route::get('midia/{midia}', [MediaController::class, 'show'])->name('media.show');
                Route::patch('midia/{midia}', [MediaController::class, 'update'])->name('media.update');
                Route::delete('midia/{midia}', [MediaController::class, 'destroy'])->name('media.destroy');
                Route::get('midia/{midia}/variantes/{variante}', [MediaController::class, 'variant'])->name('media.variant');
                Route::get('midia/{midia}/original', [MediaController::class, 'original'])->name('media.original');
            });

        // E07: escritas comerciais nomeiam a empresa responsável; nunca há empresa escolhida pelo sistema.
        Route::prefix('empresa/{empresa}')
            ->where(['empresa' => OrganizationCode::ROUTE_PATTERN])
            ->middleware('organization:company')
            ->name('company.')
            ->group(function () {
                foreach (['clientes' => 'customer', 'fornecedores' => 'supplier'] as $segment => $role) {
                    $name = $role === 'customer' ? 'customers.' : 'suppliers.';

                    Route::get($segment.'/{relationId}/visualizar', [CommercialRelationController::class, 'show'])
                        ->whereNumber('relationId')
                        ->defaults('role', $role)
                        ->name($name.'view');

                    Route::post($segment.'/pessoa', [CommercialRelationController::class, 'findPerson'])
                        ->defaults('role', $role)
                        ->name($name.'find-person');

                    Route::post($segment, [CommercialRelationController::class, 'store'])
                        ->defaults('role', $role)
                        ->name($name.'store');

                    Route::patch($segment.'/{relationId}', [CommercialRelationController::class, 'update'])
                        ->whereNumber('relationId')
                        ->defaults('role', $role)
                        ->name($name.'update');

                    Route::patch($segment.'/{relationId}/ativar', [CommercialRelationController::class, 'activate'])
                        ->whereNumber('relationId')
                        ->defaults('role', $role)
                        ->name($name.'activate');

                    Route::patch($segment.'/{relationId}/inativar', [CommercialRelationController::class, 'deactivate'])
                        ->whereNumber('relationId')
                        ->defaults('role', $role)
                        ->name($name.'deactivate');
                }

                // S06: perfil institucional da empresa.
                Route::get('institucional', [InstitutionalProfileController::class, 'show'])->name('institutional.show');
                Route::get('institucional/impacto', [InstitutionalProfileController::class, 'impact'])
                    ->name('institutional.impact');
                Route::patch('institucional/secoes/{secao}', [InstitutionalProfileController::class, 'saveSection'])
                    ->name('institutional.section');
                Route::post('institucional/publicar', [InstitutionalProfileController::class, 'publish'])
                    ->name('institutional.publish');
                // S07: exceções de horário da empresa e o resumo do alcance sobre unidades com horário próprio.
                Route::post('institucional/excecoes', [InstitutionalHoursController::class, 'store'])
                    ->name('institutional.exceptions.store');
                Route::patch('institucional/excecoes/{excecao}', [InstitutionalHoursController::class, 'update'])
                    ->name('institutional.exceptions.update');
                Route::delete('institucional/excecoes/{excecao}', [InstitutionalHoursController::class, 'destroy'])
                    ->name('institutional.exceptions.destroy');
                Route::get('institucional/excecoes/impacto', [InstitutionalHoursController::class, 'impact'])
                    ->name('institutional.exceptions.impact');
                // S08: biblioteca de mídia. Os arquivos só saem por estas rotas autenticadas e autorizadas.
                Route::get('midia', [MediaController::class, 'index'])->name('media.index');
                Route::post('midia', [MediaController::class, 'store'])->name('media.store');
                Route::get('midia/{midia}', [MediaController::class, 'show'])->name('media.show');
                Route::patch('midia/{midia}', [MediaController::class, 'update'])->name('media.update');
                Route::delete('midia/{midia}', [MediaController::class, 'destroy'])->name('media.destroy');
                Route::get('midia/{midia}/variantes/{variante}', [MediaController::class, 'variant'])->name('media.variant');
                Route::get('midia/{midia}/original', [MediaController::class, 'original'])->name('media.original');
            });
    });
