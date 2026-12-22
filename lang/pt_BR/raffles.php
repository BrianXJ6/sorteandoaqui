<?php

return [
    'draft_saved' => 'Rascunho salvo.',
    'sales' => [
        'payment_confirmed' => 'Pagamento confirmado. Avisamos o comprador por e-mail.',
        'payment_not_found' => 'Marcado como não encontrado. Os números foram liberados e avisamos o comprador.',
        'reservation_released' => 'Reserva liberada. Os números voltaram a ficar livres.',
    ],
    'published' => 'Seu sorteio está no ar.',
    'preview_needs_numbers' => 'Informe a quantidade de números e o valor para ver a pré-visualização do sorteio.',
    'receiving_account_changed' => 'Conta de recebimento do sorteio atualizada.',
    'statuses' => [
        'draft' => 'Rascunho',
        'active' => 'No ar',
        'closed' => 'Encerrado',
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
