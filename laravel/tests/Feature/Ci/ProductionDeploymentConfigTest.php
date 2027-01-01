<?php

namespace Tests\Feature\Ci;

use Tests\TestCase;

class ProductionDeploymentConfigTest extends TestCase
{
    public function test_production_dockerfile_supports_postgres_persistent_logos_and_unprivileged_user(): void
    {
        $dockerfile = $this->readProjectFile('laravel/Dockerfile.prod');

        $this->assertStringContainsString('FROM composer:2', $dockerfile);
        $this->assertStringContainsString('FROM node:24', $dockerfile);
        $this->assertStringContainsString('FROM dunglas/frankenphp:1-php8.4-bookworm', $dockerfile);
        $this->assertStringContainsString('pdo_pgsql', $dockerfile);
        $this->assertStringContainsString('ln -s /app/storage/app/public /app/public/storage', $dockerfile);
        $this->assertStringContainsString('DEMO_MODE=false', $dockerfile);
        $this->assertStringContainsString('DB_CONNECTION=pgsql', $dockerfile);
        $this->assertStringContainsString('USER app', $dockerfile);
        $this->assertStringContainsString('ENTRYPOINT ["/app/scripts/start-prod.sh"]', $dockerfile);
    }

    public function test_production_entrypoint_uses_lf_refuses_demo_mode_and_never_wipes_database(): void
    {
        $script = $this->readProjectFile('laravel/scripts/start-prod.sh');

        $this->assertStringNotContainsString("\r", $script);
        $this->assertStringNotContainsString('migrate:fresh', $script);
        $this->assertStringContainsString('DEMO_MODE must not be true in production.', $script);
        $this->assertStringContainsString('exec php artisan "$@"', $script);
        $this->assertStringContainsString('exec frankenphp run --config /etc/frankenphp/Caddyfile', $script);
    }

    public function test_bootstrap_script_uses_lf_line_endings(): void
    {
        $script = $this->readProjectFile('laravel/scripts/gcp-bootstrap-prod.sh');

        $this->assertStringNotContainsString("\r", $script);
        $this->assertStringNotContainsString('gcloud sql instances create', $script);
        $this->assertStringContainsString('external PostgreSQL at ${DB_HOST}', $script);
        $this->assertStringContainsString('github-pool', $script);
        $this->assertStringContainsString("assertion.environment == 'production'", $script);
        $this->assertStringContainsString('drm-prod-sendgrid-api-key', $script);
    }

    public function test_production_workflow_uses_wif_external_postgres_gcs_and_sendgrid(): void
    {
        $workflow = $this->readProjectFile('.github/workflows/deploy-prod.yml');

        $this->assertStringNotContainsString('workflow_run:', $workflow);
        $this->assertStringContainsString('workflow_dispatch:', $workflow);
        $this->assertStringContainsString('tags:', $workflow);
        $this->assertStringContainsString("- 'v*'", $workflow);
        $this->assertStringContainsString('environment: production', $workflow);
        $this->assertStringContainsString('DEPLOY_SHA: ${{ github.sha }}', $workflow);
        $this->assertStringContainsString('ref: ${{ env.DEPLOY_SHA }}', $workflow);
        $this->assertStringContainsString('laravel/Dockerfile.prod', $workflow);
        $this->assertStringContainsString('google-github-actions/auth@v3', $workflow);
        $this->assertStringContainsString('workload_identity_provider', $workflow);
        $this->assertStringNotContainsString('credentials_json', $workflow);
        $this->assertStringContainsString('drm-prod-migrate', $workflow);
        $this->assertStringContainsString('drm-prod-reminders', $workflow);
        $this->assertStringContainsString('ProductionReferenceSeeder', $workflow);
        $this->assertStringContainsString('DB_HOST: ${{ vars.DB_HOST }}', $workflow);
        $this->assertStringContainsString('DB_DIRECT_HOST: ${{ vars.DB_DIRECT_HOST }}', $workflow);
        $this->assertStringContainsString("DB_SSLMODE || 'require'", $workflow);
        $this->assertStringContainsString("DB_POOLED || 'true'", $workflow);
        $this->assertStringContainsString('--max-instances 2', $workflow);
        $this->assertStringNotContainsString('--add-cloudsql-instances', $workflow);
        $this->assertStringNotContainsString('/cloudsql/', $workflow);
        $this->assertStringContainsString('type=cloud-storage', $workflow);
        $this->assertStringContainsString('mount-path=/app/storage/app/public', $workflow);
        $this->assertStringContainsString('smtp.sendgrid.net', $workflow);
        $this->assertStringContainsString('DEMO_MODE=false', $workflow);
        $this->assertStringContainsString('https://drm.catholic.work', $workflow);
        $this->assertStringNotContainsString('migrate:fresh', $workflow);
        $this->assertStringContainsString('drm-prod-ollama-api-key', $workflow);
        $this->assertStringContainsString("OLLAMA_BASE_URL || 'https://ollama.com'", $workflow);
        $this->assertStringContainsString("vars.OLLAMA_MODEL || 'gemma4:31b'", $workflow);
        $this->assertStringContainsString('AI_VERIFICATION_DRIVER=null', $workflow);
        $this->assertStringNotContainsString('gemini', strtolower($workflow));
    }

    public function test_production_reference_seeder_excludes_demo_and_local_seeders(): void
    {
        $seeder = $this->readProjectFile('laravel/database/seeders/ProductionReferenceSeeder.php');

        $this->assertStringContainsString('JurisdictionSeeder::class', $seeder);
        $this->assertStringContainsString('RoleDefinitionSeeder::class', $seeder);
        $this->assertStringContainsString('LiturgicalCalendarSeeder::class', $seeder);
        $this->assertStringContainsString('HolySeeSeeder::class', $seeder);
        $this->assertStringContainsString('UsccbCommitteeSeeder::class', $seeder);
        $this->assertStringNotContainsString('DemoSeeder', $seeder);
        $this->assertStringNotContainsString('LocalDevelopmentSeeder', $seeder);
    }

    public function test_bootstrap_app_trusts_cloud_run_proxies(): void
    {
        $bootstrap = $this->readProjectFile('laravel/bootstrap/app.php');

        $this->assertStringContainsString("trustProxies(at: '*')", $bootstrap);
    }

    private function readProjectFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 4).'/'.$relativePath;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
