-- OpExOS on Supabase (free demo): run ONCE in the Supabase dashboard → SQL Editor, as the default
-- "postgres" user. Replace both passwords first (at least 16 characters; letters and digits only
-- keep connection strings simple). Generate: openssl rand -hex 24
--
-- Same model as docker/postgres/init.sql, adapted to Supabase:
--   * Supabase's "postgres" user is not a real superuser and its pooler serves the "postgres"
--     database, so OpExOS uses the public schema of that database instead of its own database.
--   * opexos_owner  owns the tables; used only when migrating (from your machine, never on Render).
--   * opexos_app    runtime role used by Render: data access only, subject to row-level security.
--                   Grants are applied by `php artisan opexos:grant-runtime-role` after migrating.
-- Neither role is a superuser or can bypass row-level security.

CREATE ROLE opexos_owner LOGIN PASSWORD 'CHANGE_ME_OWNER_PASSWORD'
  NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB;
CREATE ROLE opexos_app LOGIN PASSWORD 'CHANGE_ME_APP_PASSWORD'
  NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB;

-- The owner creates the tables; the runtime role may only use the schema.
GRANT USAGE, CREATE ON SCHEMA public TO opexos_owner;
GRANT USAGE ON SCHEMA public TO opexos_app;

-- Statement timeouts: Supabase sets short ones for its API roles only; keep ours generous.
ALTER ROLE opexos_owner SET statement_timeout = '10min';
ALTER ROLE opexos_app SET statement_timeout = '60s';

-- Check: both rows must show rolsuper = false and rolbypassrls = false.
SELECT rolname, rolsuper, rolbypassrls FROM pg_roles WHERE rolname IN ('opexos_owner', 'opexos_app');
