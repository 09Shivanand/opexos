<?php

namespace App\Modules\Files\Http\Controllers;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a file from a non-S3 disk through a temporary signed URL (the signature is
 * verified by the "signed" middleware). On S3 the signed URL points straight at the bucket.
 */
final class FileDownloadController
{
    public function __invoke(Request $request, TenantContext $context, string $file): StreamedResponse
    {
        $tenant = $context->runAsPlatform(fn () => Tenant::query()->find($request->query('t')));
        abort_if($tenant === null || ! $tenant->isActive(), 404);

        return $context->runAs($tenant, function () use ($file) {
            $stored = StoredFile::query()->findOrFail($file);

            return Storage::disk($stored->disk)->download($stored->path, $stored->original_name, [
                'Content-Type' => $stored->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }
}
