<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PharmacySearch
{
    /** Longueur minimale d'un nom de médicament pour lancer une recherche. */
    private const MIN_TERM_LENGTH = 3;

    /**
     * Recherche les pharmacies qui déclarent le médicament en stock.
     *
     * @return array Liste de pharmacies (compatible avec l'ancienne signature).
     */
    public function search(
        string $medicineName,
        ?string $governorate = null,
        ?string $city = null,
        int $limit = 8
    ): array {
        return $this->searchWithTotal($medicineName, $governorate, $city, $limit)['items'];
    }

    /**
     * Même recherche, avec le nombre total de pharmacies trouvées
     * (au-delà de la limite affichée).
     *
     * @return array{items: array, total: int}
     */
    public function searchWithTotal(
        string $medicineName,
        ?string $governorate = null,
        ?string $city = null,
        int $limit = 8
    ): array {
        $medicineName = trim($medicineName);

        if (mb_strlen($medicineName) < self::MIN_TERM_LENGTH) {
            return ['items' => [], 'total' => 0];
        }

        $query = $this->baseQuery($medicineName, $governorate, $city);

        $total = (clone $query)
            ->distinct()
            ->count('pm.pharmacy_id');

        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        $rows = $query
            ->select([
                'p.id as pharmacy_id',
                'p.name as pharmacy_name',
                'p.address',
                'p.city',
                'p.region',
                'p.phone',
                'p.latitude',
                'p.longitude',
                'm.id as medicament_id',
                'm.name as medicament_name',
                'pm.declared_quantity',
                'pm.updated_stock_at',
            ])
            ->orderByDesc('pm.updated_stock_at')
            ->orderBy('p.name')
            ->limit($limit)
            ->get();

        $items = $rows->map(function ($row) {
            return [
                'pharmacy_id' => $row->pharmacy_id,
                'pharmacy_name' => $row->pharmacy_name,
                'address' => $row->address,
                'city' => $row->city,
                'governorate' => $row->region,
                'phone' => $row->phone,
                'latitude' => $row->latitude,
                'longitude' => $row->longitude,
                'medicament_id' => $row->medicament_id,
                'medicament_name' => $row->medicament_name,
                'quantity' => $row->declared_quantity,
                'updated_stock_at' => $row->updated_stock_at
                    ? Carbon::parse($row->updated_stock_at)->format('d/m/Y')
                    : null,
            ];
        })->all();

        return ['items' => $items, 'total' => $total];
    }

    // ---------------------------------------------------------------------

    private function baseQuery(
        string $medicineName,
        ?string $governorate,
        ?string $city
    ): Builder {
        $term = $this->like($medicineName);

        $query = DB::table('pharmacy_medicament as pm')
            ->join('medicaments as m', 'm.id', '=', 'pm.medicament_id')
            ->join('pharmacies as p', 'p.id', '=', 'pm.pharmacy_id')
            ->where('m.is_active', true)
            ->where('p.is_approved', true)
            ->where('p.verification_status', 'approved')
            ->where('pm.declared_quantity', '>', 0)
            // Nom commercial OU principe actif (ex. "paracétamol").
            ->where(function ($q) use ($term) {
                $q->where('m.name', 'LIKE', $term)
                  ->orWhere('m.active_ingredient', 'LIKE', $term);
            });

        // Gouvernorat : la base contient des valeurs comme "Gouvernorat Sfax",
        // "Gouvernorat La Manouba" ou "Gouvernorat Le Kef" : on cherche donc
        // le nom à l'intérieur de la valeur.
        if ($governorate !== null && trim($governorate) !== '') {
            $query->where('p.region', 'LIKE', $this->like($governorate));
        }

        // Ville / localité : la colonne city est parfois bruitée
        // ("Ariana Ville", "Non renseignée") : on regarde aussi l'adresse.
        if ($city !== null && trim($city) !== '') {
            $cityTerm = $this->like($city);

            $query->where(function ($q) use ($cityTerm) {
                $q->where('p.city', 'LIKE', $cityTerm)
                  ->orWhere('p.address', 'LIKE', $cityTerm);
            });
        }

        return $query;
    }

    /**
     * Prépare un motif LIKE "contient" en échappant % et _ saisis par l'utilisateur.
     */
    private function like(string $value): string
    {
        $escaped = str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            trim($value)
        );

        return '%' . $escaped . '%';
    }
}