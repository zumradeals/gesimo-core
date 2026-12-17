<?php

namespace App\Presentation;

use App\Noyau\Enums\Role;
use App\Noyau\Models\Utilisateur;
use App\Paiement\Models\Paiement;
use App\Sejours\Models\ProfilGerant;
use App\Sejours\Models\Residence;
use App\Sejours\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class Scenario
{
    public static function load(bool $empty = false): void
    {
        Reset::guard();
        DB::transaction(function () use ($empty) {
            $admin = self::person('Direction DÉMO', 1, Role::SuperAdmin);
            \App\Noyau\Services\Installation::terminer($admin);
            if ($empty) {
                return;
            }

            $destinations = ['Cocody', 'Marcory', 'Grand-Bassam', 'Assinie', 'San-Pédro', 'Yamoussoukro', 'Bouaké', 'Man'];
            $catalogue = [
                ['Hôtel Azur des Jardins', 'hotel', 0, 'Riviera', 'hotel', 'chambre', 'chambre', 4, 37000],
                ['Villa Le Patio des Sables', 'villa', 3, 'Bord de lagune', 'villa-piscine', 'villa', 'salon', 1, 135000],
                ['Auberge Les Sentiers Verts', 'auberge', 7, 'Quartier des collines', 'auberge', 'chambre', 'chambre-lodge', 4, 18000],
                ['Maison d’hôtes Nacre', 'maison_hotes', 2, 'Quartier France', 'maison-hotes', 'chambre', 'chambre-suite', 4, 27000],
                ['Résidence Les Reflets', 'residence_touristique', 1, 'Zone 4', 'cour-hotel', 'appartement', 'salon', 4, 45000],
                ['Appartements Le Cèdre', 'appartement_meuble', 0, 'Angré', 'appartement', 'appartement', 'appartement', 4, 30000],
                ['Hôtel Horizon des Lacs', 'hotel', 5, 'Centre', 'cour-hotel', 'chambre', 'chambre-suite', 4, 42000],
                ['Villa Les Alizés', 'villa', 4, 'Quartier balnéaire', 'villa-piscine', 'villa', 'salon', 1, 115000],
                ['Auberge La Canopée', 'auberge', 6, 'Air France', 'auberge', 'chambre', 'chambre-lodge', 4, 16000],
                ['Maison d’hôtes Les Hibiscus', 'maison_hotes', 2, 'Proche du littoral', 'maison-hotes', 'chambre', 'chambre', 4, 24000],
                ['Résidence L’Écrin', 'residence_touristique', 3, 'Lagune', 'hotel', 'appartement', 'appartement', 4, 59000],
                ['Appartements L’Épure', 'appartement_meuble', 1, 'Biétry', 'salon', 'studio', 'appartement', 4, 29000],
                ['Hôtel Terre & Lumière', 'hotel', 4, 'Centre', 'hotel', 'chambre', 'chambre-suite', 4, 34000],
                ['Villa Les Flamboyants', 'villa', 5, 'Quartier résidentiel', 'villa-piscine', 'villa', 'salon', 1, 95000],
                ['Auberge Le Repos des Monts', 'auberge', 7, 'Pied des collines', 'auberge', 'chambre', 'chambre-lodge', 4, 22000],
                ['Maison d’hôtes Savanes', 'maison_hotes', 6, 'Nimbo', 'maison-hotes', 'chambre', 'chambre', 4, 21000],
                ['Résidence Les Terrasses du Sud', 'residence_touristique', 4, 'Quartier résidentiel', 'cour-hotel', 'appartement', 'salon', 4, 39000],
                ['Appartements Clair Matin', 'appartement_meuble', 0, 'Deux Plateaux', 'appartement', 'studio', 'appartement', 1, 32000],
            ];
            $gerants = $clients = $unites = [];
            for ($i = 0; $i < 12; $i++) {
                $g = self::person('Partenaire DÉMO '.($i + 1), 100 + $i, Role::Gerant);
                $profil = ProfilGerant::pour($g);
                $doc = 'demo/identite-'.$g->id.'.txt';
                self::put('local', $doc, 'JUSTIFICATIF FICTIF — DÉMONSTRATION');
                $profil->documents()->create(['type' => 'identite', 'statut' => 'accepte', 'chemin' => $doc, 'verifie_par' => $admin->id, 'verifie_le' => now()]);
                $gerants[] = $g;
            }
            for ($i = 0; $i < 30; $i++) {
                $clients[] = self::person(['Awa', 'Mariam', 'Yao', 'Koffi', 'Fatou', 'Ibrahim'][$i % 6].' DÉMO '.($i + 1), 200 + $i, Role::Client);
            }
            $equipements = DB::table('equipement')->whereIn('code', ['climatisation', 'wifi'])->pluck('id')->all();
            foreach ($catalogue as $i => [$nom, $cat, $ville, $quartier, $photo, $type, $interieur, $n, $prix]) {
                $g = $gerants[$i % 12];
                $res = Residence::create([
                    'gerant_id' => $g->id, 'nom' => 'DÉMO '.$nom, 'categorie' => $cat,
                    'commune' => $destinations[$ville], 'quartier' => $quartier,
                    'reglement' => 'Séjour fictif. Arrivée à partir de 14 h, départ avant 11 h. Respect du calme et des espaces communs.',
                    'statut_verification' => 'verifiee', 'soumise_le' => now(), 'verifiee_par' => $admin->id,
                    'verifiee_le' => now(), 'mode_paiement' => 'total', 'politique_annulation' => 'flexible',
                ]);
                $res->photos()->create(['chemin' => self::photo($photo, 'r'.$res->id), 'ordre' => 0]);
                for ($j = 0; $j < $n; $j++) {
                    $cap = $type === 'villa' ? 6 : ($type === 'appartement' ? 4 : 2);
                    $u = $res->unites()->create(['nom' => ucfirst($type).' '.($j + 1).' · '.$nom, 'type' => $type, 'capacite' => $cap]);
                    $u->equipements()->sync($equipements);
                    $p = $prix + $j * 3000;
                    DB::table('tarif')->insert(['unite_id' => $u->id, 'type_periode' => 'standard', 'libelle' => 'Tarif par nuit DÉMO', 'prix_nuit' => $p, 'created_at' => now(), 'updated_at' => now()]);
                    $u->photos()->create(['residence_id' => $res->id, 'chemin' => self::photo($interieur, 'u'.$u->id), 'ordre' => 0]);
                    $unites[] = [$u, $p, $g];
                }
            }
            $avis = [
                'Accueil chaleureux, chambre bien entretenue et nuit paisible.',
                'Un cadre agréable pour se reposer après le trajet. Le retour du gérant était rapide.',
                'La literie était confortable et les indications d’arrivée très utiles.',
                'Nous avons apprécié le calme et la facilité de réservation.',
                'Bel espace, propre et lumineux. Nous reviendrions volontiers.',
            ];
            for ($i = 0; $i < 80; $i++) {
                [$u, $p, $g] = $unites[$i % count($unites)];
                $c = $clients[$i % count($clients)];
                $past = $i < 50;
                $debut = $past ? today()->subDays(5 + $i % 25) : today()->addDays(2 + $i % 20);
                $fin = $debut->copy()->addDays(2);
                $r = Reservation::create([
                    'unite_id' => $u->id, 'client_id' => $c->id, 'date_arrivee' => $debut->toDateString(),
                    'date_depart' => $fin->toDateString(), 'nombre_personnes' => 2,
                    'montant_total' => 2 * $p, 'acompte' => 2 * $p, 'solde' => 0,
                    'statut' => 'en_attente', 'origine' => 'plateforme', 'expire_le' => now()->addHours(2),
                    'cree_par' => $c->id,
                ]);
                if ($i >= 75) {
                    continue;
                }
                $pay = Paiement::create(['reservation_id' => $r->id, 'reference_geniuspay' => 'DEMO-AV09-'.$i, 'montant' => 2 * $p, 'mode' => 'sandbox']);
                DB::table('paiement')->where('id', $pay->id)->update(['statut' => 'reussi']);
                $r->update(['statut' => 'confirmee', 'expire_le' => null, 'commission_pourcentage' => 10]);
                DB::table('ecriture_comptable')->insert(['reservation_id' => $r->id, 'paiement_id' => $pay->id, 'type' => 'encaissement', 'montant' => 2 * $p, 'created_at' => now()]);
                if ($past) {
                    DB::table('checkin')->insert(['reservation_id' => $r->id, 'arrivee_le' => $debut, 'enregistre_par' => $g->id, 'depart_le' => $fin, 'depart_enregistre_par' => $g->id, 'created_at' => $debut, 'updated_at' => $fin]);
                    $r->update(['statut' => 'arrivee_enregistree']);
                    \App\Paiement\Services\Comptabilite::commission($r, (int) ($p / 5), $admin, "DÉMO");
                    \App\Paiement\Services\Comptabilite::partGerant($r, 2 * $p - (int) ($p / 5), $admin, "DÉMO");
                    $r->update(['statut' => 'terminee']);
                    DB::table('avis')->insert(['reservation_id' => $r->id, 'client_id' => $c->id, 'note' => 4 + $i % 2, 'commentaire' => 'DÉMO — '.$avis[$i % count($avis)], 'created_at' => $fin, 'updated_at' => $fin]);
                }
            }
        });
    }

    private static function person(string $name, int $n, Role $role): Utilisateur
    {
        $u = Utilisateur::create(['nom' => $name, 'telephone' => sprintf('070000%04d', $n), 'email' => "av09-$n@demo.invalid", 'mot_de_passe' => config('presentation.password')]);
        $u->attribuerRole($role);

        return $u;
    }

    private static function put(string $disk, string $path, string $contents): void
    {
        if (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Échec du stockage DÉMO.');
        }
    }

    private static function photo(string $name, string $id): string
    {
        $path = 'demo/'.$id.'.jpg';
        self::put('public', $path, file_get_contents(database_path('demo-images/'.$name.'.jpg')));

        return $path;
    }
}
