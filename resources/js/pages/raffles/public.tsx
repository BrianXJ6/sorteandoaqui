import { Head } from '@inertiajs/react';

type NumberState = 'free' | 'reserved' | 'under_review' | 'sold';

type Props = {
    raffle: {
        slug: string;
        prize_name: string;
        description: string | null;
        organizer: string;
        number_price: string;
        modality: 'fixed_numbers' | 'random_quotas';
        progress: {
            total: number;
            sold: number;
            held: number;
            available: number;
            percent_sold: number;
        };
        numbers: { number: number; label: string; state: NumberState }[] | null;
        shortcuts: { quantity: number; amount: string }[] | null;
        rules: {
            reservation_expiry_hours: number;
            max_simultaneous_reservations: number;
        };
        expected_draw_date: string | null;
    };
    preview: boolean;
};

const stateLabels: Record<NumberState, string> = {
    free: 'livre',
    reserved: 'reservado',
    under_review: 'em validação',
    sold: 'vendido',
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function PublicRaffle({ raffle, preview }: Props) {
    return (
        <>
            <Head title={raffle.prize_name} />

            {preview && (
                <p>
                    <strong>Pré-visualização:</strong> é assim que o comprador
                    vai ver este sorteio.
                </p>
            )}

            <h1>{raffle.prize_name}</h1>
            <p>R$ {raffle.number_price} por número</p>

            <h2>Andamento</h2>
            <progress
                value={raffle.progress.sold}
                max={raffle.progress.total}
            />
            <p>
                {raffle.progress.percent_sold}% vendido · {raffle.progress.sold}{' '}
                vendidos · {raffle.progress.held} reservados ·{' '}
                {raffle.progress.available} livres
            </p>

            <h2>Participar</h2>
            {raffle.numbers !== null && (
                <ul>
                    {raffle.numbers.map((number) => (
                        <li key={number.number}>
                            {number.label} ({stateLabels[number.state]})
                        </li>
                    ))}
                </ul>
            )}
            {raffle.shortcuts !== null && (
                <ul>
                    {raffle.shortcuts.map((shortcut) => (
                        <li key={shortcut.quantity}>
                            +{shortcut.quantity} cotas: R$ {shortcut.amount}
                        </li>
                    ))}
                </ul>
            )}

            <h2>Prêmios</h2>
            <p>{raffle.prize_name}</p>

            <h2>Sobre</h2>
            {raffle.description && <p>{raffle.description}</p>}
            <p>Organizado por {raffle.organizer}</p>
            <p>
                A reserva fica garantida por{' '}
                {raffle.rules.reservation_expiry_hours} hora(s). Cada pessoa
                pode reservar até {raffle.rules.max_simultaneous_reservations}{' '}
                por vez.
            </p>
            <p>
                {raffle.expected_draw_date
                    ? `Data prevista do sorteio: ${raffle.expected_draw_date}`
                    : 'Esse sorteio não tem uma data prevista de sorteio.'}
            </p>
        </>
    );
}
