# OpExOS API (backend)

Laravel 13 modular monolith. Start with `../docs/architecture/01-architecture-overview.md` and `../docs/development/development-guide.md`.

```text
app/
├── Support/        kernel: tenancy context & scope, RLS helper, API envelope, list queries, exceptions
└── Modules/
    ├── Tenancy/    Tenant model, workspace resolution, token → tenant binding
    ├── Identity/   users, auth, roles, permissions (resolver + catalogue)
    ├── Audit/      append-only audit log, Auditable trait
    ├── Organization/ organizations, hierarchy levels, org units
    ├── Platform/   workspace provisioning, platform console commands
    └── System/     health probes
config/opexos.php       tenancy, auth and tenant defaults
config/permissions.php  permission catalogue and default roles
```

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed && php artisan serve
vendor/bin/phpunit
```
Tests need PostgreSQL with a non-superuser role (`opexos` / `secret`, database `opexos_test`) — see the development guide.
