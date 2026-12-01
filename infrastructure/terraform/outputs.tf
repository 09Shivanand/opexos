output "load_balancer_dns" {
  description = "Point var.domain (CNAME / alias) here"
  value       = aws_lb.main.dns_name
}

output "ecr_api" {
  value = aws_ecr_repository.app["api"].repository_url
}

output "ecr_web" {
  value = aws_ecr_repository.app["web"].repository_url
}

output "cluster" {
  value = aws_ecs_cluster.main.name
}

output "private_subnets" {
  value = join(",", aws_subnet.private[*].id)
}

output "app_security_group" {
  value = aws_security_group.app.id
}

output "migrate_task_definition" {
  value = aws_ecs_task_definition.migrate.family
}

output "bootstrap_task_definition" {
  value = aws_ecs_task_definition.bootstrap.family
}

output "files_bucket" {
  value = aws_s3_bucket.files.bucket
}

output "secret_arn" {
  value = aws_secretsmanager_secret.app.arn
}
