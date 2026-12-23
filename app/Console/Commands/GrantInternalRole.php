<?php

namespace App\Console\Commands;

use App\Enums\Users\InternalRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

#[Signature('user:grant-role {email : E-mail of the user} {role=admin : admin, support or seller}')]
#[Description('Give an internal role (admin, support or seller) to a user, by e-mail')]
class GrantInternalRole extends Command
{
    /**
     * Execute the console command. It is how the first Admin is made, since nobody can give the role through the
     * application before there is one. It is safe to run again: the role is created when it does not exist yet and a
     * user who already has it is only told so.
     *
     * @return int
     */
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $role = InternalRole::tryFrom((string) $this->argument('role'));

        if ($role === null) {
            $this->components->error(__('admin.grant_role.unknown_role', [
                'role' => (string) $this->argument('role'),
                'roles' => implode(', ', array_column(InternalRole::cases(), 'value')),
            ]));

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error(__('admin.grant_role.unknown_user', ['email' => $email]));

            return self::FAILURE;
        }

        Role::findOrCreate($role->value, 'web');

        if ($user->hasRole($role->value)) {
            $this->components->info(__('admin.grant_role.already_has', ['email' => $email, 'role' => $role->label()]));

            return self::SUCCESS;
        }

        $user->assignRole($role->value);
        $this->components->info(__('admin.grant_role.granted', ['email' => $email, 'role' => $role->label()]));

        return self::SUCCESS;
    }
}
