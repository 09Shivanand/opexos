-- Two roles, neither a superuser nor able to bypass row-level security:
--   opexos_owner  owns the database and schema; used ONLY by the one-shot migrate service.
--   opexos_app    runtime (API, workers, scheduler): data access only, granted by
--                 `php artisan opexos:grant-runtime-role` after each migration. Without
--                 ownership it cannot disable RLS, drop policies, disable the append-only
--                 triggers or TRUNCATE (which ignores RLS). docs/security/threat-model.md T-07.
CREATE ROLE opexos_owner LOGIN PASSWORD 'opexos_owner' NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB;
CREATE ROLE opexos_app LOGIN PASSWORD 'opexos_app' NOSUPERUSER NOBYPASSRLS NOCREATEROLE NOCREATEDB;
CREATE DATABASE opexos OWNER opexos_owner;
\connect opexos
-- PostgreSQL 15+: the public schema belongs to the database owner; nobody else may create in it.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO opexos_app;
