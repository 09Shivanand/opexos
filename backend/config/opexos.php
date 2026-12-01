<?php

return [

    /*
    | Tenancy
    | The base domain is configuration, never code. When set, "acme.<base>" resolves the
    | "acme" workspace. Leave empty to rely on the X-Tenant header only.
    */
    'tenancy' => [
        'base_domain' => env('TENANCY_BASE_DOMAIN', ''),
        'header' => 'X-Tenant',
        // Hosts (first label) that are never tenant slugs.
        'reserved_slugs' => ['app', 'api', 'www', 'admin', 'platform', 'static', 'cdn', 'mail', 'status'],
    ],

    'auth' => [
        'token_ttl_minutes' => (int) env('SANCTUM_TOKEN_TTL_MINUTES', 480),
        // Upper bound a workspace may choose for its own token lifetime.
        'max_token_ttl_minutes' => (int) env('SANCTUM_MAX_TOKEN_TTL_MINUTES', 1440),
        'login_attempts_per_minute' => (int) env('LOGIN_ATTEMPTS_PER_MINUTE', 5),
        'password_min_length' => 12,
        'invitation_ttl_hours' => 72,
        'password_reset_ttl_minutes' => 60,
    ],

    // Public URL of the web app, used in e-mails. "{workspace}" is replaced by the slug.
    'app_url' => env('OPEXOS_APP_URL', env('FRONTEND_URL', 'http://localhost:5173')),

    'files' => [
        'disk' => env('FILES_DISK', env('FILESYSTEM_DISK', 'local')),
        'signed_url_minutes' => 10,
        // Allow-list per category: extensions => max size in MB.
        'categories' => [
            'evidence' => ['jpg' => 15, 'jpeg' => 15, 'png' => 15, 'mp4' => 200, 'wav' => 50, 'mp3' => 50, 'm4a' => 50, 'webm' => 200, 'pdf' => 25],
            'import' => ['csv' => 10],
            'branding' => ['png' => 2, 'jpg' => 2, 'jpeg' => 2],
            'report' => ['pdf' => 100, 'xlsx' => 100, 'csv' => 200],
            'document' => ['pdf' => 25, 'docx' => 25, 'xlsx' => 25, 'csv' => 25, 'jpg' => 15, 'png' => 15],
        ],
        'mime_types' => [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'mp4' => ['video/mp4'], 'webm' => ['video/webm', 'audio/webm'], 'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave'],
            'mp3' => ['audio/mpeg'], 'm4a' => ['audio/mp4', 'audio/x-m4a'], 'pdf' => ['application/pdf'],
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        ],
        // Virus scanning: "none" or "clamav" (clamd over TCP).
        'scanner' => env('FILES_VIRUS_SCANNER', 'none'),
        'clamav' => ['host' => env('CLAMAV_HOST', 'clamav'), 'port' => (int) env('CLAMAV_PORT', 3310)],
    ],

    // Workspace security defaults; each workspace may tighten them (tenants.settings.security).
    'security_defaults' => [
        'password_min_length' => 12,
        'token_ttl_minutes' => (int) env('SANCTUM_TOKEN_TTL_MINUTES', 480),
        'idle_timeout_minutes' => null,
        'notify_new_device_login' => false,
        'allowed_email_domains' => [],
        'show_operator_names' => true,
    ],

    /*
    | Defaults applied to new tenants. Nothing in the code assumes these values.
    */
    'tenant_defaults' => [
        'locale' => env('TENANT_DEFAULT_LOCALE', 'en'),
        'timezone' => env('TENANT_DEFAULT_TIMEZONE', 'Asia/Kolkata'),
        'currency' => env('TENANT_DEFAULT_CURRENCY', 'INR'),
        'unit_system' => env('TENANT_DEFAULT_UNIT_SYSTEM', 'metric'),
        'date_format' => env('TENANT_DEFAULT_DATE_FORMAT', 'dd MMM yyyy'),
    ],

    /*
    | AI provider (docs/architecture/06-ai-architecture-governance.md). "fake" is deterministic and
    | offline (tests, CI, demo). Real drivers: "anthropic" (Messages API) and "openai" (any
    | OpenAI-compatible chat completions endpoint). Keys come from the environment only.
    */
    'ai' => [
        'provider' => env('AI_PROVIDER', 'fake'),
        'paused' => (bool) env('AI_PAUSED', false),
        'model' => env('AI_MODEL', 'fake-1'),
        'api_key' => env('AI_API_KEY'),
        'base_url' => env('AI_BASE_URL'),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 60),
        'max_retries' => (int) env('AI_MAX_RETRIES', 2),
        'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 2000),
        'requests_per_minute' => (int) env('AI_REQUESTS_PER_MINUTE', 30),
        // USD per million tokens, for the cost estimate shown on the activity page.
        'price_in_per_mtok' => (float) env('AI_PRICE_IN_PER_MTOK', 0),
        'price_out_per_mtok' => (float) env('AI_PRICE_OUT_PER_MTOK', 0),
        'data_residency_note' => env('AI_DATA_RESIDENCY_NOTE', 'Prompts are sent to the configured AI provider. Operator names, user names and attachments are never included.'),
    ],


    // Request budgets (per minute unless noted). docs/security/security.md § Rate limits.
    'limits' => [
        'api_per_user' => (int) env('RATE_API_PER_USER', 300),
        'api_per_workspace' => (int) env('RATE_API_PER_WORKSPACE', 3000),
        'capture_per_user' => (int) env('RATE_CAPTURE_PER_USER', 600),
        'heavy_per_user' => (int) env('RATE_HEAVY_PER_USER', 10),
        'heavy_per_workspace_hour' => (int) env('RATE_HEAVY_PER_WORKSPACE_HOUR', 300),
    ],

    // Data protection (docs/security/data-protection.md). Days; null = keep.
    // Minimums are enforced again in the database for append-only history.
    'retention' => [
        'defaults' => [
            'audit_log_days' => 2555,          // 7 years
            'ai_interaction_days' => 730,
            'notification_days' => 180,
            'report_file_days' => null,
            'operator_name_days' => null,      // replace operator names by their code after N days without observations
        ],
        'minimums' => [
            'audit_log_days' => 365,
            'ai_interaction_days' => 180,
            'notification_days' => 30,
            'report_file_days' => 30,
            'operator_name_days' => 30,
        ],
    ],
    'exports' => ['expire_after_days' => (int) env('WORKSPACE_EXPORT_EXPIRE_DAYS', 7)],
    'workspace_deletion' => ['grace_days' => max(7, (int) env('WORKSPACE_DELETION_GRACE_DAYS', 30))],

    // Error tracking (Sentry-compatible envelope endpoint). Off when the DSN is empty.
    'errors' => [
        'dsn' => env('ERROR_TRACKING_DSN', env('SENTRY_LARAVEL_DSN')),
        'sample_rate' => (float) env('ERROR_TRACKING_SAMPLE_RATE', 1.0),
        'server_name' => env('ERROR_TRACKING_SERVER_NAME'),
    ],

    // Prometheus metrics at /metrics (bearer METRICS_TOKEN; empty = endpoint off).
    'metrics' => [
        'enabled' => (bool) env('METRICS_ENABLED', true),
        'token' => env('METRICS_TOKEN', ''),
    ],
];
