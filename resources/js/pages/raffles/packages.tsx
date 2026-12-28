import { Form, Head, Link } from '@inertiajs/react';
import RaffleController from '@/actions/App/Http/Controllers/Raffles/RaffleController';
import RafflePackagesController from '@/actions/App/Http/Controllers/Raffles/RafflePackagesController';

type Props = {
    company: { name: string; slug: string };
    raffle: {
        id: number;
        prize_name: string;
        is_draft: boolean;
        allowed: boolean;
        total_numbers: number | null;
        number_price: string | null;
        max_simultaneous_reservations: number;
    };
    packages: {
        quantity: number;
        total: string;
        price: string;
        is_promotion: boolean;
    }[];
    limits: { packages: number; min_quantity: number };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function Packages({ company, raffle, packages, limits }: Props) {
    const target = { company: company.slug, raffle: raffle.id };
    const rows = Math.min(limits.packages, Math.max(4, packages.length + 1));

    return (
        <>
            <Head title="Pacotes de cotas" />

            <h1>Pacotes de cotas: {raffle.prize_name}</h1>

            <p>
                <Link href={RaffleController.show(target)}>
                    Voltar para o sorteio
                </Link>
            </p>

            {!raffle.allowed && (
                <p>
                    Pacotes de cotas só existem nos sorteios de cotas
                    aleatórias. Escolha essa modalidade no passo dos números.
                </p>
            )}

            {raffle.allowed && !raffle.is_draft && (
                <>
                    <p>Os pacotes travam na publicação.</p>
                    {packages.length === 0 ? (
                        <p>
                            Nenhum pacote: a página oferece +10, +50 e +100 pelo
                            preço cheio.
                        </p>
                    ) : (
                        <ul>
                            {packages.map((row) => (
                                <li key={row.quantity}>
                                    {row.quantity} cotas por R$ {row.price}
                                    {row.is_promotion && ' (promoção)'}
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            )}

            {raffle.allowed && raffle.is_draft && (
                <Form {...RafflePackagesController.update.form(target)}>
                    {({ errors, processing }) => (
                        <>
                            <p>
                                Cada pacote vira um botão na página do sorteio.
                                Sem valor total, o pacote é só um atalho e custa
                                a quantidade vezes R$ {raffle.number_price}. Com
                                um valor menor, é uma promoção (por exemplo, 50
                                cotas por R$ 12,00). O pacote só vale quando o
                                comprador escolhe exatamente essa quantidade.
                                Até {limits.packages} pacotes, de{' '}
                                {limits.min_quantity} a {raffle.total_numbers}{' '}
                                cotas, e o maior não pode passar do limite de
                                reservas por comprador (
                                {raffle.max_simultaneous_reservations}). Sem
                                nenhum pacote, a página oferece +10, +50 e +100.
                            </p>
                            {Array.from({ length: rows }, (_, index) => (
                                <p key={index}>
                                    <label
                                        htmlFor={`packages_${index}_quantity`}
                                    >
                                        Quantidade
                                    </label>{' '}
                                    <input
                                        id={`packages_${index}_quantity`}
                                        name={`packages[${index}][quantity]`}
                                        defaultValue={
                                            packages[index]?.quantity ?? ''
                                        }
                                        inputMode="numeric"
                                    />{' '}
                                    <label htmlFor={`packages_${index}_total`}>
                                        Valor total em R$ (opcional)
                                    </label>{' '}
                                    <input
                                        id={`packages_${index}_total`}
                                        name={`packages[${index}][total]`}
                                        defaultValue={
                                            packages[index]?.total ?? ''
                                        }
                                        inputMode="decimal"
                                    />
                                    {errors[`packages.${index}.quantity`] && (
                                        <span>
                                            {' '}
                                            {
                                                errors[
                                                    `packages.${index}.quantity`
                                                ]
                                            }
                                        </span>
                                    )}
                                    {errors[`packages.${index}.total`] && (
                                        <span>
                                            {' '}
                                            {errors[`packages.${index}.total`]}
                                        </span>
                                    )}
                                </p>
                            ))}
                            {errors.packages && <p>{errors.packages}</p>}
                            {errors.prizes && <p>{errors.prizes}</p>}
                            <button type="submit" disabled={processing}>
                                Salvar pacotes
                            </button>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}
