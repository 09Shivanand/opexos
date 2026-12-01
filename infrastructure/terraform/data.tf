resource "aws_kms_key" "main" {
  description         = "${local.name} data at rest"
  enable_key_rotation = true
}

# ---- PostgreSQL ---------------------------------------------------------------------------
resource "aws_db_subnet_group" "main" {
  name       = local.name
  subnet_ids = aws_subnet.private[*].id
}

resource "aws_db_parameter_group" "main" {
  name   = "${local.name}-pg16"
  family = "postgres16"
  parameter {
    name  = "rds.force_ssl"
    value = "1"
  }
  parameter {
    name  = "log_min_duration_statement"
    value = "1000"
  }
  parameter {
    # Audit role and privilege changes (ALTER ROLE, GRANT …) — see runbooks.md.
    name  = "log_statement"
    value = "ddl"
  }
}

resource "random_password" "db_admin" {
  length  = 32
  special = false
}

resource "aws_db_instance" "main" {
  identifier                      = local.name
  engine                          = "postgres"
  engine_version                  = "16"
  instance_class                  = var.db_instance_class
  allocated_storage               = var.db_allocated_storage_gb
  max_allocated_storage           = var.db_allocated_storage_gb * 4
  storage_encrypted               = true
  kms_key_id                      = aws_kms_key.main.arn
  db_name                         = "postgres"
  username                        = "opexos_admin"
  password                        = random_password.db_admin.result
  multi_az                        = true
  db_subnet_group_name            = aws_db_subnet_group.main.name
  vpc_security_group_ids          = [aws_security_group.data.id]
  parameter_group_name            = aws_db_parameter_group.main.name
  backup_retention_period         = 35 # point-in-time recovery window
  backup_window                   = "20:00-21:00"
  maintenance_window              = "sun:21:30-sun:22:30"
  deletion_protection             = true
  skip_final_snapshot             = false
  final_snapshot_identifier       = "${local.name}-final"
  copy_tags_to_snapshot           = true
  performance_insights_enabled    = true
  performance_insights_kms_key_id = aws_kms_key.main.arn
  enabled_cloudwatch_logs_exports = ["postgresql"]
  auto_minor_version_upgrade      = true
}

# ---- Redis (cache + queues) -----------------------------------------------------------------
resource "aws_elasticache_subnet_group" "main" {
  name       = local.name
  subnet_ids = aws_subnet.private[*].id
}

resource "random_password" "redis" {
  length  = 48
  special = false
}

resource "aws_elasticache_replication_group" "main" {
  replication_group_id       = local.name
  description                = "OpExOS cache and queues"
  engine                     = "redis"
  engine_version             = "7.1"
  node_type                  = var.redis_node_type
  num_cache_clusters         = 2
  automatic_failover_enabled = true
  multi_az_enabled           = true
  subnet_group_name          = aws_elasticache_subnet_group.main.name
  security_group_ids         = [aws_security_group.data.id]
  at_rest_encryption_enabled = true
  kms_key_id                 = aws_kms_key.main.arn
  transit_encryption_enabled = true
  auth_token                 = random_password.redis.result
  snapshot_retention_limit   = 3
}

# ---- Object storage (attachments, imports, reports, exports) --------------------------------
resource "aws_s3_bucket" "files" {
  bucket = "${local.name}-files-${data.aws_caller_identity.current.account_id}"
}

resource "aws_s3_bucket_public_access_block" "files" {
  bucket                  = aws_s3_bucket.files.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket_versioning" "files" {
  bucket = aws_s3_bucket.files.id
  versioning_configuration { status = "Enabled" }
}

resource "aws_s3_bucket_server_side_encryption_configuration" "files" {
  bucket = aws_s3_bucket.files.id
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm     = "aws:kms"
      kms_master_key_id = aws_kms_key.main.arn
    }
    bucket_key_enabled = true
  }
}

resource "aws_s3_bucket_lifecycle_configuration" "files" {
  bucket = aws_s3_bucket.files.id
  rule {
    id     = "previous-versions"
    status = "Enabled"
    filter {}
    # Deleted or replaced files stay restorable for 35 days, matching database PITR.
    noncurrent_version_expiration { noncurrent_days = 35 }
    abort_incomplete_multipart_upload { days_after_initiation = 2 }
  }
}

resource "aws_s3_bucket_policy" "files_tls_only" {
  bucket = aws_s3_bucket.files.id
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Sid       = "DenyInsecureTransport"
      Effect    = "Deny"
      Principal = "*"
      Action    = "s3:*"
      Resource  = [aws_s3_bucket.files.arn, "${aws_s3_bucket.files.arn}/*"]
      Condition = { Bool = { "aws:SecureTransport" = "false" } }
    }]
  })
}

# ---- Secrets -------------------------------------------------------------------------------
resource "random_password" "app_key" {
  length = 32
}

resource "random_password" "db_owner" {
  length  = 32
  special = false
}

resource "random_password" "db_runtime" {
  length  = 32
  special = false
}

resource "random_password" "metrics" {
  length  = 40
  special = false
}

locals {
  secrets = {
    APP_KEY             = "base64:${base64encode(random_password.app_key.result)}"
    DB_ADMIN_PASSWORD   = random_password.db_admin.result
    DB_OWNER_PASSWORD   = random_password.db_owner.result
    DB_RUNTIME_PASSWORD = random_password.db_runtime.result
    REDIS_PASSWORD      = random_password.redis.result
    METRICS_TOKEN       = random_password.metrics.result
    ERROR_TRACKING_DSN  = var.error_tracking_dsn
    AI_API_KEY          = "" # set in Secrets Manager by hand when AI is switched on
  }
}

resource "aws_secretsmanager_secret" "app" {
  name       = "${local.name}/app"
  kms_key_id = aws_kms_key.main.arn
}

resource "aws_secretsmanager_secret_version" "app" {
  secret_id     = aws_secretsmanager_secret.app.id
  secret_string = jsonencode(local.secrets)
  lifecycle {
    # Values rotated in Secrets Manager (runbooks.md § Rotate secrets) are not reverted.
    ignore_changes = [secret_string]
  }
}
