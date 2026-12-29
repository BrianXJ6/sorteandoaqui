<?php

return [
    'statuses' => [
        'active' => 'Ativa',
        'suspended' => 'Suspensa',
        'blocked' => 'Bloqueada',
    ],
    'status_mail' => [
        'greeting' => 'Olá!',
        'reason' => 'Motivo informado: :reason',
        'action' => 'Abrir a empresa',
        'suspended' => [
            'subject' => 'A empresa :company foi suspensa',
            'intro' => 'A conta da empresa :company foi suspensa pela plataforma.',
            'effect' => 'Enquanto durar a suspensão, os sorteios ficam indisponíveis para o público e nenhuma venda nova é feita. Para entender o motivo ou pedir a reativação, fale com o suporte da plataforma.',
        ],
        'blocked' => [
            'subject' => 'A empresa :company foi bloqueada',
            'intro' => 'A conta da empresa :company foi bloqueada pela plataforma.',
            'effect' => 'Enquanto durar o bloqueio, os sorteios ficam indisponíveis para o público e nenhuma venda nova é feita. Para entender o motivo, fale com o suporte da plataforma.',
        ],
        'active' => [
            'subject' => 'A empresa :company foi reativada',
            'intro' => 'A conta da empresa :company foi reativada pela plataforma.',
            'effect' => 'Os sorteios voltam a aparecer para o público e as vendas podem continuar.',
        ],
    ],
    'team' => [
        'invited' => 'Convite enviado.',
        'invitation_revoked' => 'Convite cancelado.',
        'member_removed' => 'Colaborador removido.',
        'accepted' => 'Você agora faz parte desta empresa.',
        'already_member' => 'Esta pessoa já faz parte da empresa.',
        'too_many_members' => 'A empresa já tem o máximo de 5 pessoas, contando os convites em aberto.',
        'invitation_not_usable' => 'Este convite não vale mais: ele venceu, já foi usado ou foi cancelado. Peça um novo ao dono da empresa.',
        'invitation_for_another_email' => 'Este convite foi enviado para outro e-mail. Entre com a conta desse e-mail para aceitar.',
        'email_not_verified' => 'Confirme o seu e-mail antes de aceitar o convite.',
        'cannot_remove_member' => 'O dono da empresa não pode ser removido, e só dá para remover quem é colaborador dela.',
        'mail' => [
            'subject' => ':company convidou você para colaborar',
            'greeting' => 'Olá!',
            'intro' => ':inviter convidou você para ajudar a cuidar dos sorteios de :company.',
            'valid' => 'O convite vale por :days dias e só funciona para este e-mail.',
            'action' => 'Ver o convite',
        ],
    ],
    'profile' => [
        'updated' => 'Perfil da empresa atualizado.',
    ],
];
