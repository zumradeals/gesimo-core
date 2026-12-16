<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residence', function (Blueprint $table) {
            // Les anciennes annonces restent sans catégorie tant qu'elles ne sont pas qualifiées.
            $table->string('categorie', 30)->nullable();
            $table->index('categorie');
        });
        DB::statement("ALTER TABLE residence ADD CONSTRAINT residence_categorie_valide CHECK (categorie IN ('hotel', 'villa', 'auberge', 'maison_hotes', 'residence_touristique', 'appartement_meuble'))");
        DB::statement('ALTER TABLE unite DROP CONSTRAINT unite_type_valide');
        DB::statement("ALTER TABLE unite ADD CONSTRAINT unite_type_valide CHECK (type IN ('chambre', 'studio', 'appartement', 'villa'))");
    }

    public function down(): void
    {
        // Aucun effacement implicite des classifications ou des nouvelles unités.
        if (DB::table('residence')->whereNotNull('categorie')->exists() || DB::table('unite')->where('type', 'villa')->exists()) {
            throw new RuntimeException('Retour impossible sans sauvegarde et reclassement explicite des établissements et villas.');
        }
        DB::statement('ALTER TABLE unite DROP CONSTRAINT unite_type_valide');
        DB::statement("ALTER TABLE unite ADD CONSTRAINT unite_type_valide CHECK (type IN ('chambre', 'studio', 'appartement'))");
        DB::statement('ALTER TABLE residence DROP CONSTRAINT residence_categorie_valide');
        Schema::table('residence', function (Blueprint $table) {
            $table->dropIndex(['categorie']);
            $table->dropColumn('categorie');
        });
    }
};
