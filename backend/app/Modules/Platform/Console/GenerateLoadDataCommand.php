<?php

namespace App\Modules\Platform\Console;

use App\Modules\Configuration\Actions\ApplyIndustryTemplate;
use App\Modules\Configuration\Models\ClassificationScheme;
use App\Modules\Configuration\Models\ClassificationValue;
use App\Modules\Configuration\Services\TemplateRegistry;
use App\Modules\Engagement\Models\Project;
use App\Modules\Engagement\Models\Study;
use App\Modules\Engagement\Models\StudyMember;
use App\Modules\Engagement\Support\StudySettings;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Operations\Models\Batch;
use App\Modules\Operations\Models\Operator;
use App\Modules\Operations\Models\Shift;
use App\Modules\Organization\Actions\CreateOrgUnit;
use App\Modules\Organization\Models\OrgLevelType;
use App\Modules\Organization\Models\Organization;
use App\Modules\Platform\Actions\ProvisionTenant;
use App\Modules\Process\Actions\ImportProcessLibrary;
use App\Modules\Process\Models\ProcessNode;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds a SYNTHETIC high-volume workspace for performance testing (hardening §12.4):
 * by default 20 studies × 10,000 observations = 200,000 observations, 20 observers,
 * 40 operators, 50 batches, two shifts. Raw rows are bulk-inserted inside the tenant
 * context (RLS applies); classifications mirror what capture writes (element default
 * value class + motion category on a share of rows). Never runs in production.
 */
final class GenerateLoadDataCommand extends Command
{
    protected $signature = 'opexos:generate-load-data
        {slug=load-test : Workspace slug to create}
        {--studies=20 : Studies to create}
        {--per-study=10000 : Observations per study}
        {--seed=42 : Random seed (same seed, same data)}
        {--template=chemical : Industry template to apply}
        {--library= : Process library key to study (default: the template entry with the most elements)}';

    protected $description = 'Create a synthetic high-volume workspace for performance tests';

    public function handle(ProvisionTenant $provision, TenantContext $context, TemplateRegistry $registry, ApplyIndustryTemplate $apply, ImportProcessLibrary $import, CreateOrgUnit $createUnit): int
    {
        if (app()->isProduction()) {
            $this->error('Load data is never generated in production.');

            return self::FAILURE;
        }
        $slug = (string) $this->argument('slug');
        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->error("Workspace {$slug} already exists.");

            return self::FAILURE;
        }
        mt_srand((int) $this->option('seed'));
        $studies = max(1, (int) $this->option('studies'));
        $perStudy = max(1, (int) $this->option('per-study'));
        $password = (string) env('DEMO_PASSWORD', 'OpExOS-Demo-2026');
        $template = (string) $this->option('template');
        $library = (string) $this->option('library');

        // One transaction: a failed run leaves nothing behind.
        DB::beginTransaction();
        $tenant = $provision->handle(
            ['slug' => $slug, 'name' => 'Load Test Workspace', 'is_demo' => true, 'settings' => ['synthetic_data' => true, 'industry' => $template]],
            ['name' => 'Load Test Admin', 'email' => "admin@{$slug}.demo", 'password' => $password],
        )['tenant'];
        $version = $context->runAsPlatform(fn () => $registry->ensurePublished($template));
        $library = $library !== '' ? $library : self::largestEntry($version->definition['process_library'] ?? []);
        if ($library === null) {
            DB::rollBack();
            $this->error("Template {$template} has no process library entry with elements.");

            return self::FAILURE;
        }

        $started = microtime(true);
        $context->runAs($tenant, function () use ($tenant, $version, $apply, $import, $createUnit, $studies, $perStudy, $password, $slug, $template, $library) {
            $admin = User::query()->where('email', "admin@{$slug}.demo")->firstOrFail();
            $org = Organization::create(['code' => 'LTC', 'name' => 'Load Test Customer', 'industry_code' => $template]);
            $apply->handle($version, $admin, $org->id);
            $root = ProcessNode::query()->findOrFail($import->handle($version, $org->id, [$library])['root_ids'][0]);
            $elements = ProcessNode::query()->where('parent_id', $root->id)->orderBy('sort_order')->get()->values();
            $level = OrgLevelType::query()->where('allows_root', true)->orderBy('sort_order')->firstOrFail();
            $site = $createUnit->handle(['organization_id' => $org->id, 'level_type_id' => $level->id, 'code' => 'S-01', 'name' => 'Load test site']);

            $roles = Role::query()->pluck('id', 'key');
            $observers = collect(range(1, 20))->map(function ($i) use ($password, $slug, $roles, $tenant) {
                $u = User::create(['name' => sprintf('Observer %02d', $i), 'email' => sprintf('observer%02d@%s.demo', $i, $slug), 'password' => $password]);
                DB::table('user_roles')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'user_id' => $u->id, 'role_id' => $roles['observer'], 'organization_id' => null, 'created_at' => now()]);

                return $u;
            });
            $operators = collect(range(1, 40))->map(fn ($i) => Operator::create(['organization_id' => $org->id, 'code' => sprintf('OP-%03d', $i)]));
            $shifts = [Shift::create(['organization_id' => $org->id, 'code' => 'A', 'name' => 'Shift A', 'start_time' => '06:00', 'end_time' => '18:00', 'time_zone' => 'UTC']),
                Shift::create(['organization_id' => $org->id, 'code' => 'B', 'name' => 'Shift B', 'start_time' => '18:00', 'end_time' => '06:00', 'time_zone' => 'UTC'])];
            $batches = collect(range(1, 50))->map(fn ($i) => Batch::create(['organization_id' => $org->id, 'org_unit_id' => $site->id, 'batch_no' => sprintf('LT-%04d', $i), 'status' => 'completed']));

            $value = fn (string $scheme, string $code) => ClassificationValue::query()->where('code', $code)
                ->whereIn('scheme_id', ClassificationScheme::query()->where('code', $scheme)->select('id'))->first();
            $motion = collect(['wait', 'walk', 'search'])->map(fn ($c) => $value('motion', $c))->filter()->values();
            $defaults = $elements->mapWithKeys(fn ($n) => [$n->id => $n->default_value_class_value_id ? ClassificationValue::query()->find($n->default_value_class_value_id) : null]);
            $base = [240, 180, 420, 300, 360, 300, 150];

            $project = Project::create(['organization_id' => $org->id, 'code' => 'LT-P', 'name' => 'Load test programme', 'manager_id' => $admin->id, 'primary_org_unit_id' => $site->id]);
            $project->forceFill(['status' => 'active'])->save();
            $bar = $this->output->createProgressBar($studies * $perStudy);

            for ($s = 1; $s <= $studies; $s++) {
                $study = Study::create(['project_id' => $project->id, 'code' => sprintf('LT-S%02d', $s), 'name' => "Filter change load study {$s}", 'method' => 'time_motion',
                    'org_unit_id' => $site->id, 'process_node_id' => $root->id, 'planned_observation_count' => $perStudy,
                    'settings' => StudySettings::validate('time_motion', ['rating_method' => 'per_observation', 'allowance_method' => 'percent', 'allowance_percent' => 12])]);
                $study->forceFill(['status' => 'in_progress'])->save();
                $team = $observers->shuffle()->take(5);
                foreach ($team as $u) {
                    StudyMember::create(['study_id' => $study->id, 'user_id' => $u->id, 'role' => 'observer']);
                }
                StudyMember::create(['study_id' => $study->id, 'user_id' => $admin->id, 'role' => 'lead']);

                $obsRows = [];
                $classRows = [];
                $t = CarbonImmutable::parse('2026-06-01 06:00:00', 'UTC')->addDays($s);
                $cycle = [];
                $per = $elements->count();   // elements per cycle, whatever the library entry holds
                for ($i = 0; $i < $perStudy; $i++) {
                    $k = $i % $per;
                    $observer = $team[intdiv($i, $per) % $team->count()];
                    $cycle[$observer->id] = ($cycle[$observer->id] ?? 0) + ($k === 0 ? 1 : 0);
                    // Log-normal element time with an operator effect and occasional long waits.
                    $z = sqrt(-2 * log(max(1e-9, mt_rand() / mt_getrandmax()))) * cos(2 * M_PI * mt_rand() / mt_getrandmax());
                    $op = $operators[mt_rand(0, 39)];
                    $sec = (int) round($base[$k % count($base)] * exp(0.15 * $z) * (1 + (intval(substr($op->code, -1)) % 3) * 0.04));
                    $long = mt_rand(1, 100) <= 6;
                    if ($long) {
                        $sec += mt_rand(60, 400);
                    }
                    $id = (string) Str::uuid7();
                    $node = $elements[$k];
                    $obsRows[] = [
                        'id' => $id, 'tenant_id' => $tenant->id, 'study_id' => $study->id, 'observer_id' => $observer->id, 'process_node_id' => $node->id,
                        'operator_id' => $op->id, 'shift_id' => $shifts[$t->hour >= 6 && $t->hour < 18 ? 0 : 1]->id, 'batch_id' => $batches[intdiv($i, 140) % 50]->id,
                        'cycle_no' => $cycle[$observer->id], 'started_at' => $t, 'ended_at' => $t->addSeconds($sec), 'duration_ms' => $sec * 1000,
                        'performance_rating' => [90, 95, 100, 100, 105, 110][mt_rand(0, 5)], 'tags' => '[]', 'custom_fields' => '{}',
                        'client_uuid' => (string) Str::uuid(), 'payload_hash' => hash('sha256', $id), 'status' => 'submitted', 'data_quality' => 'ok',
                        'captured_at' => $t->addSeconds($sec), 'submitted_at' => $t->addSeconds($sec), 'created_at' => now(), 'updated_at' => now(),
                    ];
                    if ($d = $defaults[$node->id]) {
                        $classRows[] = ['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'observation_id' => $id, 'scheme_id' => $d->scheme_id, 'value_id' => $d->id, 'source' => 'default', 'created_at' => now()];
                    }
                    if (($long || mt_rand(1, 100) <= 10) && $motion->isNotEmpty()) {
                        $m = $long ? $motion[0] : $motion[mt_rand(0, $motion->count() - 1)];
                        $classRows[] = ['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'observation_id' => $id, 'scheme_id' => $m->scheme_id, 'value_id' => $m->id, 'source' => 'human', 'created_at' => now()];
                    }
                    $t = $t->addSeconds($sec + mt_rand(2, 20));
                    if (count($obsRows) >= 1000) {
                        DB::table('observations')->insert($obsRows);
                        DB::table('observation_classifications')->insert($classRows);
                        $bar->advance(count($obsRows));
                        [$obsRows, $classRows] = [[], []];
                    }
                }
                if ($obsRows) {
                    DB::table('observations')->insert($obsRows);
                    DB::table('observation_classifications')->insert($classRows);
                    $bar->advance(count($obsRows));
                }
            }
            $bar->finish();
            $this->newLine();
        });

        DB::commit();
        DB::statement('ANALYZE observations');
        DB::statement('ANALYZE observation_classifications');
        $this->info(sprintf('Workspace %s: %d observations in %.1f s. Sign in as admin@%s.demo or observer01@%s.demo.', $slug, $studies * $perStudy, microtime(true) - $started, $slug, $slug));

        return self::SUCCESS;
    }

    /** Key of the library entry with the most direct children (the elements a study times). */
    private static function largestEntry(array $nodes): ?string
    {
        $best = null;
        $most = 0;
        $walk = function (array $nodes) use (&$walk, &$best, &$most) {
            foreach ($nodes as $n) {
                $children = $n['children'] ?? [];
                if (count($children) > $most && empty(array_filter($children, fn ($c) => ! empty($c['children'])))) {
                    [$best, $most] = [$n['key'] ?? null, count($children)];
                }
                $walk($children);
            }
        };
        $walk($nodes);

        return $best;
    }
}
