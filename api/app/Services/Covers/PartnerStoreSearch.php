<?php

namespace App\Services\Covers;

/**
 * Combines results from every supported storefront platform while keeping
 * one result list per requested title.
 */
class PartnerStoreSearch implements StoreSearch
{
    public function __construct(
        private readonly SallaStoreSearch $salla,
        private readonly MaisonEnnourSearch $maisonEnnour,
        private readonly ZakariyyaBooksSearch $zakariyyaBooks,
        private readonly ZiydiaBooksSearch $ziydiaBooks,
    ) {}

    public function searchMany(array $titles): array
    {
        $titles = array_values($titles);

        if ($titles === []) {
            return [];
        }

        $salla = $this->salla->searchMany($titles);
        $maison = $this->maisonEnnour->searchMany($titles);
        $zakariyya = $this->zakariyyaBooks->searchMany($titles);
        $ziydia = $this->ziydiaBooks->searchMany($titles);
        $results = [];

        foreach (array_keys($titles) as $index) {
            $results[$index] = array_merge(
                $salla[$index] ?? [],
                $maison[$index] ?? [],
                $zakariyya[$index] ?? [],
                $ziydia[$index] ?? [],
            );
        }

        return $results;
    }
}
