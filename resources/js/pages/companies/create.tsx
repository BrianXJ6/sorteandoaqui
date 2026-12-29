import { Form, Head, Link } from '@inertiajs/react';
import CompanyController from '@/actions/App/Http/Controllers/Companies/CompanyController';
import { dashboard } from '@/routes';

type Props = {
    limit: number;
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function CreateCompany({ limit }: Props) {
    return (
        <>
            <Head title="Nova empresa" />

            <h1>Criar outra empresa</h1>

            <p>
                <Link href={dashboard()}>Voltar para o painel</Link>
            </p>

            <p>
                Cada empresa tem os próprios sorteios, contas de recebimento e
                equipe, e os limites de uma empresa não se somam aos de outra.
                Você pode ser dono de até {limit} empresas.
            </p>

            <Form {...CompanyController.store.form()}>
                {({ errors, processing }) => (
                    <p>
                        <label htmlFor="name">Nome da empresa</label>
                        <br />
                        <input
                            id="name"
                            name="name"
                            required
                            maxLength={100}
                        />{' '}
                        <button type="submit" disabled={processing}>
                            Criar
                        </button>
                        {errors.name && <span> {errors.name}</span>}
                    </p>
                )}
            </Form>
        </>
    );
}
