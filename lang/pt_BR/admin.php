<?php

return [
    'roles' => [
        'admin' => 'Admin',
        'support' => 'Suporte',
        'seller' => 'Vendedor',
    ],
    'company_status' => [
        'reason_required' => 'Informe o motivo: o organizador vai lê-lo.',
        'changed' => 'A conta :company ficou :status.',
    ],
    'audit' => [
        'removed' => '(removido)',
        'purchase' => 'Compra nº :number',
        'system' => 'sistema',
        'export' => [
            'when' => 'Quando',
            'who' => 'Quem',
            'kind' => 'Assunto',
            'event' => 'O que foi feito',
            'subject' => 'Item',
            'detail' => 'Detalhe',
            'before' => 'Antes',
            'after' => 'Depois',
            'reason' => 'Motivo',
        ],
        'kinds' => [
            'company' => 'Contas',
            'raffle' => 'Sorteios',
            'purchase' => 'Compras',
            'receiving_account' => 'Contas de recebimento',
        ],
        'events' => [
            'company' => [
                'updated' => 'Status da conta alterado',
            ],
            'raffle' => [
                'support_correction' => 'Correção de sorteio pelo Suporte',
                'receiving_account_changed' => 'Conta de recebimento do sorteio trocada',
            ],
            'purchase' => [
                'payment_confirmed' => 'Pagamento confirmado',
                'payment_not_found' => 'Pagamento marcado como não encontrado',
                'reservation_released' => 'Reserva liberada pelo organizador',
                'refund_recorded' => 'Estorno registrado',
            ],
            'receiving_account' => [
                'receiving_account_created' => 'Conta de recebimento cadastrada',
                'receiving_account_deleted' => 'Conta de recebimento removida',
                'receiving_account_made_default' => 'Conta de recebimento tornada a padrão',
            ],
        ],
    ],
    'grant_role' => [
        'granted' => 'O papel :role foi dado a :email.',
        'already_has' => ':email já tem o papel :role.',
        'unknown_user' => 'Não existe usuário com o e-mail :email.',
        'unknown_role' => 'O papel :role não existe. Os papéis são: :roles.',
    ],
];
