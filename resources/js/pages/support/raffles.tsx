import { Form, Head, Link } from '@inertiajs/react';
import ReportController from '@/actions/App/Http/Controllers/Support/ReportController';
import RaffleController from '@/actions/App/Http/Controllers/Support/RaffleController';
import RaffleCorrectionController from '@/actions/App/Http/Controllers/Support/RaffleCorrectionController';

type Raffle = {
    id: number;
    prize_name: string;
    slug: string;
    status: string;
    status_label: string;
    tier_label: string | null;
    modality_label: string | null;
    total_numbers: number | null;
    number_price: string | null;
    company_name: string;
    company_status_label: string;
    published_at: string | null;
    can_correct: boolean;
    open_reports: number;
};

type Props = {
    raffles: Raffle[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
    filter: { status: string | null; q: string };
    statuses: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function SupportRaffles({
    raffles,
    pagination,
    filter,
    statuses,
}: Props) {
    return (
        <>
            <Head title="Suporte: sorteios" />

            <h1>Suporte: sorteios</h1>

            <p>
                <Link href={ReportController.index()}>Fila de denúncias</Link>
            </p>

            <Form {...RaffleController.index.form()}>
                <p>
                    <label htmlFor="q">
                        Buscar por prêmio, endereço ou conta
                    </label>
                    <br />
                    <input id="q" name="q" defaultValue={filter.q} />{' '}
                    <select name="status" defaultValue={filter.status ?? ''}>
                        <option value="">Todos os status</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>{' '}
                    <button type="submit">Filtrar</button>
                </p>
            </Form>

            {raffles.length === 0 && <p>Nenhum sorteio encontrado.</p>}

            <table>
                <tbody>
                    {raffles.map((raffle) => (
                        <tr key={raffle.id}>
                            <td>
                                <strong>{raffle.prize_name}</strong>
                                <br />
                                {raffle.slug}
                            </td>
                            <td>
                                {raffle.company_name} (
                                {raffle.company_status_label})
                                {raffle.open_reports > 0 &&
                                    ` · ${raffle.open_reports} denúncia(s) aberta(s)`}
                            </td>
                            <td>
                                {raffle.status_label}
                                {raffle.tier_label && ` · ${raffle.tier_label}`}
                                {raffle.modality_label &&
                                    ` · ${raffle.modality_label}`}
                                <br />
                                {raffle.total_numbers ?? '-'} números
                                {raffle.number_price &&
                                    ` · R$ ${raffle.number_price} cada`}
                            </td>
                            <td>
                                {raffle.can_correct ? (
                                    <Link
                                        href={RaffleCorrectionController.edit({
                                            raffle: raffle.id,
                                        })}
                                    >
                                        Corrigir
                                    </Link>
                                ) : (
                                    'Sem correção'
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
