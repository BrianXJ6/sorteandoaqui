import { Form, Head, Link } from '@inertiajs/react';
import RafflePrizesController from '@/actions/App/Http/Controllers/Raffles/RafflePrizesController';
import RaffleController from '@/actions/App/Http/Controllers/Raffles/RaffleController';

type Props = {
    company: { name: string; slug: string };
    raffle: {
        id: number;
        prize_name: string;
        is_draft: boolean;
        allowed: boolean;
        first_number: string | null;
        last_number: string | null;
        bonus_reveal: string;
    };
    bonus: { number: string; name: string }[];
    ranking: string[];
    reveals: { value: string; label: string }[];
    limits: { bonus: number; ranking: number };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Prizes({
    company,
    raffle,
    bonus,
    ranking,
    reveals,
    limits,
}: Props) {
    const target = { company: company.slug, raffle: raffle.id };
    const bonusRows = Math.min(limits.bonus, Math.max(5, bonus.length + 1));
    const rankingRows = limits.ranking;

    return (
        <>
            <Head title="Prêmios extras" />

            <h1>Prêmios extras: {raffle.prize_name}</h1>

            <p>
                <Link href={RaffleController.show(target)}>
                    Voltar para o sorteio
                </Link>
            </p>

            {!raffle.allowed && (
                <p>
                    Cota premiada e ranking de compradores só existem nos
                    sorteios das faixas Básica e Avançada. Defina a quantidade
                    de números e o valor para ver se este sorteio se encaixa.
                </p>
            )}

            {raffle.allowed && !raffle.is_draft && (
                <>
                    <p>Os prêmios extras travam na publicação.</p>
                    <h2>Cotas premiadas</h2>
                    {bonus.length === 0 ? (
                        <p>Nenhuma.</p>
                    ) : (
                        <ul>
                            {bonus.map((row) => (
                                <li key={row.number}>
                                    Número {row.number}: {row.name}
                                </li>
                            ))}
                        </ul>
                    )}
                    <h2>Ranking de compradores</h2>
                    {ranking.length === 0 ? (
                        <p>Nenhum.</p>
                    ) : (
                        <ol>
                            {ranking.map((name, index) => (
                                <li key={index}>{name}</li>
                            ))}
                        </ol>
                    )}
                </>
            )}

            {raffle.allowed && raffle.is_draft && (
                <Form {...RafflePrizesController.update.form(target)}>
                    {({ errors, processing }) => (
                        <>
                            <h2>Cotas premiadas</h2>
                            <p>
                                Quem comprar um destes números ganha o prêmio,
                                além de concorrer ao sorteio principal. Os
                                números vão de {raffle.first_number} a{' '}
                                {raffle.last_number}. Até {limits.bonus}.
                            </p>
                            {Array.from({ length: bonusRows }, (_, index) => (
                                <p key={index}>
                                    <label htmlFor={`bonus_${index}_number`}>
                                        Número
                                    </label>{' '}
                                    <input
                                        id={`bonus_${index}_number`}
                                        name={`bonus[${index}][number]`}
                                        defaultValue={
                                            bonus[index]?.number ?? ''
                                        }
                                        inputMode="numeric"
                                    />{' '}
                                    <label htmlFor={`bonus_${index}_name`}>
                                        Prêmio
                                    </label>{' '}
                                    <input
                                        id={`bonus_${index}_name`}
                                        name={`bonus[${index}][name]`}
                                        defaultValue={bonus[index]?.name ?? ''}
                                        maxLength={120}
                                    />
                                    {errors[`bonus.${index}.number`] && (
                                        <span>
                                            {' '}
                                            {errors[`bonus.${index}.number`]}
                                        </span>
                                    )}
                                    {errors[`bonus.${index}.name`] && (
                                        <span>
                                            {' '}
                                            {errors[`bonus.${index}.name`]}
                                        </span>
                                    )}
                                </p>
                            ))}
                            {errors.bonus && <p>{errors.bonus}</p>}

                            <h3>Quando revelar as cotas premiadas</h3>
                            {reveals.map((reveal) => (
                                <p key={reveal.value}>
                                    <label>
                                        <input
                                            type="radio"
                                            name="bonus_reveal"
                                            value={reveal.value}
                                            defaultChecked={
                                                raffle.bonus_reveal ===
                                                reveal.value
                                            }
                                        />{' '}
                                        {reveal.label}
                                    </label>
                                </p>
                            ))}
                            {errors.bonus_reveal && (
                                <p>{errors.bonus_reveal}</p>
                            )}

                            <h2>Ranking de compradores</h2>
                            <p>
                                O prêmio de quem mais comprar números pagos, da
                                primeira à terceira colocação. Deixe em branco a
                                colocação que não existir.
                            </p>
                            {Array.from({ length: rankingRows }, (_, index) => (
                                <p key={index}>
                                    <label htmlFor={`ranking_${index}`}>
                                        {index + 1}º lugar
                                    </label>{' '}
                                    <input
                                        id={`ranking_${index}`}
                                        name={`ranking[${index}]`}
                                        defaultValue={ranking[index] ?? ''}
                                        maxLength={120}
                                    />
                                    {errors[`ranking.${index}`] && (
                                        <span>
                                            {' '}
                                            {errors[`ranking.${index}`]}
                                        </span>
                                    )}
                                </p>
                            ))}

                            {errors.raffle && <p>{errors.raffle}</p>}
                            {errors.prizes && <p>{errors.prizes}</p>}
                            <button type="submit" disabled={processing}>
                                Salvar prêmios extras
                            </button>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}
