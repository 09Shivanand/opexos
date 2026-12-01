# Free demo deployment on Render + Supabase

No card, no cost. For demos with **synthetic data only**. For a real pilot use `infrastructure/` (AWS) and
[deployment-guide.md](deployment-guide.md).

| Piece | Service (free tier) | Files |
| --- | --- | --- |
| App (nginx + PHP-FPM + queue worker + scheduler in one container) | Render web service, 512 MB | `docker/render/Dockerfile`, `render.yaml` |
| Redis (cache + queue) | Render Key Value, 25 MB | `render.yaml` |
| PostgreSQL | Supabase, 500 MB | `docker/render/supabase-setup.sql` |
| File storage (S3 API) | Supabase Storage, 1 GB | — |

**Limits to know**
- The Render service **sleeps after ~15 min without traffic**; the next visit takes ~30–60 s to wake it.
  Queued jobs and the scheduler only run while it is awake.
- A Supabase project with no activity for 7 days is **paused**; restore it with one click in the dashboard.
- **No virus scanning** of uploads (ClamAV needs ~1.5 GB RAM). The app runs as `APP_ENV=staging`, so the startup
  security check reports this as a warning instead of refusing to start. All other checks (row-level security,
  runtime role without DDL rights, append-only tables, debug off) still apply.
- Migrations run **from your machine** (step 4), so the schema-owner password never goes to Render.

You need: a GitHub account with this project in a repository, Docker on your machine, and `openssl`.

---

## 1. Supabase project

1. Sign up at <https://supabase.com> → **New project**. Pick the region closest to your users (Render must use a
   nearby region too, step 5). Save the database password it shows.
2. Note the **project ref**: the `xxxxxxxx` in `https://xxxxxxxx.supabase.co`.
3. **Turn off the Data API**: Project Settings → **Data API** → disable it. OpExOS never uses it, and the app's tables
   live in the `public` schema that the Data API exposes. (The tables carry no grants for Supabase's API roles either,
   but there is no reason to leave the endpoint on.)

## 2. Database roles

1. Generate two passwords (hex keeps connection strings simple):
   ```bash
   openssl rand -hex 24   # owner
   openssl rand -hex 24   # app
   ```
2. Supabase → **SQL Editor** → paste `docker/render/supabase-setup.sql`, replace `CHANGE_ME_OWNER_PASSWORD` and
   `CHANGE_ME_APP_PASSWORD`, **Run**. The last result must show `rolsuper = false` and `rolbypassrls = false` for both.
3. Supabase → **Connect** → **Session pooler**: note the host (e.g. `aws-0-eu-central-1.pooler.supabase.com`),
   port `5432`. Use the **session** pooler, not the direct connection (IPv6 only; Render can't reach it) and not the
   transaction pooler (port 6543).

The pooler identifies the project by the user name: always log in as `<role>.<project-ref>`, e.g.
`opexos_app.xxxxxxxx`.

## 3. File storage

1. Supabase → **Storage** → **New bucket** → name `opexos`, **Private** (leave "Public bucket" off).
2. Storage → **S3 Configuration** (Settings): note the **Endpoint** and **Region**, then **New access key** and save
   the access key ID and secret (shown once).

## 4. Create the tables and demo data (from your machine)

```bash
cd /var/www/html/opexos
echo "base64:$(openssl rand -base64 32)"      # APP_KEY — keep it, Render needs the same value
docker build -f docker/render/Dockerfile -t opexos/render:local .

cp docker/render/supabase-migrate.env.example docker/render/supabase-migrate.env
nano docker/render/supabase-migrate.env       # APP_KEY, DB_HOST, DB_USERNAME=opexos_owner.<ref>, DB_PASSWORD=<owner password>
```

Migrate (as the owner role) and grant the runtime role:

```bash
docker run --rm --env-file docker/render/supabase-migrate.env opexos/render:local opexos-entrypoint true
```

Expected ending: `Runtime role opexos_app: data access granted, schema changes not.` and `Permission catalogue: …`.

Load the demo data **as the runtime role**, with your own password (the README one is public):

```bash
docker run --rm --env-file docker/render/supabase-migrate.env \
  -e DB_USERNAME=opexos_app.<ref> -e DB_PASSWORD='<app password>' \
  -e DEMO_PASSWORD='<your-demo-password>' \
  opexos/render:local php artisan db:seed --class=DemoSeeder --force
```

Run it once. It creates the five demo workspaces; every account gets `<your-demo-password>`.

## 5. Render

1. Push the project to GitHub (private repositories work).
2. In `render.yaml`, set both `region:` values to the Render region nearest your Supabase region
   (`frankfurt`, `oregon`, `ohio`, `virginia`, `singapore`). Commit and push.
3. Sign up at <https://render.com> with GitHub → **New → Blueprint** → choose the repository. Render reads
   `render.yaml` and asks for the secret values:

| Variable | Value |
| --- | --- |
| `APP_KEY` | the value from step 4 |
| `DB_HOST` | the session pooler host |
| `DB_USERNAME` | `opexos_app.<ref>` |
| `DB_PASSWORD` | the app password |
| `AWS_ENDPOINT` | the Storage S3 endpoint |
| `AWS_DEFAULT_REGION` | the Storage region |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | the Storage access key |

4. **Apply**. The first build takes ~5–10 minutes. The service URL is `https://opexos-demo.onrender.com`
   (or with a suffix if the name is taken); the app picks it up automatically as `APP_URL`.

## 6. Check it

- Render → the service → **Logs**: `Security checks passed.`, then supervisord starting `nginx`, `php-fpm`,
  `worker`, `scheduler`.
- `https://<service>.onrender.com/health` → `{"status":"ok",…}`
- Workspace sign-in: `https://<service>.onrender.com/demo-paper` → `pm@demo-paper.demo` / your demo password.
- Platform admin: `/login` → **Platform administrator sign-in** → `platform@opexos.demo`.
- Upload an attachment to an observation and download it again (checks Supabase Storage).

---

## Day-2 operations

| Task | How |
| --- | --- |
| Deploy new code | `git push`. Render rebuilds automatically. If the change adds **migrations**, run step 4's migrate command **before** pushing (rebuild the local image first). |
| Logs | Render → service → Logs |
| Restart | Render → service → Manual Deploy → Restart |
| Wake a sleeping demo | Open the URL ~1 min before the demo |
| Database backup | `docker run --rm postgres:16-alpine pg_dump "postgresql://opexos_owner.<ref>:<owner pw>@<pooler host>:5432/postgres?sslmode=require" -n public \| gzip > opexos-$(date +%F).sql.gz` |
| Reset demo data | Supabase SQL Editor: `DROP SCHEMA public CASCADE; CREATE SCHEMA public;` then run `supabase-setup.sql`'s two `GRANT … ON SCHEMA public` lines, and step 4 again |
| Custom domain | Render → Settings → Custom Domains; then set `APP_URL`, `FRONTEND_URLS` and `OPEXOS_APP_URL` to it |

## Troubleshooting

| Symptom | Cause / fix |
| --- | --- |
| Deploy fails, log shows a `FAIL` line | The startup security check failed; the line names the cause. |
| `password authentication failed` / `Tenant or user not found` | User name must be `<role>.<project-ref>` and the host the **session** pooler for your region. |
| `connection … timed out` | You used the direct `db.<ref>.supabase.co` host; use the pooler host. |
| `relation … does not exist` | Step 4 (migrations) hasn't been run against this project. |
| Uploads fail with S3 errors | Check endpoint/region/keys, that the bucket is named `opexos`, and `AWS_USE_PATH_STYLE_ENDPOINT=true`. |
| Attachment downloads fail | Downloads use pre-signed S3 URLs; check the endpoint is the public `https://<ref>.supabase.co/storage/v1/s3` one. |
| Instance restarts with "out of memory" | Unlikely (~140 MB measured); lower `pm.max_children` in `docker/render/www.conf`. |
| Site is slow on first open | The free instance was asleep; it wakes in ~30–60 s. |

## How this was tested

The image was run locally with a 512 MB memory limit against a Postgres configured like Supabase (a non-superuser
`postgres` admin with `CREATEROLE`), using exactly the setup SQL, migrate and seed commands above: the security check
passed (RLS on 60 tenant tables, runtime role owns no tables), sign-in, S3 storage, the queue worker and `REDIS_URL`
all worked, and memory stayed ~140 MB. Supabase's pooler, Supabase Storage and Render themselves were not part of
that test — step 6 checks them.
