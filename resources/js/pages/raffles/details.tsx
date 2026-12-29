import { Form, Head } from '@inertiajs/react';
import RaffleDetailsController from '@/actions/App/Http/Controllers/Raffles/RaffleDetailsController';
import RafflePhotoController from '@/actions/App/Http/Controllers/Raffles/RafflePhotoController';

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
        photos: { id: number; url: string }[];
        photos_open: boolean;
        photo_limit: number;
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

            {raffle && (
                <>
                    <h2>Fotos do prêmio</h2>
                    <p>
                        Até {raffle.photo_limit} fotos (JPEG, PNG ou WebP, de
                        até 3 MB). A primeira é a capa.
                    </p>
                    {raffle.photos.length === 0 && <p>Nenhuma foto ainda.</p>}
                    <ul>
                        {raffle.photos.map((photo, index) => (
                            <li key={photo.id}>
                                <img
                                    src={photo.url}
                                    alt="Foto do prêmio"
                                    width={120}
                                />
                                {raffle.photos_open && index > 0 && (
                                    <Form
                                        {...RafflePhotoController.cover.form({
                                            company: company.slug,
                                            raffle: raffle.id,
                                            photo: photo.id,
                                        })}
                                    >
                                        <button type="submit">
                                            Tornar capa
                                        </button>
                                    </Form>
                                )}
                                {raffle.photos_open && index > 0 && (
                                    <Form
                                        {...RafflePhotoController.move.form({
                                            company: company.slug,
                                            raffle: raffle.id,
                                            photo: photo.id,
                                        })}
                                    >
                                        <input
                                            type="hidden"
                                            name="direction"
                                            value="up"
                                        />
                                        <button type="submit">Subir</button>
                                    </Form>
                                )}
                                {raffle.photos_open &&
                                    index < raffle.photos.length - 1 && (
                                        <Form
                                            {...RafflePhotoController.move.form(
                                                {
                                                    company: company.slug,
                                                    raffle: raffle.id,
                                                    photo: photo.id,
                                                },
                                            )}
                                        >
                                            <input
                                                type="hidden"
                                                name="direction"
                                                value="down"
                                            />
                                            <button type="submit">
                                                Descer
                                            </button>
                                        </Form>
                                    )}
                                {index === 0 && <strong> capa</strong>}
                                {raffle.photos_open && (
                                    <Form
                                        {...RafflePhotoController.destroy.form({
                                            company: company.slug,
                                            raffle: raffle.id,
                                            photo: photo.id,
                                        })}
                                    >
                                        <button type="submit">Remover</button>
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                    {raffle.photos_open &&
                        raffle.photos.length < raffle.photo_limit && (
                            <Form
                                {...RafflePhotoController.store.form({
                                    company: company.slug,
                                    raffle: raffle.id,
                                })}
                                resetOnSuccess
                            >
                                {({ errors, processing }) => (
                                    <p>
                                        <label htmlFor="photo">
                                            Enviar uma foto
                                        </label>
                                        <br />
                                        <input
                                            id="photo"
                                            name="photo"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                        />{' '}
                                        <button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Enviar
                                        </button>
                                        {errors.photo && (
                                            <span> {errors.photo}</span>
                                        )}
                                    </p>
                                )}
                            </Form>
                        )}
                </>
            )}
        </>
    );
}
