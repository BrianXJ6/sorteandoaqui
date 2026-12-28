import { Form, Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ReportPaymentController from '@/actions/App/Http/Controllers/Tickets/ReportPaymentController';

type Props = {
    purchase: {
        token: string;
        buyer_name: string;
        status:
            | 'reserved'
            | 'under_review'
            | 'paid'
            | 'expired'
            | 'released'
            | 'refunded';
        status_label: string;
        quantity: number;
        amount: string;
        expires_at: string | null;
        raffle: {
            prize_name: string;
            organizer: string;
            public_url: string;
            is_cancelled: boolean;
            result: {
                winning_number: string;
                winner: string;
                drawn_on: string | null;
                draw_note: string | null;
                won: boolean;
                extra_prizes_won: string[];
            } | null;
        };
        numbers: string[];
        numbers_after_payment: boolean;
        payment_paused: boolean;
    };
    payment: {
        amount: string;
        organizer: string;
        copy_paste: string;
        qr_svg: string;
    } | null;
};

function useCountdown(expiresAt: string | null): string | null {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 1000);

        return () => clearInterval(timer);
    }, []);

    if (expiresAt === null) {
        return null;
    }

    const seconds = Math.max(
        0,
        Math.floor((new Date(expiresAt).getTime() - now) / 1000),
    );
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
}

// Provisional screen: raw markup to prove the flow until the design exists.
export default function ShowPurchase({ purchase, payment }: Props) {
    const countdown = useCountdown(
        purchase.status === 'reserved' ? purchase.expires_at : null,
    );

    return (
        <>
            <Head title="Sua compra" />

            <h1>{purchase.raffle.prize_name}</h1>
            <p>Organizado por {purchase.raffle.organizer}</p>
            <p>
                Olá, {purchase.buyer_name}. Estado da compra:{' '}
                <strong>{purchase.status_label}</strong>
            </p>

            {countdown && <p>Sua reserva vale por mais {countdown}.</p>}

            {purchase.status === 'under_review' && (
                <p>
                    Avisamos o organizador. Assim que ele conferir o pagamento,
                    você recebe a confirmação por e-mail.
                </p>
            )}

            {purchase.status === 'expired' && (
                <p>
                    Esta reserva venceu e os números voltaram a ficar livres.{' '}
                    <a href={purchase.raffle.public_url}>Ver o sorteio</a>
                </p>
            )}

            {purchase.status === 'released' && (
                <p>
                    O organizador liberou esta reserva e os números voltaram a
                    ficar livres. Se você pagou, fale com ele.{' '}
                    <a href={purchase.raffle.public_url}>Ver o sorteio</a>
                </p>
            )}

            {purchase.status === 'refunded' && (
                <p>
                    O organizador registrou o estorno desta compra. Se o
                    dinheiro ainda não chegou, fale com ele,{' '}
                    {purchase.raffle.organizer}: a devolução é feita por ele.{' '}
                    <a href={purchase.raffle.public_url}>Ver o sorteio</a>
                </p>
            )}

            {purchase.raffle.result && (
                <>
                    <h2>Resultado do sorteio</h2>
                    <p>
                        Número sorteado:{' '}
                        <strong>{purchase.raffle.result.winning_number}</strong>
                    </p>
                    {purchase.raffle.result.won ? (
                        <p>
                            <strong>Parabéns, você ganhou!</strong> Fale com o
                            organizador, {purchase.raffle.organizer}, para
                            combinar a entrega do prêmio.
                        </p>
                    ) : (
                        <p>Ganhador: {purchase.raffle.result.winner}</p>
                    )}
                    {purchase.raffle.result.draw_note && (
                        <p>
                            Como foi sorteado:{' '}
                            {purchase.raffle.result.draw_note}
                        </p>
                    )}
                    {purchase.raffle.result.extra_prizes_won.length > 0 && (
                        <>
                            <p>
                                <strong>
                                    Você também ganhou prêmios extras:
                                </strong>
                            </p>
                            <ul>
                                {purchase.raffle.result.extra_prizes_won.map(
                                    (name) => (
                                        <li key={name}>{name}</li>
                                    ),
                                )}
                            </ul>
                            <p>
                                Fale com o organizador,{' '}
                                {purchase.raffle.organizer}, para combinar a
                                entrega.
                            </p>
                        </>
                    )}
                </>
            )}

            <h2>
                {purchase.quantity}{' '}
                {purchase.quantity === 1 ? 'número' : 'números'} · R${' '}
                {purchase.amount}
            </h2>

            {purchase.numbers_after_payment ? (
                <p>
                    Os números das suas cotas são sorteados pelo sistema e
                    aparecem aqui depois que o pagamento for confirmado.
                </p>
            ) : (
                <ul>
                    {purchase.numbers.map((number) => (
                        <li key={number}>{number}</li>
                    ))}
                </ul>
            )}

            {purchase.raffle.is_cancelled && (
                <p>
                    <strong>Sorteio cancelado.</strong> O organizador cancelou
                    este sorteio. Se você pagou, fale com{' '}
                    {purchase.raffle.organizer} para combinar a devolução do
                    valor.
                </p>
            )}

            {purchase.payment_paused && (
                <p>
                    <strong>Pagamento suspenso.</strong> O organizador deste
                    sorteio está temporariamente indisponível. Não faça o
                    pagamento agora.
                </p>
            )}

            {payment && (
                <>
                    <h2>Pague por Pix: R$ {payment.amount}</h2>
                    <div dangerouslySetInnerHTML={{ __html: payment.qr_svg }} />
                    <p>Ou use o Pix copia e cola:</p>
                    <textarea readOnly value={payment.copy_paste} rows={4} />
                    <p>
                        <button
                            type="button"
                            onClick={() =>
                                navigator.clipboard.writeText(
                                    payment.copy_paste,
                                )
                            }
                        >
                            Copiar
                        </button>
                    </p>

                    <Form
                        {...ReportPaymentController.form({
                            purchase: purchase.token,
                        })}
                    >
                        {({ errors, processing }) => (
                            <>
                                <button type="submit" disabled={processing}>
                                    Já paguei
                                </button>
                                {errors.purchase && <p>{errors.purchase}</p>}
                            </>
                        )}
                    </Form>
                </>
            )}
        </>
    );
}
