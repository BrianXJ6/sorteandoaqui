import { Form, Head, Link } from '@inertiajs/react';
import ConfirmPaymentController from '@/actions/App/Http/Controllers/Raffles/ConfirmPaymentController';
import RaffleSalesController from '@/actions/App/Http/Controllers/Raffles/RaffleSalesController';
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
};

type Props = {
    company: { name: string; slug: string };
    raffle: {
        id: number;
        prize_name: string;
        is_on_sale: boolean;
        public_url: string | null;
        qr_svg: string | null;
    };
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
    progress,
    purchases,
    pagination,
    filter,
}: Props) {
    const target = { company: company.slug, raffle: raffle.id };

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
