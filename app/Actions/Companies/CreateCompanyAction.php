<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Exceptions\Companies\TooManyCompanies;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateCompanyAction
{
    private const SLUG_SUFFIX_LENGTH = 6;

    /**
     * Create a company and make the person its owner. A person owns at most three, and the person row is locked while it is counted, so two
     * requests together cannot pass the limit. The limit is not about the companies where they are only a collaborator. The address of the
     * company is the name as a slug with a random suffix, which makes it unique, and the name is kept as it was typed, without the spaces
     * around it.
     *
     * @param \App\Models\User $user
     * @param string $name
     *
     * @return \App\Models\Company
     *
     * @throws \App\Exceptions\Companies\TooManyCompanies
     */
    public function handle(User $user, string $name): Company
    {
        return DB::transaction(function () use ($user, $name): Company {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $owned = $user->companies()->wherePivot('role', CompanyRole::Owner)->count();

            if ($owned >= Company::MAX_OWNED_PER_PERSON) {
                throw new TooManyCompanies();
            }

            $name = trim($name);

            $company = Company::create(['name' => $name, 'slug' => $this->uniqueSlug($name)]);

            $company->members()->attach($user, ['role' => CompanyRole::Owner]);

            return $company;
        });
    }

    /**
     * Build the address of the company from its name, made unique with a random suffix.
     *
     * @param string $name
     *
     * @return string
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'company';

        do {
            $slug = $base.'-'.Str::lower(Str::random(self::SLUG_SUFFIX_LENGTH));
        } while (Company::where('slug', $slug)->exists());

        return $slug;
    }
}
