<?php

return [
    'reasons' => [
        'prize_not_delivered' => 'O prêmio não foi entregue',
        'suspected_scam' => 'Suspeita de golpe',
        'misleading_information' => 'Informação enganosa no sorteio',
        'other' => 'Outro motivo',
    ],
    'statuses' => [
        'open' => 'Aberta',
        'dismissed' => 'Arquivada',
        'escalated' => 'Escalada ao Admin',
    ],
    'decisions' => [
        'dismiss' => 'Arquivar, sem procedência',
        'escalate' => 'Escalar ao Admin',
    ],
    'organizer_mail' => [
        'subject' => 'O sorteio :prize recebeu uma denúncia',
        'greeting' => 'Olá!',
        'intro' => 'Alguém denunciou o seu sorteio :prize pelo motivo: :reason.',
        'next' => 'O Suporte da plataforma vai analisar a denúncia. Você não precisa responder a ela.',
        'advice' => 'Enquanto isso, confira as vendas e fale com os compradores que esperam resposta, porque a maior parte das denúncias vem de quem não conseguiu falar com o organizador.',
        'action' => 'Ver as vendas',
    ],
    'reporter_mail' => [
        'subject' => 'Sua denúncia foi analisada',
        'greeting' => 'Olá!',
        'intro' => 'O Suporte analisou a sua denúncia sobre o sorteio :prize.',
        'dismissed' => 'Com o que temos, não encontramos motivo para agir sobre esse sorteio. Se você tiver novas informações, envie outra denúncia.',
        'escalated' => 'Encaminhamos o caso à administração da plataforma, que decide as providências.',
        'privacy' => 'Por privacidade, não detalhamos o que foi analisado nem o que será feito com a conta do organizador.',
        'not_you' => 'Se não foi você quem fez esta denúncia, pode ignorar este e-mail: alguém pode ter usado o seu endereço.',
    ],
    'sent' => 'Denúncia enviada. O Suporte vai analisar. Obrigado por avisar.',
    'reviewed' => 'Denúncia analisada.',
    'not_reportable' => 'Este sorteio não está disponível para denúncia.',
    'already_reviewed' => 'Esta denúncia já foi analisada.',
];
