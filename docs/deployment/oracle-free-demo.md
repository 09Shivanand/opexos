# Free demo deployment on an Oracle Cloud VM

Runs the whole OpExOS stack (Postgres, Redis, MinIO, ClamAV, API, worker, scheduler, web) on one
**Oracle Cloud Always Free** ARM VM, published over HTTPS through a **Cloudflare Tunnel**. Cost: $0.
No inbound port other than SSH is opened on the VM.

This is for demos with synthetic data only. For a real pilot use `infrastructure/` (AWS) and
[deployment-guide.md](deployment-guide.md).

| Piece | What is used |
| --- | --- |
| Compose files | `docker-compose.yml` + `docker-compose.demo.yml` (production mode, ClamAV on, bucket auto-created, web bound to 127.0.0.1) |
| Settings | `.env` from `.env.demo.example` |
| Public HTTPS | Cloudflare Tunnel (`cloudflared` container, profile `tunnel`) |

---

## 1. Create the VM (Oracle Cloud console)

1. Sign up at <https://www.oracle.com/cloud/free/>. Your **home region cannot be changed later**. Pick one near your
   users. A card is needed for identity checks; Always Free resources are not charged.
2. **Compute → Instances → Create instance**
   - **Image:** Canonical **Ubuntu 24.04** (choose the aarch64 build that matches the shape).
   - **Shape:** Ampere **VM.Standard.A1.Flex**: **2 OCPU, 12 GB RAM** is plenty. The free allowance is 4 OCPU / 24 GB in total.
   - **Networking:** keep the default VCN and a **public IPv4 address**.
   - **SSH keys:** upload your public key (`~/.ssh/id_ed25519.pub`).
   - **Boot volume:** the default 50 GB is enough (free up to 200 GB in total).
3. Create it, then note the **public IP**.

> **"Out of capacity for shape VM.Standard.A1.Flex"** is common in busy regions. Retry later, or try another
> availability domain. Upgrading the account to *Pay As You Go* usually fixes capacity and Always Free resources
> stay free, but anything beyond them is billed, so set a budget alert first.
>
> Oracle may reclaim Always Free VMs that stay almost idle for 7 days. A demo that is used now and then is normally fine.

You do **not** need to open ports 80/443 in the security list; the tunnel connects outbound.

## 2. Prepare the VM

```bash
ssh ubuntu@<VM_PUBLIC_IP>

sudo apt-get update && sudo apt-get -y upgrade
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker ubuntu
exit                                   # log out and back in so the docker group applies
ssh ubuntu@<VM_PUBLIC_IP>
docker compose version                 # should print v2.x or later
```

## 3. Copy the code to the VM

From your machine, in the project folder:

```bash
rsync -az --delete \
  --exclude '.env' --exclude 'node_modules' --exclude 'vendor' --exclude 'frontend/dist' \
  --exclude '.claude-flow' --exclude 'backend/storage/logs/*' \
  ./ ubuntu@<VM_PUBLIC_IP>:~/opexos/
```

(If the code is in a private Git repository, `git clone` it on the VM instead.)

The images are built on the VM itself, so they come out ARM-native with no extra steps.

## 4. Set up the public address (Cloudflare Tunnel)

### Option A: stable address on your own domain (recommended)
Needs a free Cloudflare account and a domain whose DNS is on Cloudflare.

1. Cloudflare dashboard → **Zero Trust → Networks → Tunnels → Create a tunnel** → type **Cloudflared**, name it `opexos-demo`.
2. On the install screen, copy the **token** (the long string after `--token`). Don't run the install command.
3. **Public hostname:** subdomain `opexos-demo`, your domain, service **HTTP**, URL **`web:8080`**. Save.
4. Your address is `https://opexos-demo.<your-domain>`.

### Option B: no domain (quick tunnel)
Free, no account, but **the address changes every time the tunnel container restarts**. Set it up after step 6:

```bash
docker run -d --name opexos-quick-tunnel --restart unless-stopped --network opexos_default \
  cloudflare/cloudflared:latest tunnel --no-autoupdate --url http://web:8080
sleep 10; docker logs opexos-quick-tunnel 2>&1 | grep -o 'https://[a-z0-9-]*\.trycloudflare\.com'
```

Then put that address in `PUBLIC_URL` (step 5) and run `docker compose up -d` to apply it.

## 5. Configure `.env` on the VM

```bash
cd ~/opexos
cp .env.demo.example .env
echo "APP_KEY=base64:$(openssl rand -base64 32)"   # paste into .env
echo "POSTGRES_PASSWORD=$(openssl rand -hex 24)"   # paste into .env
nano .env
```

Fill in:

| Variable | Value |
| --- | --- |
| `APP_KEY` | the generated `base64:…` value |
| `PUBLIC_URL` | `https://opexos-demo.<your-domain>` (or the trycloudflare address) |
| `CLOUDFLARE_TUNNEL_TOKEN` | the token from step 4A |
| `POSTGRES_PASSWORD` | the generated value |
| `COMPOSE_PROFILES` | `tunnel` for option A; **empty** for option B |

`COMPOSE_FILE` in `.env` makes plain `docker compose` use both compose files. No `-f` flags are needed on the VM.

## 6. Start the stack

```bash
cd ~/opexos
docker compose up -d --build        # first build on ARM takes about 5–10 minutes
docker compose ps
```

Expected: `migrate` and `storage-init` **Exited (0)**; `postgres`, `redis`, `clamav`, `api`, `web` **healthy**; `minio`,
`worker`, `scheduler` (and `cloudflared`) **Up**. ClamAV takes about 2 minutes to load its virus database on first start.

On every start the API runs the security check (`Security checks passed.` in `docker compose logs api`).

## 7. Load the demo data

In production the normal seeder deliberately skips demo data, so run the demo seeder explicitly. **Choose your own
demo password.** The one in the README is public.

```bash
docker compose exec -e DEMO_SEED_ALLOWED=true -e DEMO_PASSWORD='<your-demo-password>' \
  api php artisan db:seed --class=DemoSeeder --force
```

Run this **once**. It creates the five demo workspaces; every account gets `<your-demo-password>`.

## 8. Check it

```bash
curl -sI http://127.0.0.1:8080/demo-paper | head -1     # on the VM: HTTP/1.1 200 OK
```

In a browser:
- Workspace sign-in: `https://<PUBLIC_URL>/demo-paper` → `pm@demo-paper.demo`
- Platform admin: `https://<PUBLIC_URL>/login` → **Platform administrator sign-in** → `platform@opexos.demo`

---

## Day-2 operations

| Task | Command (in `~/opexos` on the VM) |
| --- | --- |
| Deploy new code | re-run the `rsync` from step 3, then `docker compose up -d --build` (migrations run automatically) |
| Status / logs | `docker compose ps` · `docker compose logs -f api` |
| Restart | `docker compose restart` |
| Stop | `docker compose stop` |
| Database backup | `docker compose exec -T postgres pg_dump -U postgres opexos \| gzip > ~/opexos-$(date +%F).sql.gz` |
| **Wipe everything** (all data) | `docker compose down -v` then steps 6–7 again |
| Free disk space | `docker image prune -f` |

Nightly backup (keeps 7 days):

```bash
mkdir -p ~/backups
( crontab -l 2>/dev/null; echo '30 2 * * * cd ~/opexos && docker compose exec -T postgres pg_dump -U postgres opexos | gzip > ~/backups/opexos-$(date +\%F).sql.gz && find ~/backups -name "*.sql.gz" -mtime +7 -delete' ) | crontab -
```

## Troubleshooting

| Symptom | Cause / fix |
| --- | --- |
| `api` keeps restarting | The startup security check failed. Run `docker compose logs api` and read the `FAIL` line. Usually `PUBLIC_URL` isn't `https://…`. |
| `migrate` exits non-zero | `docker compose logs migrate`. Often Postgres was still starting; run `docker compose up -d` again. |
| Uploads fail just after start | ClamAV is still loading (about 2 min). Wait for `clamav` to show `healthy`. |
| Tunnel shows a Cloudflare error page | The tunnel's public hostname must point to `http://web:8080`; check with `docker compose logs cloudflared`. |
| "These credentials do not match our records" for the platform admin | Use `/login` → **Platform administrator sign-in**, not a workspace sign-in page. |
| Out of memory / build killed | Give the VM more RAM (up to 24 GB is free) or add swap: `sudo fallocate -l 4G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile`. |

## Security notes for a public demo

- Only SSH is reachable directly; the app is reachable only through the tunnel (web is bound to `127.0.0.1`).
- Use your own `DEMO_PASSWORD`, a fresh `APP_KEY` and a random `POSTGRES_PASSWORD`.
- The internal database-role and MinIO passwords are fixed in `docker-compose.yml` / `docker/postgres/init.sql`.
  They aren't reachable from outside the Docker network, but change them before putting anything other than
  synthetic data on this VM.
- No mail server is configured, so emails (e.g. password resets) are only written to the log.
