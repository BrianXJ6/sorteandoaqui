import { Form, Head } from '@inertiajs/react';
import DefaultReceivingAccountController from '@/actions/App/Http/Controllers/Companies/DefaultReceivingAccountController';
import ReceivingAccountController from '@/actions/App/Http/Controllers/Companies/ReceivingAccountController';

type Account = {
    id: number;
    name: string;
    pix_key: string;
    pix_key_type_label: string;
    holder_name: string;
    city: string;
    is_default: boolean;
};

type Props = {
    company: {
        name: string;
        slug: string;
    };
    accounts: Account[];
    pixKeyTypes: { value: string; label: string }[];
};

// Provisional screen: raw markup to prove the flow until the design exists.
export default function ReceivingAccounts({
    company,
    accounts,
    pixKeyTypes,
}: Props) {
    return (
        <>
            <Head title="Contas de recebimento" />

            <h1>Contas de recebimento de {company.name}</h1>

            {accounts.length === 0 && <p>Nenhuma conta cadastrada.</p>}

            <ul>
                {accounts.map((account) => (
                    <li key={account.id}>
                        <strong>{account.name}</strong>
                        {account.is_default && ' (padrão)'}
                        <br />
                        {account.pix_key_type_label}: {account.pix_key}
                        <br />
                        Titular: {account.holder_name} · Cidade: {account.city}
                        {!account.is_default && (
                            <Form
                                {...DefaultReceivingAccountController.form({
                                    company: company.slug,
                                    receivingAccount: account.id,
                                })}
                            >
                                <button type="submit">Tornar padrão</button>
                            </Form>
                        )}
                        <Form
                            {...ReceivingAccountController.destroy.form({
                                company: company.slug,
                                receivingAccount: account.id,
                            })}
                        >
                            <button type="submit">Remover</button>
                        </Form>
                    </li>
                ))}
            </ul>

            <h2>Nova conta</h2>

            <Form
                {...ReceivingAccountController.store.form(company.slug)}
                resetOnSuccess
            >
                {({ errors, processing }) => (
                    <>
                        <p>
                            <label htmlFor="name">Nome da conta</label>
                            <br />
                            <input id="name" name="name" required />
                            {errors.name && <span> {errors.name}</span>}
                        </p>
                        <p>
                            <label htmlFor="pix_key_type">Tipo da chave</label>
                            <br />
                            <select
                                id="pix_key_type"
                                name="pix_key_type"
                                required
                            >
                                {pixKeyTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                            {errors.pix_key_type && (
                                <span> {errors.pix_key_type}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="pix_key">Chave Pix</label>
                            <br />
                            <input id="pix_key" name="pix_key" required />
                            {errors.pix_key && <span> {errors.pix_key}</span>}
                        </p>
                        <p>
                            <label htmlFor="holder_name">Nome do titular</label>
                            <br />
                            <input
                                id="holder_name"
                                name="holder_name"
                                maxLength={25}
                                required
                            />
                            {errors.holder_name && (
                                <span> {errors.holder_name}</span>
                            )}
                        </p>
                        <p>
                            <label htmlFor="city">Cidade</label>
                            <br />
                            <input
                                id="city"
                                name="city"
                                maxLength={15}
                                required
                            />
                            {errors.city && <span> {errors.city}</span>}
                        </p>
                        <p>
                            <label>
                                <input
                                    type="checkbox"
                                    name="make_default"
                                    value="1"
                                />{' '}
                                Usar como conta padrão
                            </label>
                        </p>
                        <button type="submit" disabled={processing}>
                            Cadastrar conta
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}
