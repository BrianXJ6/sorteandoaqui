import { Link, usePage } from '@inertiajs/react';
import DashboardController from '@/actions/App/Http/Controllers/Companies/DashboardController';

// Provisional component: raw markup until the design exists. It only shows up for a person who belongs to more than one account.
export default function CompanySwitcher() {
    const { myCompanies, currentCompany } = usePage().props;

    if (myCompanies.length < 2) {
        return null;
    }

    return (
        <nav aria-label="Suas empresas">
            <strong>Suas empresas:</strong>
            <ul>
                {myCompanies.map((company) => (
                    <li key={company.slug}>
                        {company.can_operate ? (
                            <Link href={DashboardController(company.slug)}>
                                {company.slug === currentCompany ? (
                                    <strong>{company.name} (atual)</strong>
                                ) : (
                                    company.name
                                )}
                            </Link>
                        ) : (
                            <span aria-disabled="true">
                                {company.name} · {company.status_label}
                                {company.status_reason &&
                                    ` · ${company.status_reason}`}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </nav>
    );
}
