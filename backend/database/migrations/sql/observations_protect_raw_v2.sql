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
                    NEW.client_uuid, NEW.payload_hash, NEW.captured_at, NEW.submitted_at, NEW.supersedes_id, NEW.correction_reason, NEW.sampling_slot_id,
                    NEW.location_id, NEW.distance_m, NEW.material, NEW.process_map_step_id, NEW.case_ref)
                   IS DISTINCT FROM
                   (OLD.study_id, OLD.session_id, OLD.observer_id, OLD.process_node_id, OLD.study_element_id, OLD.operator_id,
                    OLD.team_id, OLD.shift_id, OLD.batch_id, OLD.equipment_id, OLD.cycle_no, OLD.started_at, OLD.ended_at,
                    OLD.duration_ms, OLD.performance_rating, OLD.quantity, OLD.unit, OLD.notes, OLD.tags, OLD.custom_fields,
                    OLD.client_uuid, OLD.payload_hash, OLD.captured_at, OLD.submitted_at, OLD.supersedes_id, OLD.correction_reason, OLD.sampling_slot_id,
                    OLD.location_id, OLD.distance_m, OLD.material, OLD.process_map_step_id, OLD.case_ref) THEN
                    RAISE EXCEPTION 'raw observation data is immutable once submitted (record a correction instead)' USING ERRCODE = '42501';
                END IF;

                IF NEW.status IS DISTINCT FROM OLD.status AND NOT (OLD.status = 'submitted' AND NEW.status IN ('superseded', 'voided')) THEN
                    RAISE EXCEPTION 'observation status cannot change from % to %', OLD.status, NEW.status USING ERRCODE = '42501';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
