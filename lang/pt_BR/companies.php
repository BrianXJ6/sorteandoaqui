<?php

return [
    'statuses' => [
        'active' => 'Ativa',
        'suspended' => 'Suspensa',
        'blocked' => 'Bloqueada',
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
