<?php

return [
    /*
     * Chave do módulo financeiro (planos 004 e 005). Desligada, as rotas respondem 404 e os itens somem do menu, sem apagar
     * nada: lançamentos, contas e permissões continuam gravados e voltam como estavam ao religar.
     */
    'enabled' => (bool) env('PROSPERA_FINANCE', true),

    // Permissões das telas que a chave esconde, pelo módulo do slug.
    'modules' => [
        'receivables', 'payables', 'card-terminals', 'card-receivables', 'card-bills', 'corporate-cards', 'card-brands',
        'payment-methods', 'banks', 'financial-account-types', 'financial-settings', 'financial-accounts', 'financial-balances',
        'financial-statements', 'financial-transfers', 'opening-balances', 'balance-adjustments', 'financial-periods',
    ],
];
