import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmPaymentController from '@/actions/App/Http/Controllers/Raffles/ConfirmPaymentController';
import CancelRaffleController from '@/actions/App/Http/Controllers/Raffles/CancelRaffleController';
import RaffleSalesController from '@/actions/App/Http/Controllers/Raffles/RaffleSalesController';
import RefundPurchaseController from '@/actions/App/Http/Controllers/Raffles/RefundPurchaseController';
import RegisterRaffleResultController from '@/actions/App/Http/Controllers/Raffles/RegisterRaffleResultController';
import RejectPaymentController from '@/actions/App/Http/Controllers/Raffles/RejectPaymentController';
import ReleaseReservationController from '@/actions/App/Http/Controllers/Raffles/ReleaseReservationController';

type Purchase = {
    id: number;
    buyer_name: string;
    buyer_email: string;
    buyer_phone: string | null;
    status: string;
    status_label: string;
    quantity: number;
    amount: string;
    numbers: string[];
    created_at: string | null;
    reported_at: string | null;
    can_confirm: boolean;
    can_reject: boolean;
    can_release: boolean;
    can_refund: boolean;
};

type Props = {
    company: { name: string; slug: string };
    raffle: {
        id: number;
        prize_name: string;
        is_on_sale: boolean;
        is_cancelled: boolean;
        cancelled_at: string | null;
        can_cancel: boolean;
        public_url: string | null;
        qr_svg: string | null;
    };
    result: {
        winning_number: string;
        winner: { name: string; email: string; phone: string | null };
        drawn_on: string | null;
        draw_note: string | null;
        extra_prizes: {
            label: string;
            name: string;
            winner: {
                name: string;
                email: string;
                phone: string | null;
            } | null;
        }[];
    } | null;
    progress: {
        total: number;
        sold: number;
        held: number;
        available: number;
        percent_sold: number;
        collected: string;
        to_check: number;
    } | null;
    purchases: Purchase[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
    filter: string | null;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function RaffleSales({
    company,
    raffle,
    result,
    progress,
    purchases,
    pagination,
    filter,
}: Props) {
    const target = { company: company.slug, raffle: raffle.id };
    const [winningNumber, setWinningNumber] = useState('');

    return (
        <>
            <Head title="Vendas" />

            <h1>Vendas: {raffle.prize_name}</h1>

            <h2>Compartilhar</h2>
            {raffle.public_url ? (
                <>
                    <p>
                        <a href={raffle.public_url}>{raffle.public_url}</a>{' '}
                        <button
                            type="button"
                            onClick={() =>
                                navigator.clipboard.writeText(
                                    raffle.public_url ?? '',
                                )
                            }
                        >
                            Copiar link
                        </button>
                    </p>
                    {raffle.qr_svg && (
                        <div
                            dangerouslySetInnerHTML={{ __html: raffle.qr_svg }}
                        />
                    )}
                </>
            ) : (
                <p>O link aparece quando o sorteio for publicado.</p>
            )}

            <h2>Resultado</h2>
            {result ? (
                <>
                    <p>
                        Sorteio encerrado. Número sorteado:{' '}
                        <strong>{result.winning_number}</strong>
                    </p>
                    <p>
                        Ganhador: {result.winner.name} · {result.winner.email}
                        {result.winner.phone && ` · ${result.winner.phone}`}
                    </p>
                    {result.drawn_on && (
                        <p>Resultado registrado em {result.drawn_on}</p>
                    )}
                    {result.draw_note && (
                        <p>Como foi sorteado: {result.draw_note}</p>
                    )}
                    {result.extra_prizes.length > 0 && (
                        <>
                            <h3>Prêmios extras</h3>
                            <ul>
                                {result.extra_prizes.map((prize) => (
                                    <li key={prize.label}>
                                        {prize.label} · {prize.name}:{' '}
                                        {prize.winner
                                            ? `${prize.winner.name} · ${prize.winner.email}${prize.winner.phone ? ` · ${prize.winner.phone}` : ''}`
                                            : 'sem ganhador'}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </>
            ) : raffle.is_on_sale ? (
                <Form
                    {...RegisterRaffleResultController.form(target)}
                    onSubmit={(event) => {
                        if (
                            !window.confirm(
                                `Registrar o número ${winningNumber} como sorteado? O sorteio será encerrado e o resultado não poderá ser alterado.`,
                            )
                        ) {
                            event.preventDefault();
                        }
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            <p>
                                Faça o sorteio fora da plataforma e informe aqui
                                o número sorteado.
                            </p>
                            <p>
                                <label htmlFor="winning_number">
                                    Número sorteado
                                </label>
                                <br />
                                <input
                                    id="winning_number"
                                    name="winning_number"
                                    type="number"
                                    min={0}
                                    required
                                    value={winningNumber}
                                    onChange={(event) =>
                                        setWinningNumber(event.target.value)
                                    }
                                />
                                {errors.winning_number && (
                                    <span> {errors.winning_number}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="draw_note">
                                    Como foi sorteado (opcional)
                                </label>
                                <br />
                                <input
                                    id="draw_note"
                                    name="draw_note"
                                    maxLength={500}
                                />
                                {errors.draw_note && (
                                    <span> {errors.draw_note}</span>
                                )}
                            </p>
                            {errors.raffle && <p>{errors.raffle}</p>}
                            <button type="submit" disabled={processing}>
                                Registrar resultado
                            </button>
                        </>
                    )}
                </Form>
            ) : (
                <p>O resultado só pode ser registrado com o sorteio no ar.</p>
            )}

            <h2>Andamento</h2>
            {progress ? (
                <>
                    <progress value={progress.sold} max={progress.total} />
                    <p>
                        {progress.percent_sold}% vendido · {progress.sold}{' '}
                        vendidos · {progress.held} reservados ·{' '}
                        {progress.available} livres · arrecadado R${' '}
                        {progress.collected}
                    </p>
                    <p>
                        <strong>Para conferir: {progress.to_check}</strong>
                    </p>
                </>
            ) : (
                <p>Informe a quantidade de números para ver o andamento.</p>
            )}

            {raffle.is_cancelled && (
                <p>
                    <strong>Sorteio cancelado</strong>
                    {raffle.cancelled_at && ` em ${raffle.cancelled_at}`}. As
                    vendas pararam, os compradores foram avisados e a devolução
                    do dinheiro é entre você e eles: veja quem pagou em
                    &quot;Pagas&quot; abaixo.
                </p>
            )}
            {raffle.can_cancel && (
                <Form
                    {...CancelRaffleController.form(target)}
                    onSubmit={(event) => {
                        if (
                            !window.confirm(
                                `Cancelar o sorteio "${raffle.prize_name}" da empresa ${company.name}? As vendas param para sempre, os compradores são avisados e a devolução do dinheiro de quem já pagou é entre você e eles.`,
                            )
                        ) {
                            event.preventDefault();
                        }
                    }}
                >
                    {({ errors, processing }) => (
                        <p>
                            <button type="submit" disabled={processing}>
                                Cancelar sorteio
                            </button>
                            {errors.raffle && <span> {errors.raffle}</span>}
                        </p>
                    )}
                </Form>
            )}

            <h2>Vendas</h2>
            <p>
                <Link href={RaffleSalesController.index(target)}>Todas</Link>
                {' · '}
                <Link
                    href={RaffleSalesController.index(target, {
                        query: { status: 'under_review' },
                    })}
                >
                    Para conferir
                </Link>
                {' · '}
                <Link
                    href={RaffleSalesController.index(target, {
                        query: { status: 'paid' },
                    })}
                >
                    Pagas
                </Link>
                {filter && ` (filtro: ${filter})`}
            </p>

            {purchases.length === 0 && <p>Nenhuma compra ainda.</p>}

            <table>
                <tbody>
                    {purchases.map((purchase) => (
                        <tr key={purchase.id}>
                            <td>
                                {purchase.buyer_name}
                                <br />
                                {purchase.buyer_email}
                                {purchase.buyer_phone &&
                                    ` · ${purchase.buyer_phone}`}
                            </td>
                            <td>
                                {purchase.status_label}
                                <br />
                                {purchase.quantity}{' '}
                                {purchase.quantity === 1 ? 'número' : 'números'}{' '}
                                · R$ {purchase.amount}
                                {purchase.numbers.length > 0 &&
                                    ` · ${purchase.numbers.join(', ')}`}
                            </td>
                            <td>
                                {purchase.can_confirm && (
                                    <Form
                                        {...ConfirmPaymentController.form({
                                            ...target,
                                            purchase: purchase.id,
                                        })}
                                        onSubmit={(event) => {
                                            if (
                                                !window.confirm(
                                                    'Você conferiu no extrato?',
                                                )
                                            ) {
                                                event.preventDefault();
                                            }
                                        }}
                                    >
                                        <button type="submit">
                                            Marcar como pago
                                        </button>
                                    </Form>
                                )}
                                {purchase.can_reject && (
                                    <Form
                                        {...RejectPaymentController.form({
                                            ...target,
                                            purchase: purchase.id,
                                        })}
                                    >
                                        <button type="submit">
                                            Não encontrei
                                        </button>
                                    </Form>
                                )}
                                {purchase.can_release && (
                                    <Form
                                        {...ReleaseReservationController.form({
                                            ...target,
                                            purchase: purchase.id,
                                        })}
                                    >
                                        <button type="submit">Liberar</button>
                                    </Form>
                                )}
                                {purchase.can_refund && (
                                    <Form
                                        {...RefundPurchaseController.form({
                                            ...target,
                                            purchase: purchase.id,
                                        })}
                                        onSubmit={(event) => {
                                            if (
                                                !window.confirm(
                                                    `Registrar que você devolveu R$ ${purchase.amount} para ${purchase.buyer_name}? A plataforma não move o dinheiro: faça a devolução por PIX antes.`,
                                                )
                                            ) {
                                                event.preventDefault();
                                            }
                                        }}
                                    >
                                        <button type="submit">
                                            Marcar como estornada
                                        </button>
                                    </Form>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <p>
                {pagination.previous_url && (
                    <Link href={pagination.previous_url}>Anterior</Link>
                )}{' '}
                Página {pagination.current_page} de {pagination.last_page}{' '}
                {pagination.next_url && (
                    <Link href={pagination.next_url}>Próxima</Link>
                )}
            </p>
        </>
    );
}
