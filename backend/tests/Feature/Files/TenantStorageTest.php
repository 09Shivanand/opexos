<?php

namespace Tests\Feature\Files;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Files\Services\TenantStorage;
use App\Modules\Files\Services\VirusScanner;
use App\Modules\Operations\Jobs\ProcessDataImport;
use App\Support\Exceptions\DomainRuleViolation;
use App\Support\Exceptions\MissingTenantContext;
use App\Support\Queue\TenantAware;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantStorageTest extends TestCase
{
    public function test_keys_are_tenant_prefixed_and_urls_are_signed_and_tenant_bound(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeTenant('tenant-a');
        [$b] = $this->makeTenant('tenant-b');

        $file = $this->inTenant($a, fn () => app(TenantStorage::class)->storeContents('hello', 'notes.csv', 'import'));
        $this->assertStringStartsWith("tenants/{$a->id}/import/", $file->path);

        $url = $this->inTenant($a, fn () => app(TenantStorage::class)->temporaryUrl($file));
        $this->get($url)->assertOk()->assertHeader('Content-Disposition');
        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
        $this->get(str_replace("t={$a->id}", "t={$b->id}", $url))->assertForbidden();

        $this->expectException(DomainRuleViolation::class);
        $this->inTenant($b, fn () => app(TenantStorage::class)->temporaryUrl($file));
    }

    public function test_content_must_match_extension_and_images_are_re_encoded(): void
    {
        Storage::fake('local');
        [$a] = $this->makeTenant('tenant-a');

        $fake = UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;');
        try {
            $this->inTenant($a, fn () => app(TenantStorage::class)->store($fake, 'evidence'));
            $this->fail('accepted a non-image');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('does not match', $e->errors()['file'][0]);
        }

        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean().'APPENDED-PAYLOAD';
        $stored = $this->inTenant($a, fn () => app(TenantStorage::class)->store(UploadedFile::fake()->createWithContent('photo.jpg', $jpeg), 'evidence'));
        $bytes = $this->inTenant($a, fn () => app(TenantStorage::class)->contents($stored));
        $this->assertStringNotContainsString('APPENDED-PAYLOAD', $bytes);
        $this->assertSame('image/jpeg', $stored->mime_type);
    }

    public function test_infected_files_are_rejected(): void
    {
        Storage::fake('local');
        [$a] = $this->makeTenant('tenant-a');
        $this->app->bind(VirusScanner::class, fn () => new class implements VirusScanner
        {
            public function scan(string $absolutePath): ?string
            {
                return 'Eicar-Test-Signature';
            }
        });

        $this->expectException(ValidationException::class);
        $this->inTenant($a, fn () => app(TenantStorage::class)->store(UploadedFile::fake()->createWithContent('a.csv', "a,b\n"), 'import'));
    }

    public function test_tenant_aware_jobs_fail_closed_without_a_tenant(): void
    {
        $job = new class
        {
            public string $tenantId = '';
        };

        $this->expectException(MissingTenantContext::class);
        (new TenantAware)->handle($job, fn () => null);
    }

    public function test_a_job_cannot_be_dispatched_outside_a_tenant(): void
    {
        $this->expectException(MissingTenantContext::class);
        new ProcessDataImport('x', false);
    }

    public function test_tenant_aware_jobs_run_as_their_tenant(): void
    {
        [$a] = $this->makeTenant('tenant-a');
        $file = $this->inTenant($a, fn () => StoredFile::create(['disk' => 'local', 'path' => 'x', 'category' => 'import', 'original_name' => 'x.csv', 'mime_type' => 'text/csv', 'size_bytes' => 1, 'checksum_sha256' => str_repeat('a', 64)]));
        $job = new class
        {
            public string $tenantId = '';
        };
        $job->tenantId = $a->id;

        $seen = (new TenantAware)->handle($job, fn () => StoredFile::query()->find($file->id)?->id);
        $this->assertSame($file->id, $seen);
        $this->assertFalse($this->context()->hasTenant(), 'context restored afterwards');
    }
}
