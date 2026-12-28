<?php

return [
    'pix_key_types' => [
        'cpf' => 'CPF',
        'cnpj' => 'CNPJ',
        'phone' => 'Celular',
        'email' => 'E-mail',
        'random' => 'Chave aleatória',
    ],
    'activation' => [
        'description' => 'Taxa de ativação de sorteio',
    ],
    'gateway' => [
        'unavailable' => 'Não foi possível falar com o serviço de pagamento agora. Tente de novo em instantes.',
    ],
    'receiving_accounts' => [
        'created' => 'Conta de recebimento cadastrada.',
        'default_changed' => 'Conta padrão atualizada.',
        'deleted' => 'Conta de recebimento removida.',
        'in_use' => 'Esta conta recebe o dinheiro de um sorteio que está no ar e não pode ser removida.',
        'pix_key_already_registered' => 'Esta chave Pix já está cadastrada em uma das contas de recebimento.',
        'invalid_pix_key' => [
            'cpf' => 'Informe um CPF válido.',
            'cnpj' => 'Informe um CNPJ válido.',
            'phone' => 'Informe um celular válido, com DDD.',
            'email' => 'Informe um e-mail válido, com até 77 caracteres.',
            'random' => 'Informe uma chave aleatória válida, no formato 123e4567-e12b-12d1-a456-426655440000.',
        ],
    ],
];
