import { Form, Head, Link } from '@inertiajs/react';
import RaffleNumbersController from '@/actions/App/Http/Controllers/Raffles/RaffleNumbersController';
import RaffleRulesController from '@/actions/App/Http/Controllers/Raffles/RaffleRulesController';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    raffle: {
        id: number;
        total_numbers: number | null;
        reservation_expiry_hours: number;
        max_simultaneous_reservations: number;
        is_listed: boolean;
        expected_draw_date: string | null;
    };
    limits: {
        min_expiry_hours: number;
        max_expiry_hours: number;
    };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function RaffleRules({ company, raffle, limits }: Props) {
    return (
        <>
            <Head title="Regras" />

            <h1>Passo 3 de 3: regras</h1>

            <p>
                <Link
                    href={RaffleNumbersController.edit({
                        company: company.slug,
                        raffle: raffle.id,
                    })}
                >
                    Voltar ao passo 2
                </Link>
            </p>

            <Form
                {...RaffleRulesController.update.form({
                    company: company.slug,
                    raffle: raffle.id,
                })}
            >
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="reservation_expiry_hours">
                                Horas que uma reserva fica garantida (
                                {limits.min_expiry_hours} a{' '}
                                {limits.max_expiry_hours})
                            </label>
                            <br />
                            <input
                                id="reservation_expiry_hours"
                                name="reservation_expiry_hours"
                                type="number"
                                min={limits.min_expiry_hours}
                                max={limits.max_expiry_hours}
                                defaultValue={raffle.reservation_expiry_hours}
                                required
                            />
                            {errors.reservation_expiry_hours && (
                                <span> {errors.reservation_expiry_hours}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="max_simultaneous_reservations">
                                Limite de números reservados ao mesmo tempo por
                                comprador
                                {raffle.total_numbers &&
                                    ` (até ${raffle.total_numbers})`}
                            </label>
                            <br />
                            <input
                                id="max_simultaneous_reservations"
                                name="max_simultaneous_reservations"
                                type="number"
                                min={1}
                                defaultValue={
                                    raffle.max_simultaneous_reservations
                                }
                                required
                            />
                            {errors.max_simultaneous_reservations && (
                                <span>
                                    {' '}
                                    {errors.max_simultaneous_reservations}
                                </span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="expected_draw_date">
                                Data prevista do sorteio (opcional)
                            </label>
                            <br />
                            <input
                                id="expected_draw_date"
                                name="expected_draw_date"
                                type="date"
                                defaultValue={raffle.expected_draw_date ?? ''}
                            />
                            {errors.expected_draw_date && (
                                <span> {errors.expected_draw_date}</span>
                            )}
                        </p>
                        <p>
                            <input type="hidden" name="is_listed" value="0" />
                            <label>
                                <input
                                    type="checkbox"
                                    name="is_listed"
                                    value="1"
                                    defaultChecked={raffle.is_listed}
                                />{' '}
                                Mostrar este sorteio na vitrine pública (sem
                                isso, só quem tem o link o encontra)
                            </label>
                            {errors.is_listed && (
                                <span> {errors.is_listed}</span>
                            )}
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
