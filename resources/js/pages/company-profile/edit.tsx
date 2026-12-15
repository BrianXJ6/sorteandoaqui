import { Form, Head } from '@inertiajs/react';
import CompanyProfileController from '@/actions/App/Http/Controllers/Companies/CompanyProfileController';

type Props = {
    company: {
        name: string;
        slug: string;
    };
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function EditCompanyProfile({ company }: Props) {
    return (
        <>
            <Head title="Perfil da empresa" />

            <h1>Perfil da empresa</h1>

            <Form {...CompanyProfileController.update.form(company.slug)}>
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="name">Nome de exibição</label>
                            <br />
                            <input
                                id="name"
                                name="name"
                                defaultValue={company.name}
                                required
                            />
                            {errors.name && <span> {errors.name}</span>}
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
