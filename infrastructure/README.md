# Infrastructure — pilot environment

Terraform (works with Terraform ≥ 1.6 or OpenTofu ≥ 1.6) for the reference AWS topology in [deployment-guide.md](../docs/deployment/deployment-guide.md). Deployed by [`.github/workflows/deploy-pilot.yml`](../.github/workflows/deploy-pilot.yml). The local and demo stack stays `docker-compose.yml`.

```text
Route 53 / DNS ─► ALB (TLS 1.2+, HTTP→HTTPS, WAF: AWS common + bad inputs + rate per IP; /metrics refused)
                   └─► ECS Fargate (private subnets, two AZs)
                        web ×2 (nginx: SPA + /api → api:9000)      api ×N (php-fpm; security gate on start)
                        worker ×N (all queues, recycles at 512 MB)  scheduler ×1   clamav ×1
                        one-off: db-bootstrap (admin user), migrate (owner role)
                        ── Service Connect: api:9000, clamav:3310
                   RDS PostgreSQL 16 Multi-AZ (KMS, force SSL, PITR 35 days, DDL logged)
                   ElastiCache Redis 7 (TLS + auth, Multi-AZ)      S3 (private, versioned, KMS, TLS-only)
                   Secrets Manager (one JSON secret)                CloudWatch logs (90 days) + alarms → SNS e-mail
```

| File | Contents |
| --- | --- |
| `network.tf` | VPC, public/private subnets in two AZs, one NAT gateway, S3 gateway endpoint, security groups (ALB → web; app ↔ app; app → data) |
| `data.tf` | KMS key, RDS, Redis, S3 bucket, generated secrets |
| `ecr.tf` | Image repositories (immutable tags, scan on push) |
| `alb.tf` | Load balancer, listeners, WAF |
| `ecs.tf` | Cluster, IAM (task role limited to `tenants/*` in the bucket; no static AWS keys), task definitions, services |
| `monitoring.tf` | Alarms: API 5xx, unhealthy targets, database CPU and storage, Redis memory |

## Security choices
- The **runtime role** `opexos_app` is the only database user the services know. The **owner role** reaches only the one-off migrate task; the RDS **admin** user only the bootstrap task.
- Every API container runs `opexos:security-check` on start; in production any finding stops it, so a misconfigured release never takes traffic (the deployment circuit breaker rolls back).
- Workers read the same settings; `FILES_VIRUS_SCANNER=clamav` is set, as production requires.
- Secrets live in one Secrets Manager secret; Terraform generates them once and never reverts a rotated value (`ignore_changes`). Rotation: [runbooks.md § Rotate secrets](../docs/deployment/runbooks.md#rotate-secrets).

## First deploy
1. Create an S3 bucket + DynamoDB table for Terraform state; copy `backend.hcl.example` → repository secret `TF_BACKEND_HCL`.
2. Request an ACM certificate for the domain; copy `pilot.tfvars.example` → repository secret `TF_VARS` and fill it in.
3. Create an IAM role trusted by GitHub OIDC for this repository with rights to manage the resources above → secret `AWS_DEPLOY_ROLE_ARN`.
4. Run **Deploy pilot** with *bootstrap* ticked. It creates the infrastructure, pushes the images, runs `opexos:db-bootstrap` (roles + database), migrates as the owner, starts the services and checks `/health/ready` reports the deployed commit.
5. Point the domain at the `load_balancer_dns` output. Provision the first workspace: `aws ecs execute-command … api -- php artisan opexos:provision-tenant` (or the platform UI after `opexos:create-platform-admin`).

Later releases: push a `v*` tag or run the workflow without *bootstrap*. Migrations are expand/contract, so the previous release keeps running while the migrate task runs.

## Cost profile (pilot defaults)
2 × db.t4g.medium (Multi-AZ), 2 × cache.t4g.small, ~7 Fargate tasks (≈ 4.5 vCPU), one NAT gateway, ALB, WAF. Scale `api_count`, `worker_count`, `db_instance_class` with the sizing table in [performance.md](../docs/deployment/performance.md).

## Validation status
Checked in this repository: `tofu fmt -check` (syntax and style) and the deploy workflow's YAML. **Not yet run:** `tofu validate`/`plan` against the AWS provider (needs provider download and an AWS account) and a real apply. The workflow runs `tofu validate` before anything else; the first real deploy is the acceptance test for this folder.
