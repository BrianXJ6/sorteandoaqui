import { Form, Head, Link } from '@inertiajs/react';
import RaffleDetailsController from '@/actions/App/Http/Controllers/Raffles/RaffleDetailsController';
import RaffleNumbersController from '@/actions/App/Http/Controllers/Raffles/RaffleNumbersController';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    raffle: {
        id: number;
        total_numbers: number | null;
        number_price: string | null;
        modality: string | null;
        tier_label: string | null;
        potential_revenue: string | null;
        locked: boolean;
    };
    modalities: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function RaffleNumbers({ company, raffle, modalities }: Props) {
    return (
        <>
            <Head title="Números e valor" />

            <h1>Passo 2 de 3: números e valor</h1>

            <p>
                <Link
                    href={RaffleDetailsController.edit({
                        company: company.slug,
                        raffle: raffle.id,
                    })}
                >
                    Voltar ao passo 1
                </Link>
            </p>

            {raffle.tier_label && (
                <p>
                    Faixa: {raffle.tier_label} · Faturamento potencial: R${' '}
                    {raffle.potential_revenue}
                </p>
            )}

            {raffle.locked && (
                <p>
                    Este sorteio já foi publicado e estes campos não mudam mais.
                </p>
            )}

            <Form
                {...RaffleNumbersController.update.form({
                    company: company.slug,
                    raffle: raffle.id,
                })}
            >
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="total_numbers">
                                Quantidade de números
                            </label>
                            <br />
                            <input
                                id="total_numbers"
                                name="total_numbers"
                                type="number"
                                defaultValue={raffle.total_numbers ?? ''}
                                readOnly={raffle.locked}
                                required
                            />
                            {errors.total_numbers && (
                                <span> {errors.total_numbers}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="number_price">
                                Valor por número (R$)
                            </label>
                            <br />
                            <input
                                id="number_price"
                                name="number_price"
                                defaultValue={raffle.number_price ?? ''}
                                readOnly={raffle.locked}
                                required
                            />
                            {errors.number_price && (
                                <span> {errors.number_price}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="modality">Modalidade</label>
                            <br />
                            <select
                                id="modality"
                                name="modality"
                                defaultValue={raffle.modality ?? ''}
                                required
                            >
                                {modalities.map((modality) => (
                                    <option
                                        key={modality.value}
                                        value={modality.value}
                                    >
                                        {modality.label}
                                    </option>
                                ))}
                            </select>
                            {errors.modality && <span> {errors.modality}</span>}
                        </p>
                        <button type="submit" disabled={processing}>
                            Salvar
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}
