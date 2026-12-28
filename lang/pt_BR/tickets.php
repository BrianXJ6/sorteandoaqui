<?php

return [
    'statuses' => [
        'reserved' => 'Reservada',
        'under_review' => 'Em validação',
        'paid' => 'Paga',
        'expired' => 'Vencida',
        'released' => 'Liberada pelo organizador',
        'refunded' => 'Estornada',
    ],
    'payment_reported' => 'Obrigado! Avisamos o organizador para conferir o pagamento.',
    'invalid_phone' => 'Informe um telefone com DDD, por exemplo (81) 99999-9999.',
    'recovery_requested' => 'Se houver compras com este e-mail, enviamos os links agora. Confira também a caixa de spam.',
    'mail' => [
        'greeting' => 'Olá, :name!',
        'refunded' => [
            'subject' => 'O estorno da sua compra no sorteio :prize foi registrado',
            'greeting' => 'Olá, :name!',
            'recorded' => 'O organizador, :organizer, registrou o estorno de R$ :amount da sua compra no sorteio :prize.',
            'not_received' => 'Se o dinheiro ainda não chegou, fale com o organizador: a devolução é feita por ele, e a plataforma não movimenta o dinheiro.',
            'action' => 'Ver minha compra',
        ],
        'reserved' => [
            'subject' => 'Sua reserva no sorteio :prize',
            'summary' => '{1} Você reservou 1 número no sorteio :prize, no valor de R$ :amount.|[2,*] Você reservou :quantity números no sorteio :prize, no valor de R$ :amount.',
            'deadline' => 'Pague por Pix até :deadline. Depois disso a reserva vence e os números voltam a ficar livres.',
            'action' => 'Ver minha reserva e pagar',
            'keep' => 'Guarde este e-mail: o botão acima é o seu acesso à compra.',
        ],
        'not_found' => [
            'subject' => 'Não encontramos o seu pagamento: sorteio :prize',
            'body' => 'O organizador do sorteio :prize, :organizer, não encontrou o pagamento da sua compra, e os números voltaram a ficar livres.',
            'help' => 'Se você pagou, fale com o organizador e mostre o comprovante. Se ainda quiser participar, é só fazer uma nova reserva.',
            'action' => 'Ver o sorteio',
        ],
        'reminder' => [
            'subject' => '{1} Você tem 1 pagamento para conferir|[2,*] Você tem :count pagamentos para conferir',
            'greeting' => 'Olá!',
            'intro' => 'Estes compradores avisaram que pagaram e estão esperando você conferir no extrato. Os números deles ficam guardados até você responder.',
            'line' => '{1} 1 pagamento para conferir|[2,*] :count pagamentos para conferir',
            'outro' => 'Em cada sorteio, marque como pago o que você encontrou no extrato e use "não encontrei" no que não achou.',
        ],
        'recovered' => [
            'subject' => 'Os links das suas compras',
            'greeting' => 'Olá!',
            'intro' => 'Você pediu os links das suas compras de sorteios. Escolha a que você procura:',
            'ignore' => 'Se não foi você quem pediu, ignore este e-mail: ninguém tem acesso às suas compras só por saber o seu e-mail.',
        ],
        'paid' => [
            'subject' => 'Pagamento confirmado: sorteio :prize',
            'confirmed' => 'O organizador confirmou o seu pagamento no sorteio :prize.',
            'numbers' => '{1} Seu número: :numbers.|[2,*] Seus números: :numbers.',
            'action' => 'Ver meus bilhetes',
            'luck' => 'Boa sorte!',
        ],
    ],
    'raffle_not_on_sale' => 'Este sorteio não está no ar.',
    'reserve_by_numbers' => 'Este sorteio é de números fixos: escolha os números que deseja.',
    'reserve_by_quantity' => 'Este sorteio é de cotas aleatórias: informe a quantidade de cotas.',
    'number_out_of_range' => 'O número :number não existe neste sorteio. Os números vão de :first a :last.',
    'not_enough_quotas' => '{0} Não há mais cotas disponíveis neste sorteio.|{1} Só resta :available cota disponível.|[2,*] Só restam :available cotas disponíveis.',
    'reservation_limit_reached' => '{0} Você já tem :reserved em reserva e :underReview em validação, e o limite é de :limit por vez neste sorteio. '
        .'Por isso não dá para reservar mais agora: espere o pagamento ser conferido ou a reserva vencer.'
        .'|[1,*] Você já tem :reserved em reserva e :underReview em validação, e o limite é de :limit por vez neste sorteio. '
        .'Você ainda pode reservar :remaining.',
    'purchase_was_refunded' => 'O estorno desta compra já foi registrado.',
    'purchase_cannot_be_refunded' => 'Só dá para estornar uma compra paga de um sorteio que está no ar ou foi cancelado. Depois do resultado, a compra não se desfaz.',
    'purchase_already_paid' => 'Esta compra já foi paga.',
    'reservation_released' => 'O organizador liberou esta reserva e os números voltaram a ficar livres. Se você pagou, fale com ele; para participar de novo, faça uma nova reserva.',
    'purchase_cannot_be_released' => 'Só dá para liberar uma reserva que ainda não foi paga. Se o comprador avisou que pagou e você não achou o pagamento, use "não encontrei".',
    'payment_not_reported' => 'O comprador ainda não avisou que pagou. Se quiser soltar os números dele, use "liberar".',
    'reservation_expired' => 'Esta reserva venceu e os números voltaram a ficar livres. Faça uma nova reserva.',
    'numbers_unavailable' => '{1} O número :numbers não está mais disponível. Escolha outro.|[2,*] Estes números não estão mais disponíveis: :numbers. Escolha outros.',
];
