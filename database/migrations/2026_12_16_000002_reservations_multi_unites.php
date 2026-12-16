<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation', function (Blueprint $table) {
            // NULL signifie une réservation historique à une unité ; le groupe est un instantané immuable.
            $table->jsonb('details_unites')->nullable();
        });

        Schema::create('reservation_unite', function (Blueprint $table) {
            $table->foreignId('reservation_id')->constrained('reservation');
            $table->foreignId('unite_id')->constrained('unite');
            $table->primary(['reservation_id', 'unite_id']);
            $table->index('unite_id');
        });

        DB::statement('ALTER TABLE occupation_unite DROP CONSTRAINT occupation_unite_reservation_id_unique');
        DB::statement('ALTER TABLE occupation_unite ADD CONSTRAINT occupation_reservation_unite_unique UNIQUE (reservation_id, unite_id)');

        // Le groupe est vérifié AVANT la création du dossier et n'est jamais modifiable après.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION verifier_reservation_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                nb integer;
                nb_distinct integer;
                nb_valides integer;
                total numeric;
                capacite_totale bigint;
                premiere_unite bigint;
                residence_principale bigint;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.details_unites IS DISTINCT FROM OLD.details_unites OR
                       (OLD.details_unites IS NOT NULL AND (
                           NEW.unite_id IS DISTINCT FROM OLD.unite_id OR
                           NEW.client_id IS DISTINCT FROM OLD.client_id OR
                           NEW.date_arrivee IS DISTINCT FROM OLD.date_arrivee OR
                           NEW.date_depart IS DISTINCT FROM OLD.date_depart OR
                           NEW.nombre_personnes IS DISTINCT FROM OLD.nombre_personnes
                       )) THEN
                        RAISE EXCEPTION 'Le groupe, le client et les dates sont figés.' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END IF;
                IF NEW.details_unites IS NULL THEN RETURN NEW; END IF;
                IF NEW.origine <> 'plateforme' OR NEW.statut <> 'en_attente'
                    OR jsonb_typeof(NEW.details_unites) <> 'array' THEN
                    RAISE EXCEPTION 'Un groupe naît en attente sur la plateforme.' USING ERRCODE = '23514';
                END IF;
                nb := jsonb_array_length(NEW.details_unites);
                IF nb < 2 OR nb > 50 THEN
                    RAISE EXCEPTION 'Un groupe comprend de 2 à 50 unités physiques.' USING ERRCODE = '23514';
                END IF;

                IF EXISTS (SELECT 1 FROM jsonb_array_elements(NEW.details_unites) AS lignes(ligne)
                    WHERE jsonb_typeof(ligne) IS DISTINCT FROM 'object'
                       OR jsonb_typeof(ligne->'unite_id') IS DISTINCT FROM 'number'
                       OR jsonb_typeof(ligne->'montant_total') IS DISTINCT FROM 'number'
                       OR jsonb_typeof(ligne->'premiere_nuit') IS DISTINCT FROM 'number'
                       OR jsonb_typeof(ligne->'nom') IS DISTINCT FROM 'string'
                       OR COALESCE(ligne->>'unite_id', '') !~ '^[1-9][0-9]*$'
                       OR COALESCE(ligne->>'montant_total', '') !~ '^[1-9][0-9]*$'
                       OR COALESCE(ligne->>'premiere_nuit', '') !~ '^[1-9][0-9]*$'
                       OR length(trim(ligne->>'nom')) NOT BETWEEN 1 AND 255) THEN
                    RAISE EXCEPTION 'Détail des unités invalide.' USING ERRCODE = '23514';
                END IF;

                SELECT residence_id INTO residence_principale FROM unite WHERE id = NEW.unite_id;
                SELECT count(DISTINCT l.unite_id), count(u.id), sum(l.montant_total),
                    sum(u.capacite), min(l.unite_id)
                  INTO nb_distinct, nb_valides, total, capacite_totale, premiere_unite
                  FROM jsonb_to_recordset(NEW.details_unites) AS l(unite_id bigint, montant_total bigint, premiere_nuit bigint, nom text)
                  LEFT JOIN unite u ON u.id = l.unite_id AND u.active AND u.residence_id = residence_principale
                    AND l.premiere_nuit <= l.montant_total AND l.nom = u.nom;
                IF nb_distinct <> nb OR nb_valides <> nb OR total <> NEW.montant_total
                    OR premiere_unite <> NEW.unite_id OR NEW.nombre_personnes IS NULL
                    OR NEW.nombre_personnes < 1 OR NEW.nombre_personnes > capacite_totale THEN
                    RAISE EXCEPTION 'Unités, établissement, capacité ou total du groupe incohérents.' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER reservation_groupe_verifier BEFORE INSERT OR UPDATE ON reservation
                FOR EACH ROW EXECUTE FUNCTION verifier_reservation_groupe();

            -- La table de liens est dérivée de l'instantané ; aucun client SQL ne peut l'éditer directement.
            CREATE OR REPLACE FUNCTION proteger_reservation_unite() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP <> 'INSERT' OR pg_trigger_depth() < 2 THEN
                    RAISE EXCEPTION 'Les unités du dossier sont immuables.' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER reservation_unite_protegee BEFORE INSERT OR UPDATE OR DELETE ON reservation_unite
                FOR EACH ROW EXECUTE FUNCTION proteger_reservation_unite();

            CREATE OR REPLACE FUNCTION proteger_etablissement_unite_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.residence_id IS DISTINCT FROM OLD.residence_id
                    AND EXISTS (SELECT 1 FROM reservation_unite WHERE unite_id = OLD.id) THEN
                    RAISE EXCEPTION 'Une unité d’un dossier ne peut changer d’établissement.' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER unite_etablissement_groupe BEFORE UPDATE ON unite
                FOR EACH ROW EXECUTE FUNCTION proteger_etablissement_unite_groupe();

            CREATE OR REPLACE FUNCTION synchroniser_occupation_reservation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' AND NEW.details_unites IS NOT NULL THEN
                    INSERT INTO reservation_unite (reservation_id, unite_id)
                    SELECT NEW.id, l.unite_id
                    FROM jsonb_to_recordset(NEW.details_unites) AS l(unite_id bigint)
                    ORDER BY l.unite_id;
                END IF;

                IF NEW.statut IN ('en_attente', 'confirmee', 'arrivee_enregistree', 'hors_plateforme') THEN
                    IF NEW.details_unites IS NULL THEN
                        -- Comportement historique inchangé pour une seule unité.
                        UPDATE occupation_unite SET unite_id = NEW.unite_id,
                            periode = daterange(NEW.date_arrivee, NEW.date_depart, '[)')
                            WHERE reservation_id = NEW.id;
                        IF NOT FOUND THEN
                            INSERT INTO occupation_unite (unite_id, reservation_id, periode)
                            VALUES (NEW.unite_id, NEW.id, daterange(NEW.date_arrivee, NEW.date_depart, '[)'));
                        END IF;
                    ELSE
                        -- Les lignes existantes ne changent jamais d'unité. Après expiration, recréer toutes les occupations.
                        UPDATE occupation_unite SET periode = daterange(NEW.date_arrivee, NEW.date_depart, '[)')
                            WHERE reservation_id = NEW.id;
                        INSERT INTO occupation_unite (unite_id, reservation_id, periode)
                        SELECT u.unite_id, NEW.id, daterange(NEW.date_arrivee, NEW.date_depart, '[)')
                        FROM reservation_unite u
                        WHERE u.reservation_id = NEW.id AND NOT EXISTS (
                            SELECT 1 FROM occupation_unite o
                            WHERE o.reservation_id = NEW.id AND o.unite_id = u.unite_id
                        )
                        ORDER BY u.unite_id;
                    END IF;
                ELSE
                    DELETE FROM occupation_unite WHERE reservation_id = NEW.id;
                END IF;
                RETURN NEW;
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        if (DB::table('reservation')->whereNotNull('details_unites')->exists()) {
            throw new RuntimeException('Retour impossible : des dossiers multi-unités existent. Ne pas perdre leur historique.');
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION synchroniser_occupation_reservation() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.statut IN ('en_attente', 'confirmee', 'arrivee_enregistree', 'hors_plateforme') THEN
                    UPDATE occupation_unite
                       SET unite_id = NEW.unite_id, periode = daterange(NEW.date_arrivee, NEW.date_depart, '[)')
                     WHERE reservation_id = NEW.id;
                    IF NOT FOUND THEN
                        INSERT INTO occupation_unite (unite_id, reservation_id, periode)
                        VALUES (NEW.unite_id, NEW.id, daterange(NEW.date_arrivee, NEW.date_depart, '[)'));
                    END IF;
                ELSE
                    DELETE FROM occupation_unite WHERE reservation_id = NEW.id;
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::unprepared('DROP TRIGGER reservation_groupe_verifier ON reservation; DROP FUNCTION verifier_reservation_groupe();');
        DB::unprepared('DROP TRIGGER unite_etablissement_groupe ON unite; DROP FUNCTION proteger_etablissement_unite_groupe();');
        DB::unprepared('DROP TRIGGER reservation_unite_protegee ON reservation_unite; DROP FUNCTION proteger_reservation_unite();');
        DB::statement('ALTER TABLE occupation_unite DROP CONSTRAINT occupation_reservation_unite_unique');
        DB::statement('ALTER TABLE occupation_unite ADD CONSTRAINT occupation_unite_reservation_id_unique UNIQUE (reservation_id)');
        Schema::dropIfExists('reservation_unite');
        Schema::table('reservation', fn (Blueprint $table) => $table->dropColumn('details_unites'));
    }
};
