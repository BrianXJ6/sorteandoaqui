import { Form, Head } from '@inertiajs/react';
import RaffleDetailsController from '@/actions/App/Http/Controllers/Raffles/RaffleDetailsController';

type Props = {
    company: {
        name: string;
        slug: string;
    };
    raffle: {
        id: number;
        prize_name: string;
        description: string | null;
        prize_locked: boolean;
    } | null;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function RaffleDetails({ company, raffle }: Props) {
    const form = raffle
        ? RaffleDetailsController.update.form({
              company: company.slug,
              raffle: raffle.id,
          })
        : RaffleDetailsController.store.form(company.slug);

    return (
        <>
            <Head title="Sorteio" />

            <h1>Passo 1 de 3: o sorteio</h1>

            <Form {...form}>
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="prize_name">Nome do prêmio</label>
                            <br />
                            <input
                                id="prize_name"
                                name="prize_name"
                                defaultValue={raffle?.prize_name}
                                readOnly={raffle?.prize_locked}
                                maxLength={100}
                                required
                            />
                            {errors.prize_name && (
                                <span> {errors.prize_name}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="description">Descrição</label>
                            <br />
                            <textarea
                                id="description"
                                name="description"
                                defaultValue={raffle?.description ?? ''}
                                maxLength={2000}
                            />
                            {errors.description && (
                                <span> {errors.description}</span>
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
