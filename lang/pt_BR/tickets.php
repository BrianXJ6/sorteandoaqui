<?php

return [
    'statuses' => [
        'reserved' => 'Reservada',
        'under_review' => 'Em validação',
        'paid' => 'Paga',
        'expired' => 'Vencida',
    ],
    'payment_reported' => 'Obrigado! Avisamos o organizador para conferir o pagamento.',
    'invalid_phone' => 'Informe um telefone com DDD, por exemplo (81) 99999-9999.',
    'raffle_not_on_sale' => 'Este sorteio não está no ar.',
    'reserve_by_numbers' => 'Este sorteio é de números fixos: escolha os números que deseja.',
    'reserve_by_quantity' => 'Este sorteio é de cotas aleatórias: informe a quantidade de cotas.',
    'number_out_of_range' => 'O número :number não existe neste sorteio. Os números vão de :first a :last.',
    'not_enough_quotas' => '{0} Não há mais cotas disponíveis neste sorteio.|{1} Só resta :available cota disponível.|[2,*] Só restam :available cotas disponíveis.',
    'reservation_limit_reached' => '{0} Você já tem :reserved em reserva e :underReview em validação, e o limite é de :limit por vez neste sorteio. '
        .'Por isso não dá para reservar mais agora: espere o pagamento ser conferido ou a reserva vencer.'
        .'|[1,*] Você já tem :reserved em reserva e :underReview em validação, e o limite é de :limit por vez neste sorteio. '
        .'Você ainda pode reservar :remaining.',
    'purchase_already_paid' => 'Esta compra já foi paga.',
    'reservation_expired' => 'Esta reserva venceu e os números voltaram a ficar livres. Faça uma nova reserva.',
    'numbers_unavailable' => '{1} O número :numbers não está mais disponível. Escolha outro.|[2,*] Estes números não estão mais disponíveis: :numbers. Escolha outros.',
];
