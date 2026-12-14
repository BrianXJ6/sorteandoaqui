<?php

namespace App\Actions\Fortify;

use App\Actions\Companies\CreatePersonalCompanyAction;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    /**
     * Create the action.
     *
     * @param \App\Actions\Companies\CreatePersonalCompanyAction $createPersonalCompany
     *
     * @return void
     */
    public function __construct(private readonly CreatePersonalCompanyAction $createPersonalCompany)
    {
    }

    /**
     * Validate and create a newly registered user, who becomes their own company.
     *
     * @param array<string, string> $input
     *
     * @return \App\Models\User
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $this->createPersonalCompany->handle($user);

            return $user;
        });
    }
}
