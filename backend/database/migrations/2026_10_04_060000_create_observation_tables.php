<?php

use App\Support\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observation_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->restrictOnDelete();
            $table->foreignUuid('observer_id')->constrained('users')->restrictOnDelete();
            $table->string('mode', 20);
            $table->string('device_label', 120)->nullable();
            $table->uuid('client_uuid');
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->string('notes', 2000)->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'study_id', 'status']);
        });
        DB::statement("ALTER TABLE observation_sessions ADD CONSTRAINT observation_sessions_mode_check CHECK (mode IN ('stopwatch','continuous','manual','sampling'))");
        DB::statement("ALTER TABLE observation_sessions ADD CONSTRAINT observation_sessions_status_check CHECK (status IN ('open','submitted'))");

        Schema::create('sampling_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->cascadeOnDelete();
            $table->unsignedInteger('interval_seconds');
            $table->boolean('randomised')->default(true);
            $table->unsignedBigInteger('seed');
            $table->timestampTz('window_start');
            $table->timestampTz('window_end');
            $table->foreignUuid('categories_scheme_id')->nullable()->constrained('classification_schemes')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['tenant_id', 'study_id']);
        });
        DB::statement('ALTER TABLE sampling_plans ADD CONSTRAINT sampling_plans_window_check CHECK (window_end > window_start)');

        Schema::create('observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('study_id')->constrained('studies')->restrictOnDelete();
            $table->foreignUuid('session_id')->nullable()->constrained('observation_sessions')->restrictOnDelete();
            $table->foreignUuid('observer_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('process_node_id')->nullable()->constrained('process_nodes')->restrictOnDelete();
            $table->foreignUuid('study_element_id')->nullable()->constrained('study_elements')->restrictOnDelete();
            $table->foreignUuid('operator_id')->nullable()->constrained('operators')->restrictOnDelete();
            $table->foreignUuid('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignUuid('shift_id')->nullable()->constrained('shifts')->restrictOnDelete();
            $table->foreignUuid('batch_id')->nullable()->constrained('batches')->restrictOnDelete();
            $table->foreignUuid('equipment_id')->nullable()->constrained('equipment')->restrictOnDelete();
            $table->uuid('sampling_slot_id')->nullable();
            $table->unsignedInteger('cycle_no')->nullable();
            $table->timestampTz('started_at', 3);
            $table->timestampTz('ended_at', 3)->nullable();
            $table->bigInteger('duration_ms');
            $table->unsignedSmallInteger('performance_rating')->nullable();
            $table->decimal('quantity', 18, 6)->nullable();
            $table->string('unit', 30)->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('tags')->default('[]');
            $table->jsonb('custom_fields')->default('{}');
            $table->uuid('client_uuid');
            $table->char('payload_hash', 64);
            $table->string('status', 20)->default('draft');
            $table->uuid('supersedes_id')->nullable();
            $table->string('correction_reason', 1000)->nullable();
            $table->string('voided_reason', 1000)->nullable();
            $table->foreignUuid('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('data_quality', 20)->default('ok');
            $table->string('data_quality_reason', 500)->nullable();
            $table->timestampTz('captured_at');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'study_id', 'started_at']);
            $table->index(['tenant_id', 'study_id', 'process_node_id']);
            $table->index(['tenant_id', 'study_id', 'observer_id']);
            $table->index('session_id');
            $table->index('supersedes_id');
        });
        Schema::table('observations', fn (Blueprint $table) => $table->foreign('supersedes_id')->references('id')->on('observations')->restrictOnDelete());
        DB::statement("ALTER TABLE observations ADD CONSTRAINT observations_status_check CHECK (status IN ('draft','submitted','superseded','voided'))");
        DB::statement("ALTER TABLE observations ADD CONSTRAINT observations_quality_check CHECK (data_quality IN ('ok','suspect','excluded'))");
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_element_check CHECK ((process_node_id IS NOT NULL) <> (study_element_id IS NOT NULL))');
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_duration_check CHECK (duration_ms >= 0)');
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_rating_check CHECK (performance_rating IS NULL OR performance_rating BETWEEN 30 AND 200)');
        DB::statement("CREATE INDEX observations_valid_idx ON observations (tenant_id, study_id, process_node_id) WHERE status = 'submitted' AND data_quality <> 'excluded'");

        Schema::create('sampling_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('plan_id')->constrained('sampling_plans')->cascadeOnDelete();
            $table->timestampTz('planned_at');
            $table->foreignUuid('observation_id')->nullable()->constrained('observations')->nullOnDelete();
            $table->string('status', 20)->default('due');

            $table->index(['tenant_id', 'plan_id', 'planned_at']);
        });
        DB::statement("ALTER TABLE sampling_slots ADD CONSTRAINT sampling_slots_status_check CHECK (status IN ('due','captured','missed'))");
        Schema::table('observations', fn (Blueprint $table) => $table->foreign('sampling_slot_id')->references('id')->on('sampling_slots')->nullOnDelete());

        Schema::create('observation_classifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('observation_id')->constrained('observations')->cascadeOnDelete();
            $table->foreignUuid('scheme_id')->constrained('classification_schemes')->restrictOnDelete();
            $table->foreignUuid('value_id')->constrained('classification_values')->restrictOnDelete();
            $table->string('source', 10)->default('human');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->string('reason', 500)->nullable();
            $table->uuid('ai_interaction_id')->nullable(); // FK added with ai_interactions
            $table->string('review_status', 20)->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'observation_id']);
            $table->index(['tenant_id', 'scheme_id', 'value_id']);
        });
        DB::statement("ALTER TABLE observation_classifications ADD CONSTRAINT observation_classifications_source_check CHECK (source IN ('human','default','ai'))");
        DB::statement("ALTER TABLE observation_classifications ADD CONSTRAINT observation_classifications_review_check CHECK (review_status IS NULL OR review_status IN ('pending','accepted','rejected'))");

        Schema::create('observation_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('observation_id')->constrained('observations')->restrictOnDelete();
            $table->foreignUuid('file_id')->constrained('files')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('caption', 500)->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'observation_id']);
        });
        DB::statement("ALTER TABLE observation_attachments ADD CONSTRAINT observation_attachments_kind_check CHECK (kind IN ('photo','video','audio','document'))");

        // ---- Raw data is immutable once submitted -----------------------------------------
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION observations_protect_raw() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'draft' THEN
                        RAISE EXCEPTION 'submitted observations cannot be deleted (void them instead)' USING ERRCODE = '42501';
                    END IF;
                    RETURN OLD;
                END IF;

                IF OLD.status = 'draft' THEN
                    RETURN NEW;
                END IF;

                IF (NEW.study_id, NEW.session_id, NEW.observer_id, NEW.process_node_id, NEW.study_element_id, NEW.operator_id,
                    NEW.team_id, NEW.shift_id, NEW.batch_id, NEW.equipment_id, NEW.cycle_no, NEW.started_at, NEW.ended_at,
                    NEW.duration_ms, NEW.performance_rating, NEW.quantity, NEW.unit, NEW.notes, NEW.tags, NEW.custom_fields,
                    NEW.client_uuid, NEW.payload_hash, NEW.captured_at, NEW.submitted_at, NEW.supersedes_id, NEW.correction_reason, NEW.sampling_slot_id)
                   IS DISTINCT FROM
                   (OLD.study_id, OLD.session_id, OLD.observer_id, OLD.process_node_id, OLD.study_element_id, OLD.operator_id,
                    OLD.team_id, OLD.shift_id, OLD.batch_id, OLD.equipment_id, OLD.cycle_no, OLD.started_at, OLD.ended_at,
                    OLD.duration_ms, OLD.performance_rating, OLD.quantity, OLD.unit, OLD.notes, OLD.tags, OLD.custom_fields,
                    OLD.client_uuid, OLD.payload_hash, OLD.captured_at, OLD.submitted_at, OLD.supersedes_id, OLD.correction_reason, OLD.sampling_slot_id) THEN
                    RAISE EXCEPTION 'raw observation data is immutable once submitted (record a correction instead)' USING ERRCODE = '42501';
                END IF;

                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (OLD.status = 'submitted' AND NEW.status IN ('superseded', 'voided')) THEN
                    RAISE EXCEPTION 'observation status cannot change from % to %', OLD.status, NEW.status USING ERRCODE = '42501';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER observations_immutable BEFORE UPDATE OR DELETE ON observations
                FOR EACH ROW EXECUTE FUNCTION observations_protect_raw();

            CREATE OR REPLACE FUNCTION observation_classifications_protect() RETURNS trigger AS $$
            DECLARE parent_status text;
            BEGIN
                SELECT status INTO parent_status FROM observations WHERE id = COALESCE(OLD.observation_id, NEW.observation_id);
                IF parent_status IS NULL OR parent_status = 'draft' THEN
                    RETURN COALESCE(NEW, OLD);
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'classifications of submitted observations are append-only' USING ERRCODE = '42501';
                END IF;
                -- Only the review state of AI suggestions may change.
                IF OLD.source = 'ai' AND (NEW.observation_id, NEW.scheme_id, NEW.value_id, NEW.source, NEW.confidence, NEW.ai_interaction_id)
                    IS NOT DISTINCT FROM (OLD.observation_id, OLD.scheme_id, OLD.value_id, OLD.source, OLD.confidence, OLD.ai_interaction_id) THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'classifications of submitted observations are append-only' USING ERRCODE = '42501';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER observation_classifications_immutable BEFORE UPDATE OR DELETE ON observation_classifications
                FOR EACH ROW EXECUTE FUNCTION observation_classifications_protect();

            CREATE OR REPLACE FUNCTION observation_attachments_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'observation evidence is append-only' USING ERRCODE = '42501';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER observation_attachments_immutable BEFORE UPDATE OR DELETE ON observation_attachments
                FOR EACH ROW EXECUTE FUNCTION observation_attachments_append_only();
        SQL);

        foreach (['observation_sessions', 'sampling_plans', 'observations', 'sampling_slots', 'observation_classifications', 'observation_attachments'] as $t) {
            Rls::enable($t);
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS observation_attachments_immutable ON observation_attachments;
            DROP TRIGGER IF EXISTS observation_classifications_immutable ON observation_classifications;
            DROP TRIGGER IF EXISTS observations_immutable ON observations;
        SQL);
        foreach (['observation_attachments', 'observation_classifications', 'sampling_slots', 'observations', 'sampling_plans', 'observation_sessions'] as $t) {
            if ($t === 'sampling_slots') {
                Schema::table('observations', fn (Blueprint $table) => $table->dropForeign(['sampling_slot_id']));
            }
            Schema::dropIfExists($t);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS observation_attachments_append_only(); DROP FUNCTION IF EXISTS observation_classifications_protect(); DROP FUNCTION IF EXISTS observations_protect_raw();');
    }
};
