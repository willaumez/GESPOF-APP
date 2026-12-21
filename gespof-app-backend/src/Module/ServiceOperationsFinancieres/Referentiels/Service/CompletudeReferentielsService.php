<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use Doctrine\DBAL\Connection;

/**
 * Complétude des référentiels du menu Configuration › Référentiels
 * (indicateur sidebar : point rouge si vide).
 */
final class CompletudeReferentielsService
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array{
     *   manquants: list<string>,
     *   items: list<array{id: string, libelle: string, nombre: int, manquant: bool}>
     * }
     */
    public function obtenir(): array
    {
        $nomenclature = $this->compter('sof_rubrique_recette') + $this->compter('sof_rubrique_depense');
        $items = [
            $this->item('sof-ref-nomenclature', 'Nomenclature SROT', $nomenclature),
            $this->item('sof-ref-tofe', 'Codes TOFE', $this->compter('sof_code_tofe')),
            $this->item(
                'sof-ref-flechage',
                'Règles de fléchage',
                $this->compter('sof_chaine_flechage') + $this->compter('sof_referentiel_ligne'),
            ),
            $this->item(
                'sof-ref-fiscal',
                'Recettes fiscales',
                min($this->compter('sof_fiscal_compte'), $this->compter('sof_fiscal_nature')),
            ),
            $this->item('sof-ref-tva', 'Remboursements TVA', $this->compter('sof_tva_compte')),
            $this->item(
                'sof-ref-correspondants',
                'Correspondants',
                min($this->compter('sof_correspondant_categorie'), $this->compter('sof_correspondant_compte')),
            ),
            $this->item(
                'sof-ref-recette-petrole',
                'Recettes pétrolières',
                $this->compter('sof_societe_petroliere') + $this->compterFamilleCompte('PETROLE'),
            ),
            $this->item('sof-ref-comptes', 'Comptes d\'extraction', $this->compter('sof_compte_extraction')),
            $this->item('sof-ref-postes', 'Postes comptables', $this->compter('sof_poste_comptable')),
            // Exclusions RAP : peut être vide légitimement — pas d'alerte.
        ];

        $manquants = [];
        foreach ($items as $item) {
            if ($item['manquant']) {
                $manquants[] = $item['id'];
            }
        }

        return [
            'manquants' => $manquants,
            'items' => $items,
        ];
    }

    /**
     * @return array{id: string, libelle: string, nombre: int, manquant: bool}
     */
    private function item(string $id, string $libelle, int $nombre): array
    {
        return [
            'id' => $id,
            'libelle' => $libelle,
            'nombre' => $nombre,
            'manquant' => $nombre < 1,
        ];
    }

    private function compter(string $table): int
    {
        try {
            return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));
        } catch (\Throwable) {
            return 0;
        }
    }

    private function compterFamilleCompte(string $famille): int
    {
        try {
            return (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM sof_compte_extraction WHERE famille = :famille',
                ['famille' => $famille],
            );
        } catch (\Throwable) {
            return 0;
        }
    }
}
