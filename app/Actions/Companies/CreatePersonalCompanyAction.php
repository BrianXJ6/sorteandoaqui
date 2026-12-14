<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreatePersonalCompanyAction
{
    private const SLUG_SUFFIX_LENGTH = 6;

    /**
     * Create the personal company of an individual and make them its owner.
     *
     * @param \App\Models\User $user
     *
     * @return \App\Models\Company
     */
    public function handle(User $user): Company
    {
        return DB::transaction(function () use ($user): Company {
            $company = Company::create([
                'name' => $user->name,
                'slug' => $this->uniqueSlug($user->name),
            ]);

            $company->members()->attach($user, ['role' => CompanyRole::Owner]);

            return $company;
        });
    }

    /**
     * Build a URL slug from the name, made unique with a random suffix.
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
