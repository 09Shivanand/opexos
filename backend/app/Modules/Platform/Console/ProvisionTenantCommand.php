<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Actions\ProvisionTenant;
use App\Modules\Platform\Http\Requests\ProvisionTenantRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class ProvisionTenantCommand extends Command
{
    protected $signature = 'opexos:provision-tenant {slug} {name} {--admin-email=} {--admin-name=Workspace Admin} {--timezone=} {--currency=}';

    protected $description = 'Provision a workspace with default roles, hierarchy levels and a Tenant Admin';

    public function handle(ProvisionTenant $provision): int
    {
        $data = array_filter([
            'slug' => $this->argument('slug'),
            'name' => $this->argument('name'),
            'timezone' => $this->option('timezone'),
            'currency' => $this->option('currency'),
            'admin' => [
                'name' => $this->option('admin-name'),
                'email' => $this->option('admin-email'),
                'password' => $this->secret('Tenant Admin password'),
            ],
        ], fn ($v) => $v !== null);

        $validator = Validator::make($data, (new ProvisionTenantRequest)->rules());
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $result = $provision->handle(collect($data)->except('admin')->all(), $data['admin']);
        $this->info("Workspace '{$result['tenant']->slug}' provisioned; admin {$result['admin']->email}.");

        return self::SUCCESS;
    }
}
