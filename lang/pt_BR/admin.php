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
    'grant_role' => [
        'granted' => 'O papel :role foi dado a :email.',
        'already_has' => ':email já tem o papel :role.',
        'unknown_user' => 'Não existe usuário com o e-mail :email.',
        'unknown_role' => 'O papel :role não existe. Os papéis são: :roles.',
    ],
];
