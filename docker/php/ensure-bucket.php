<?php
// Creates the S3 bucket named by AWS_BUCKET if it is missing (MinIO does not auto-create buckets).
// Run once per start by the storage-init service in docker-compose.demo.yml.
require getcwd().'/vendor/autoload.php';
$s3 = new Aws\S3\S3Client([
    'version' => 'latest',
    'region' => getenv('AWS_DEFAULT_REGION') ?: 'us-east-1',
    'endpoint' => getenv('AWS_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'credentials' => ['key' => getenv('AWS_ACCESS_KEY_ID'), 'secret' => getenv('AWS_SECRET_ACCESS_KEY')],
]);
$bucket = getenv('AWS_BUCKET');
for ($i = 0; $i < 30; $i++) {
    try {
        if (! $s3->doesBucketExistV2($bucket)) { $s3->createBucket(['Bucket' => $bucket]); echo "created bucket $bucket\n"; }
        else { echo "bucket $bucket exists\n"; }
        exit(0);
    } catch (Throwable $e) { fwrite(STDERR, "waiting for storage: ".$e->getMessage()."\n"); sleep(2); }
}
exit(1);
