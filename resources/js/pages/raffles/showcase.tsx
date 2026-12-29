import { Head, Link } from '@inertiajs/react';

type Props = {
    raffles: {
        prize_name: string;
        organizer: string;
        photo_url: string | null;
        url: string;
        number_price: string;
        modality_label: string | null;
        total_numbers: number;
        available: number;
        percent_sold: number;
        expected_draw_date: string | null;
    }[];
    pagination: {
        current_page: number;
        last_page: number;
        previous_url: string | null;
        next_url: string | null;
    };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Showcase({ raffles, pagination }: Props) {
    return (
        <>
            <Head title="Sorteios no ar">
                <meta
                    name="description"
                    content="Veja os sorteios que estão no ar agora e participe."
                />
            </Head>

            <h1>Sorteios no ar</h1>

            {raffles.length === 0 && (
                <p>Nenhum sorteio no ar agora. Volte em breve.</p>
            )}

            <ul>
                {raffles.map((raffle) => (
                    <li key={raffle.url}>
                        <h2>
                            <a href={raffle.url}>{raffle.prize_name}</a>
                        </h2>
                        {raffle.photo_url && (
                            <img
                                src={raffle.photo_url}
                                alt=""
                                width={160}
                                loading="lazy"
                            />
                        )}
                        <p>
                            Organizado por {raffle.organizer} · R${' '}
                            {raffle.number_price} por número
                            {raffle.modality_label &&
                                ` · ${raffle.modality_label}`}
                        </p>
                        <progress value={raffle.percent_sold} max={100} />
                        <p>
                            {raffle.percent_sold}% vendido · {raffle.available}{' '}
                            de {raffle.total_numbers} livres
                            {raffle.expected_draw_date &&
                                ` · sorteio previsto para ${raffle.expected_draw_date}`}
                        </p>
                        <p>
                            <a href={raffle.url}>Ver o sorteio</a>
                        </p>
                    </li>
                ))}
            </ul>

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
