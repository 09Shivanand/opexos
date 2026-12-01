resource "aws_ecs_cluster" "main" {
  name = local.name
  setting {
    name  = "containerInsights"
    value = "enabled"
  }
}

resource "aws_service_discovery_http_namespace" "main" {
  name = local.name
}

resource "aws_cloudwatch_log_group" "app" {
  for_each          = toset(["api", "web", "worker", "scheduler", "clamav", "migrate"])
  name              = "/opexos/${var.environment}/${each.key}"
  retention_in_days = 90
  kms_key_id        = aws_kms_key.main.arn
}

# ---- IAM -----------------------------------------------------------------------------------
data "aws_iam_policy_document" "ecs_assume" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["ecs-tasks.amazonaws.com"]
    }
  }
}

resource "aws_iam_role" "execution" {
  name               = "${local.name}-execution"
  assume_role_policy = data.aws_iam_policy_document.ecs_assume.json
}

resource "aws_iam_role_policy_attachment" "execution" {
  role       = aws_iam_role.execution.name
  policy_arn = "arn:aws:iam::aws:policy/service-role/AmazonECSTaskExecutionRolePolicy"
}

resource "aws_iam_role_policy" "execution_secrets" {
  role = aws_iam_role.execution.id
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      { Effect = "Allow", Action = ["secretsmanager:GetSecretValue"], Resource = [aws_secretsmanager_secret.app.arn] },
      { Effect = "Allow", Action = ["kms:Decrypt"], Resource = [aws_kms_key.main.arn] },
    ]
  })
}

# The application reads and writes its own bucket only; no static AWS keys anywhere.
resource "aws_iam_role" "task" {
  name               = "${local.name}-task"
  assume_role_policy = data.aws_iam_policy_document.ecs_assume.json
}

resource "aws_iam_role_policy" "task" {
  role = aws_iam_role.task.id
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      { Effect = "Allow", Action = ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"], Resource = ["${aws_s3_bucket.files.arn}/tenants/*"] },
      { Effect = "Allow", Action = ["s3:ListBucket"], Resource = [aws_s3_bucket.files.arn] },
      { Effect = "Allow", Action = ["kms:Decrypt", "kms:GenerateDataKey"], Resource = [aws_kms_key.main.arn] },
    ]
  })
}

# ---- Task definitions ------------------------------------------------------------------------
locals {
  api_image = "${aws_ecr_repository.app["api"].repository_url}:${var.image_tag}"
  web_image = "${aws_ecr_repository.app["web"].repository_url}:${var.image_tag}"

  app_env = {
    APP_NAME               = "OpExOS"
    APP_ENV                = "production"
    APP_DEBUG              = "false"
    APP_URL                = "https://${var.domain}"
    APP_VERSION            = var.image_tag
    FRONTEND_URLS          = "https://${var.domain}"
    TENANCY_BASE_DOMAIN    = var.tenancy_base_domain
    TRUSTED_PROXIES        = "*"
    LOG_CHANNEL            = "json"
    LOG_LEVEL              = "info"
    DB_CONNECTION          = "pgsql"
    DB_HOST                = aws_db_instance.main.address
    DB_PORT                = "5432"
    DB_DATABASE            = "opexos"
    DB_SSLMODE             = "require"
    DB_USERNAME            = "opexos_app"
    REDIS_HOST             = "tls://${aws_elasticache_replication_group.main.primary_endpoint_address}"
    REDIS_PORT             = "6379"
    CACHE_STORE            = "redis"
    QUEUE_CONNECTION       = "redis"
    SESSION_DRIVER         = "array"
    FILESYSTEM_DISK        = "s3"
    AWS_BUCKET             = aws_s3_bucket.files.bucket
    AWS_DEFAULT_REGION     = var.region
    FILES_VIRUS_SCANNER    = "clamav"
    CLAMAV_HOST            = "clamav"
    CLAMAV_PORT            = "3310"
    AI_PROVIDER            = var.ai_provider
    AI_MODEL               = var.ai_model
    AI_DATA_RESIDENCY_NOTE = var.ai_data_residency_note
  }
  app_secrets = {
    APP_KEY            = "APP_KEY"
    DB_PASSWORD        = "DB_RUNTIME_PASSWORD"
    REDIS_PASSWORD     = "REDIS_PASSWORD"
    METRICS_TOKEN      = "METRICS_TOKEN"
    ERROR_TRACKING_DSN = "ERROR_TRACKING_DSN"
    AI_API_KEY         = "AI_API_KEY"
  }

  env     = { for k, v in local.app_env : k => { name = k, value = v } }
  secrets = { for k, v in local.app_secrets : k => { name = k, valueFrom = "${aws_secretsmanager_secret.app.arn}:${v}::" } }

  log = { for k in ["api", "web", "worker", "scheduler", "clamav", "migrate"] : k => {
    logDriver = "awslogs"
    options   = { "awslogs-group" = aws_cloudwatch_log_group.app[k].name, "awslogs-region" = var.region, "awslogs-stream-prefix" = k }
  } }
}

resource "aws_ecs_task_definition" "api" {
  family                   = "${local.name}-api"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 1024
  memory                   = 2048
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.task.arn
  container_definitions = jsonencode([{
    name         = "api"
    image        = local.api_image
    essential    = true
    portMappings = [{ name = "fpm", containerPort = 9000, protocol = "tcp" }]
    # The security gate runs on every start; in production any failure stops the container.
    environment      = values(merge(local.env, { SECURITY_CHECK = { name = "SECURITY_CHECK", value = "true" } }))
    secrets          = values(local.secrets)
    logConfiguration = local.log["api"]
  }])
}

resource "aws_ecs_task_definition" "web" {
  family                   = "${local.name}-web"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 256
  memory                   = 512
  execution_role_arn       = aws_iam_role.execution.arn
  container_definitions = jsonencode([{
    name             = "web"
    image            = local.web_image
    essential        = true
    portMappings     = [{ name = "http", containerPort = 8080, protocol = "tcp" }]
    logConfiguration = local.log["web"]
  }])
}

resource "aws_ecs_task_definition" "worker" {
  family                   = "${local.name}-worker"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 1024
  memory                   = 2048
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.task.arn
  container_definitions = jsonencode([{
    name             = "worker"
    image            = local.api_image
    essential        = true
    command          = ["php", "artisan", "queue:work", "--queue=default,reports,ai,aggregation,imports,notifications", "--tries=3", "--max-time=3600", "--memory=512"]
    environment      = values(local.env)
    secrets          = values(local.secrets)
    logConfiguration = local.log["worker"]
  }])
}

resource "aws_ecs_task_definition" "scheduler" {
  family                   = "${local.name}-scheduler"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 256
  memory                   = 512
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.task.arn
  container_definitions = jsonencode([{
    name             = "scheduler"
    image            = local.api_image
    essential        = true
    command          = ["php", "artisan", "schedule:work"]
    environment      = values(local.env)
    secrets          = values(local.secrets)
    logConfiguration = local.log["scheduler"]
  }])
}

resource "aws_ecs_task_definition" "clamav" {
  family                   = "${local.name}-clamav"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 512
  memory                   = 3072 # signature database needs ~1.5 GB
  execution_role_arn       = aws_iam_role.execution.arn
  container_definitions = jsonencode([{
    name             = "clamav"
    image            = "clamav/clamav:stable"
    essential        = true
    portMappings     = [{ name = "clamd", containerPort = 3310, protocol = "tcp" }]
    logConfiguration = local.log["clamav"]
  }])
}

# One-off tasks run by the deploy workflow. Only these receive owner or admin credentials.
resource "aws_ecs_task_definition" "migrate" {
  family                   = "${local.name}-migrate"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 512
  memory                   = 1024
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.task.arn
  container_definitions = jsonencode([{
    name      = "migrate"
    image     = local.api_image
    essential = true
    command   = ["true"]
    environment = values(merge(local.env, {
      DB_USERNAME         = { name = "DB_USERNAME", value = "opexos_owner" }
      DB_RUNTIME_USERNAME = { name = "DB_RUNTIME_USERNAME", value = "opexos_app" }
      RUN_MIGRATIONS      = { name = "RUN_MIGRATIONS", value = "true" }
    }))
    secrets          = values(merge(local.secrets, { DB_PASSWORD = { name = "DB_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_OWNER_PASSWORD::" } }))
    logConfiguration = local.log["migrate"]
  }])
}

resource "aws_ecs_task_definition" "bootstrap" {
  family                   = "${local.name}-db-bootstrap"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 256
  memory                   = 512
  execution_role_arn       = aws_iam_role.execution.arn
  container_definitions = jsonencode([{
    name      = "bootstrap"
    image     = local.api_image
    essential = true
    command   = ["php", "artisan", "opexos:db-bootstrap", "--database=opexos"]
    environment = values(merge(local.env, {
      DB_USERNAME         = { name = "DB_USERNAME", value = aws_db_instance.main.username }
      DB_DATABASE         = { name = "DB_DATABASE", value = "postgres" }
      DB_OWNER_USERNAME   = { name = "DB_OWNER_USERNAME", value = "opexos_owner" }
      DB_RUNTIME_USERNAME = { name = "DB_RUNTIME_USERNAME", value = "opexos_app" }
    }))
    secrets = [
      { name = "APP_KEY", valueFrom = "${aws_secretsmanager_secret.app.arn}:APP_KEY::" },
      { name = "DB_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_ADMIN_PASSWORD::" },
      { name = "DB_OWNER_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_OWNER_PASSWORD::" },
      { name = "DB_RUNTIME_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_RUNTIME_PASSWORD::" },
    ]
    logConfiguration = local.log["migrate"]
  }])
}

# ---- Services --------------------------------------------------------------------------------
locals {
  network = {
    subnets          = aws_subnet.private[*].id
    security_groups  = [aws_security_group.app.id]
    assign_public_ip = false
  }
}

resource "aws_ecs_service" "api" {
  name                   = "api"
  cluster                = aws_ecs_cluster.main.id
  task_definition        = aws_ecs_task_definition.api.arn
  desired_count          = var.api_count
  launch_type            = "FARGATE"
  enable_execute_command = true
  network_configuration {
    subnets          = local.network.subnets
    security_groups  = local.network.security_groups
    assign_public_ip = local.network.assign_public_ip
  }
  service_connect_configuration {
    enabled   = true
    namespace = aws_service_discovery_http_namespace.main.arn
    service {
      port_name      = "fpm"
      discovery_name = "api"
      client_alias {
        port     = 9000
        dns_name = "api" # nginx: upstream api:9000
      }
    }
  }
  deployment_circuit_breaker {
    enable   = true
    rollback = true
  }
}

resource "aws_ecs_service" "clamav" {
  name            = "clamav"
  cluster         = aws_ecs_cluster.main.id
  task_definition = aws_ecs_task_definition.clamav.arn
  desired_count   = 1
  launch_type     = "FARGATE"
  network_configuration {
    subnets          = local.network.subnets
    security_groups  = local.network.security_groups
    assign_public_ip = local.network.assign_public_ip
  }
  service_connect_configuration {
    enabled   = true
    namespace = aws_service_discovery_http_namespace.main.arn
    service {
      port_name      = "clamd"
      discovery_name = "clamav"
      client_alias {
        port     = 3310
        dns_name = "clamav"
      }
    }
  }
}

resource "aws_ecs_service" "web" {
  name            = "web"
  cluster         = aws_ecs_cluster.main.id
  task_definition = aws_ecs_task_definition.web.arn
  desired_count   = 2
  launch_type     = "FARGATE"
  network_configuration {
    subnets          = local.network.subnets
    security_groups  = local.network.security_groups
    assign_public_ip = local.network.assign_public_ip
  }
  load_balancer {
    target_group_arn = aws_lb_target_group.web.arn
    container_name   = "web"
    container_port   = 8080
  }
  service_connect_configuration {
    enabled   = true
    namespace = aws_service_discovery_http_namespace.main.arn
  }
  deployment_circuit_breaker {
    enable   = true
    rollback = true
  }
  depends_on = [aws_lb_listener.https, aws_ecs_service.api]
}

resource "aws_ecs_service" "worker" {
  name                   = "worker"
  cluster                = aws_ecs_cluster.main.id
  task_definition        = aws_ecs_task_definition.worker.arn
  desired_count          = var.worker_count
  launch_type            = "FARGATE"
  enable_execute_command = true
  network_configuration {
    subnets          = local.network.subnets
    security_groups  = local.network.security_groups
    assign_public_ip = local.network.assign_public_ip
  }
  service_connect_configuration {
    enabled   = true
    namespace = aws_service_discovery_http_namespace.main.arn
  }
}

resource "aws_ecs_service" "scheduler" {
  name            = "scheduler"
  cluster         = aws_ecs_cluster.main.id
  task_definition = aws_ecs_task_definition.scheduler.arn
  desired_count   = 1 # exactly one: scheduled jobs must not run twice
  launch_type     = "FARGATE"
  network_configuration {
    subnets          = local.network.subnets
    security_groups  = local.network.security_groups
    assign_public_ip = local.network.assign_public_ip
  }
  deployment_minimum_healthy_percent = 0
  deployment_maximum_percent         = 100
}
