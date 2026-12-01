<?php

namespace Database\Seeders;

use App\Modules\Identity\Services\PermissionCatalogue;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(PermissionCatalogue $catalogue): void
    {
        $catalogue->syncCatalogue();

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
