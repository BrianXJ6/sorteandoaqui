<?php

return [
    'draft_saved' => 'Rascunho salvo.',
    'not_cancellable' => 'Só um sorteio que está no ar pode ser cancelado: o rascunho ainda não foi publicado e o encerrado já tem o resultado declarado.',
    'mail' => [
        'time_cap' => [
            'subject' => 'O sorteio :prize será cancelado em :days dias se não tiver resultado',
            'greeting' => 'Olá!',
            'limit' => 'Todo sorteio tem um prazo máximo de seis meses no ar. O sorteio :prize chega a esse limite em :date.',
            'consequence' => 'Se até lá o resultado não tiver sido registrado, ele será cancelado automaticamente, os compradores serão avisados e a devolução do dinheiro de quem pagou fica entre você e eles.',
            'act' => 'Registre o resultado ou cancele você mesmo antes dessa data.',
            'action' => 'Ver as vendas',
        ],
        'cancelled' => [
            'subject' => 'O sorteio :prize foi cancelado',
            'greeting' => 'Olá, :name!',
            'cancelled' => 'O organizador, :organizer, cancelou o sorteio :prize.',
            'refund' => 'Se você já pagou, fale com :organizer para combinar a devolução do valor: o pagamento foi feito direto a quem organizou o sorteio, então é com essa pessoa que o dinheiro volta.',
            'action' => 'Ver minha compra',
        ],
        'won' => [
            'subject' => 'Você ganhou o sorteio :prize!',
            'greeting' => 'Parabéns, :name!',
            'drawn' => 'O número :number foi o sorteado no sorteio :prize, e ele está na sua compra.',
            'organizer' => 'Fale com o organizador, :organizer, para combinar a entrega do prêmio.',
            'action' => 'Ver minha compra',
        ],
    ],
    'sales' => [
        'payment_confirmed' => 'Pagamento confirmado. Avisamos o comprador por e-mail.',
        'cancelled' => 'Sorteio cancelado. Avisamos os compradores por e-mail.',
        'result_registered' => 'Resultado registrado e sorteio encerrado. Avisamos o ganhador por e-mail.',
        'payment_not_found' => 'Marcado como não encontrado. Os números foram liberados e avisamos o comprador.',
        'reservation_released' => 'Reserva liberada. Os números voltaram a ficar livres.',
    ],
    'result_already_registered' => 'O resultado deste sorteio já foi registrado e não pode mais ser alterado.',
    'winning_number_not_sold' => 'O número :number não foi vendido. O sorteio é externo: se ele tem uma regra para número não vendido, como "vale o próximo", aplique-a por fora e informe o número vencedor.',
    'winning_number_not_paid' => 'O número :number está reservado, mas o pagamento ainda não foi confirmado. Dê baixa nas vendas e registre o resultado de novo.',
    'published' => 'Seu sorteio está no ar.',
    'preview_needs_numbers' => 'Informe a quantidade de números e o valor para ver a pré-visualização do sorteio.',
    'receiving_account_changed' => 'Conta de recebimento do sorteio atualizada.',
    'statuses' => [
        'draft' => 'Rascunho',
        'active' => 'No ar',
        'closed' => 'Encerrado',
        'cancelled' => 'Cancelado',
    ],
    'tiers' => [
        'free' => 'Grátis',
        'basic' => 'Básica',
        'advanced' => 'Avançada',
    ],
    'modalities' => [
        'fixed_numbers' => 'Números fixos (o comprador escolhe os números)',
        'random_quotas' => 'Cotas aleatórias (o sistema atribui os números)',
    ],
    'number_price_out_of_range' => 'O valor por número deve ficar entre R$ 0,01 e R$ 10.000,00.',
    'correction' => [
        'done' => 'Correção registrada na auditoria.',
    ],
    'correction_reason_required' => 'Informe o motivo da correção: ele fica registrado na auditoria.',
    'raffle_not_correctable' => 'Só um sorteio que está no ar pode ser corrigido pelo atendimento. O rascunho o organizador edita, e o sorteio encerrado não muda mais.',
    'correction_changes_structure' => 'Esta correção mudaria a faixa ou a modalidade do sorteio, o que só o organizador pode fazer antes de publicar. Mantenha a quantidade e o valor na mesma faixa.',
    'total_numbers_below_used' => 'A quantidade não pode ficar abaixo de :minimum, porque já há números reservados ou vendidos até aí.',
    'fields_locked' => 'Este campo não pode mais ser alterado depois que o sorteio é publicado.',
    'modality_not_allowed' => 'Esta modalidade não é permitida para a quantidade de números e o valor informados. '
        .'O sorteio grátis só tem números fixos, e acima de 100 números só existem cotas aleatórias.',
    'receiving_account_not_in_company' => 'Escolha uma das contas de recebimento da empresa.',
    'numbers_not_set' => 'Informe a quantidade de números e o valor antes de definir as regras de reserva.',
    'raffle_already_published' => 'Este sorteio já foi publicado.',
    'raffle_incomplete' => 'Informe a quantidade de números e o valor do sorteio antes de publicar.',
    'minimum_profile_incomplete' => 'Cadastre uma conta de recebimento antes de publicar um sorteio.',
    'activation_fee_required' => 'Este sorteio precisa da taxa de ativação para ser publicado, e ela ainda não está disponível. '
        .'Só o sorteio grátis, de até R$ 1.000 e até 10 números, é publicado direto.',
    'free_raffle_already_active' => 'Você já tem um sorteio grátis no ar. Só é possível ter um por vez.',
    'free_raffle_monthly_limit_reached' => 'Você já publicou :limit sorteios grátis neste mês. O limite zera no dia 1.',
    'reservation_limit_above_total' => 'O limite de reservas não pode ser maior que a quantidade de números do sorteio.',
];
