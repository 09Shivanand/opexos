variable "environment" {
  description = "Short environment name, e.g. pilot"
  type        = string
  default     = "pilot"
}

variable "region" {
  description = "AWS region (data residency: choose the customer's region)"
  type        = string
  default     = "ap-south-1"
}

variable "domain" {
  description = "Public host name, e.g. pilot.opexos.example"
  type        = string
}

variable "certificate_arn" {
  description = "ACM certificate for var.domain (and *.domain for subdomain workspaces)"
  type        = string
}

variable "tenancy_base_domain" {
  description = "Set to var.domain to allow <workspace>.<domain> addresses; empty for path-based only"
  type        = string
  default     = ""
}

variable "image_tag" {
  description = "Image tag (commit SHA) to run; set by the deploy workflow"
  type        = string
}

variable "vpc_cidr" {
  type    = string
  default = "10.40.0.0/16"
}

variable "db_instance_class" {
  type    = string
  default = "db.t4g.medium"
}

variable "db_allocated_storage_gb" {
  type    = number
  default = 50
}

variable "redis_node_type" {
  type    = string
  default = "cache.t4g.small"
}

variable "api_count" {
  type    = number
  default = 2
}

variable "worker_count" {
  type    = number
  default = 1
}

variable "alarm_email" {
  description = "Receives CloudWatch alarms"
  type        = string
}

variable "ai_provider" {
  description = "fake | anthropic | openai"
  type        = string
  default     = "fake"
}

variable "ai_model" {
  type    = string
  default = ""
}

variable "ai_data_residency_note" {
  type    = string
  default = "AI assistance is off for this pilot."
}

variable "error_tracking_dsn" {
  description = "Sentry-compatible DSN; empty disables error tracking"
  type        = string
  default     = ""
  sensitive   = true
}

variable "waf_rate_limit_per_5min" {
  description = "Requests per IP per 5 minutes before WAF blocks"
  type        = number
  default     = 3000
}
