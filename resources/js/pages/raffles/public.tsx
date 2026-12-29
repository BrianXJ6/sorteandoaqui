import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import RaffleReportController from '@/actions/App/Http/Controllers/Raffles/RaffleReportController';
import ReservationController from '@/actions/App/Http/Controllers/Raffles/ReservationController';
import { recover } from '@/routes/purchases';

type NumberState = 'free' | 'reserved' | 'under_review' | 'sold';

type Props = {
    raffle: {
        slug: string;
        status: 'draft' | 'active' | 'closed' | 'cancelled' | 'unavailable';
        prize_name: string;
        description: string | null;
        photos: string[];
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
        shortcuts:
            | {
                  quantity: number;
                  amount: string;
                  full_amount: string | null;
                  is_promotion: boolean;
              }[]
            | null;
        rules: {
            reservation_expiry_hours: number;
            max_simultaneous_reservations: number;
        };
        expected_draw_date: string | null;
        result: {
            winning_number: string;
            winner: string;
            drawn_on: string | null;
            draw_note: string | null;
        } | null;
        extra_prizes: {
            bonus_reveal: string;
            bonus: { number: string; name: string; winner: string | null }[];
            bonus_hidden: number;
            ranking: {
                position: number;
                name: string;
                winner: string | null;
            }[];
        } | null;
    };
    preview: boolean;
    reportReasons: { value: string; label: string }[];
};

const stateLabels: Record<NumberState, string> = {
    free: 'livre',
    reserved: 'reservado',
    under_review: 'em validação',
    sold: 'vendido',
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function PublicRaffle({
    raffle,
    preview,
    reportReasons,
}: Props) {
    const [quantity, setQuantity] = useState('');
    const closed = raffle.status === 'closed';
    const unavailable = raffle.status === 'unavailable';
    const cancelled = raffle.status === 'cancelled';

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
            {raffle.photos.length > 0 && (
                <p>
                    {raffle.photos.map((url) => (
                        <img
                            key={url}
                            src={url}
                            alt={`Foto do prêmio: ${raffle.prize_name}`}
                            width={240}
                            loading="lazy"
                        />
                    ))}
                </p>
            )}
            <p>R$ {raffle.number_price} por número</p>

            {cancelled && (
                <p>
                    <strong>Sorteio cancelado pelo organizador.</strong> Não é
                    mais possível participar.
                </p>
            )}
            {unavailable && (
                <p>
                    <strong>Sorteio temporariamente indisponível.</strong> Não é
                    possível participar agora.
                </p>
            )}
            {closed && (
                <p>
                    <strong>Sorteio encerrado.</strong> Não é mais possível
                    participar.
                </p>
            )}
            {raffle.result && (
                <>
                    <h2>Resultado</h2>
                    <p>
                        Número sorteado:{' '}
                        <strong>{raffle.result.winning_number}</strong>
                    </p>
                    <p>Ganhador: {raffle.result.winner}</p>
                    {raffle.result.drawn_on && (
                        <p>Resultado registrado em {raffle.result.drawn_on}</p>
                    )}
                    {raffle.result.draw_note && (
                        <p>Como foi sorteado: {raffle.result.draw_note}</p>
                    )}
                </>
            )}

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

            {!closed && !unavailable && !cancelled && <h2>Participar</h2>}
            {raffle.numbers !== null && preview && (
                <ul>
                    {raffle.numbers.map((number) => (
                        <li key={number.number}>
                            {number.label} ({stateLabels[number.state]})
                        </li>
                    ))}
                </ul>
            )}
            {raffle.shortcuts !== null && preview && (
                <ul>
                    {raffle.shortcuts.map((shortcut) => (
                        <li key={shortcut.quantity}>
                            +{shortcut.quantity} cotas: R$ {shortcut.amount}
                            {shortcut.is_promotion &&
                                ` (promoção, de R$ ${shortcut.full_amount})`}
                        </li>
                    ))}
                </ul>
            )}

            {!preview && !closed && !unavailable && !cancelled && (
                <Form {...ReservationController.store.form(raffle.slug)}>
                    {({ errors, processing }) => (
                        <>
                            {raffle.numbers !== null && (
                                <fieldset>
                                    <legend>Escolha seus números</legend>
                                    {raffle.numbers.map((number) => (
                                        <label key={number.number}>
                                            <input
                                                type="checkbox"
                                                name="numbers[]"
                                                value={number.number}
                                                disabled={
                                                    number.state !== 'free'
                                                }
                                            />{' '}
                                            {number.label} (
                                            {stateLabels[number.state]}){' '}
                                        </label>
                                    ))}
                                </fieldset>
                            )}
                            {errors.numbers && <p>{errors.numbers}</p>}

                            {raffle.shortcuts !== null && (
                                <>
                                    <p>
                                        {raffle.shortcuts.map((shortcut) => (
                                            <button
                                                type="button"
                                                key={shortcut.quantity}
                                                onClick={() =>
                                                    setQuantity(
                                                        String(
                                                            shortcut.quantity,
                                                        ),
                                                    )
                                                }
                                            >
                                                +{shortcut.quantity} cotas: R${' '}
                                                {shortcut.amount}
                                                {shortcut.is_promotion &&
                                                    ` (promoção, de R$ ${shortcut.full_amount})`}
                                            </button>
                                        ))}
                                    </p>
                                    <p>
                                        <label htmlFor="quantity">
                                            Quantidade de cotas
                                        </label>
                                        <br />
                                        <input
                                            id="quantity"
                                            name="quantity"
                                            type="number"
                                            min={1}
                                            value={quantity}
                                            onChange={(event) =>
                                                setQuantity(event.target.value)
                                            }
                                        />
                                    </p>
                                </>
                            )}
                            {errors.quantity && <p>{errors.quantity}</p>}

                            <p>
                                <label htmlFor="buyer_name">Seu nome</label>
                                <br />
                                <input
                                    id="buyer_name"
                                    name="buyer_name"
                                    maxLength={100}
                                    required
                                />
                                {errors.buyer_name && (
                                    <span> {errors.buyer_name}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="buyer_email">Seu e-mail</label>
                                <br />
                                <input
                                    id="buyer_email"
                                    name="buyer_email"
                                    type="email"
                                    required
                                />
                                {errors.buyer_email && (
                                    <span> {errors.buyer_email}</span>
                                )}
                            </p>
                            <p>
                                <label htmlFor="buyer_phone">
                                    Telefone (opcional)
                                </label>
                                <br />
                                <input id="buyer_phone" name="buyer_phone" />
                                {errors.buyer_phone && (
                                    <span> {errors.buyer_phone}</span>
                                )}
                            </p>

                            {errors.reservation && <p>{errors.reservation}</p>}
                            {errors.raffle && <p>{errors.raffle}</p>}

                            <button type="submit" disabled={processing}>
                                Participar
                            </button>
                        </>
                    )}
                </Form>
            )}

            {!preview && (
                <p>
                    Já comprou?{' '}
                    <Link href={recover()}>Reenviar meus bilhetes</Link>
                </p>
            )}

            <h2>Prêmios</h2>
            <p>Sorteio principal: {raffle.prize_name}</p>

            {raffle.extra_prizes && (
                <>
                    {(raffle.extra_prizes.bonus.length > 0 ||
                        raffle.extra_prizes.bonus_hidden > 0) && (
                        <>
                            <h3>Cotas premiadas</h3>
                            <p>
                                Quem comprar uma cota premiada ganha o prêmio,
                                além de concorrer ao sorteio principal.
                            </p>
                            <ul>
                                {raffle.extra_prizes.bonus.map((bonus) => (
                                    <li key={bonus.number}>
                                        Número {bonus.number}: {bonus.name} ·{' '}
                                        {bonus.winner
                                            ? `ganhou ${bonus.winner}`
                                            : raffle.status === 'closed'
                                              ? 'não foi vendido'
                                              : 'já foi vendido'}
                                    </li>
                                ))}
                            </ul>
                            {raffle.extra_prizes.bonus_hidden > 0 && (
                                <p>
                                    {raffle.extra_prizes.bonus_hidden} cota(s)
                                    premiada(s) ainda escondida(s)
                                    {raffle.extra_prizes.bonus_reveal ===
                                    'at_close'
                                        ? ', reveladas só no encerramento.'
                                        : ', reveladas quando forem vendidas.'}
                                </p>
                            )}
                        </>
                    )}
                    {raffle.extra_prizes.ranking.length > 0 && (
                        <>
                            <h3>Ranking de compradores</h3>
                            <p>
                                Quem comprar mais números pagos ganha. O ranking
                                é apurado no encerramento.
                            </p>
                            <ol>
                                {raffle.extra_prizes.ranking.map((place) => (
                                    <li key={place.position}>
                                        {place.position}º lugar: {place.name}
                                        {place.winner &&
                                            ` · ganhou ${place.winner}`}
                                    </li>
                                ))}
                            </ol>
                        </>
                    )}
                </>
            )}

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

            {!preview && (
                <details>
                    <summary>Denunciar este sorteio</summary>
                    <Form {...RaffleReportController.store.form(raffle.slug)}>
                        {({ errors, processing }) => (
                            <>
                                <p>
                                    <label htmlFor="report_reason">
                                        Motivo
                                    </label>
                                    <br />
                                    <select
                                        id="report_reason"
                                        name="reason"
                                        defaultValue=""
                                    >
                                        <option value="" disabled>
                                            Escolha
                                        </option>
                                        {reportReasons.map((reason) => (
                                            <option
                                                key={reason.value}
                                                value={reason.value}
                                            >
                                                {reason.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.reason && (
                                        <span> {errors.reason}</span>
                                    )}
                                </p>
                                <p>
                                    <label htmlFor="report_message">
                                        O que aconteceu
                                    </label>
                                    <br />
                                    <textarea
                                        id="report_message"
                                        name="message"
                                        rows={4}
                                        cols={50}
                                        maxLength={1000}
                                    />
                                    {errors.message && (
                                        <span> {errors.message}</span>
                                    )}
                                </p>
                                <p>
                                    <label htmlFor="report_email">
                                        Seu e-mail (opcional, só o Suporte vê)
                                    </label>
                                    <br />
                                    <input
                                        id="report_email"
                                        name="reporter_email"
                                        type="email"
                                    />
                                    {errors.reporter_email && (
                                        <span> {errors.reporter_email}</span>
                                    )}
                                </p>
                                {errors.report && <p>{errors.report}</p>}
                                <button type="submit" disabled={processing}>
                                    Enviar denúncia
                                </button>
                            </>
                        )}
                    </Form>
                </details>
            )}
        </>
    );
}
