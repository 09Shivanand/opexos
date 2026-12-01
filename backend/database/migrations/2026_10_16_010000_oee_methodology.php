<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 wave 2: OEE.
 *  - observations.reject_quantity: units rejected (scrap or rework) in a production count; `quantity` holds the good units.
 *  - equipment-state semantics for classification values (running, minor stop, breakdown, planned stop, no demand).
 *  - studies.method accepts `oee`.
 * The immutability trigger is extended in place so the new raw column is protected like the others.
 */
return new class extends Migration
{
    private const SEMANTICS = "'value_added','business_value_added','non_value_added','work','waiting','walking','searching','transport','handling','inspection','setup','cleaning','delay','idle','rework','documentation','communication','other','low','medium','high','critical'";

    private const STATES = "'running','minor_stop','breakdown','planned_stop','no_demand'";

    public function up(): void
    {
        DB::statement('ALTER TABLE observations ADD COLUMN reject_quantity numeric(18,6) NULL');
        DB::statement('ALTER TABLE observations ADD CONSTRAINT observations_reject_quantity_check CHECK (reject_quantity IS NULL OR reject_quantity >= 0)');
        $this->protect(true);

        DB::statement('ALTER TABLE classification_values DROP CONSTRAINT classification_values_semantic_check');
        DB::statement('ALTER TABLE classification_values ADD CONSTRAINT classification_values_semantic_check CHECK (semantic IS NULL OR semantic IN ('.self::SEMANTICS.','.self::STATES.'))');

        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling','process','smed','line_balancing','oee'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE studies DROP CONSTRAINT studies_method_check');
        DB::statement("ALTER TABLE studies ADD CONSTRAINT studies_method_check CHECK (method IN ('time','motion','time_motion','work_sampling','process','smed','line_balancing'))");
        DB::statement('ALTER TABLE classification_values DROP CONSTRAINT classification_values_semantic_check');
        DB::statement('ALTER TABLE classification_values ADD CONSTRAINT classification_values_semantic_check CHECK (semantic IS NULL OR semantic IN ('.self::SEMANTICS.'))');
        $this->protect(false);
        DB::statement('ALTER TABLE observations DROP CONSTRAINT observations_reject_quantity_check');
        DB::statement('ALTER TABLE observations DROP COLUMN reject_quantity');
    }

    /** Adds (or removes) reject_quantity in the immutable column list of the current trigger function. */
    private function protect(bool $add): void
    {
        $def = DB::selectOne("select pg_get_functiondef('observations_protect_raw'::regproc) as d")->d;
        $pairs = $add
            ? ['NEW.quantity, NEW.unit' => 'NEW.quantity, NEW.reject_quantity, NEW.unit', 'OLD.quantity, OLD.unit' => 'OLD.quantity, OLD.reject_quantity, OLD.unit']
            : ['NEW.quantity, NEW.reject_quantity, NEW.unit' => 'NEW.quantity, NEW.unit', 'OLD.quantity, OLD.reject_quantity, OLD.unit' => 'OLD.quantity, OLD.unit'];
        foreach ($pairs as $from => $to) {
            if (substr_count($def, $from) !== 1) {
                throw new RuntimeException("observations_protect_raw: expected exactly one “{$from}”.");
            }
            $def = str_replace($from, $to, $def);
        }
        DB::unprepared($def);
    }
};
