<?php

namespace App\Modules\Platform\Console;

use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Identity\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'opexos:create-platform-admin {email} {--name=Platform Admin}';

    protected $description = 'Create a platform administrator (password is prompted, never passed as an argument)';

    public function handle(TenantContext $context): int
    {
        $password = $this->secret('Password (min 12 chars, mixed case, a number)');
        $data = ['email' => $this->argument('email'), 'name' => $this->option('name'), 'password' => $password];

        $validator = Validator::make($data, [
            'email' => ['required', 'email:rfc'],
            'name' => ['required', 'string', 'max:160'],
            'password' => ['required', StoreUserRequest::passwordRule()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $context->setPlatform();
        if (User::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])])->exists()) {
            $this->error('A platform administrator with this email already exists.');

            return self::FAILURE;
        }

        $user = new User($data);
        $user->is_platform_admin = true;
        $user->save();
        $this->info("Platform administrator {$user->email} created.");

        return self::SUCCESS;
    }
}
