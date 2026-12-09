<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Shared\Config\AppConfig;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Seule résolution de la variante des règles de fléchage (« compat_excel ») : le paramètre publié
 * dans PARAMETRES_EXERCICE à la date traitée, sinon SOF_COMPAT_EXCEL (AppConfig), sinon vrai.
 * Les traitements, le testeur de la page « Règles de fléchage » et les tests directs de tables
 * passent tous par ici : ils appliquent donc la même variante à la même date.
 */
final class VarianteFlechageService implements ResetInterface
{
    public const SOURCE_PARAMETRE = 'parametre';
    public const SOURCE_ENVIRONNEMENT = 'environnement';

    /** @var array<string, array{compat_excel: bool, source: string}> */
    private array $cache = [];

    public function __construct(
        private readonly ReferentielLecteur $lecteur,
        private readonly AppConfig $config,
    ) {
    }

    public function compatExcel(?\DateTimeImmutable $date = null): bool
    {
        return $this->resoudre($date)['compat_excel'];
    }

    public function variante(?\DateTimeImmutable $date = null): VarianteRegle
    {
        return VarianteRegle::depuisCompatExcel($this->compatExcel($date));
    }

    /**
     * Pour l'affichage : variante appliquée et d'où elle vient.
     *
     * @return array{compat_excel: bool, variante: string, libelle: string, source: string}
     */
    public function description(?\DateTimeImmutable $date = null): array
    {
        $r = $this->resoudre($date);

        return [
            'compat_excel' => $r['compat_excel'],
            'variante' => VarianteRegle::depuisCompatExcel($r['compat_excel'])->value,
            'libelle' => $r['compat_excel'] ? 'Compatible Excel' : 'Corrigée',
            'source' => $r['source'],
        ];
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @return array{compat_excel: bool, source: string}
     */
    private function resoudre(?\DateTimeImmutable $date): array
    {
        $date ??= new \DateTimeImmutable('today');
        $cle = $date->format('Y-m-d');
        if (isset($this->cache[$cle])) {
            return $this->cache[$cle];
        }

        try {
            $brut = $this->lecteur->parametre('compat_excel', $date);
        } catch (\Throwable) {
            // PARAMETRES_EXERCICE absent ou pas encore publié : repli sur la configuration.
            $brut = null;
        }
        if ($brut !== null && $brut !== '') {
            $valeur = filter_var($brut, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($valeur !== null) {
                return $this->cache[$cle] = ['compat_excel' => $valeur, 'source' => self::SOURCE_PARAMETRE];
            }
        }

        return $this->cache[$cle] = [
            'compat_excel' => $this->config->compatExcelParDefaut(),
            'source' => self::SOURCE_ENVIRONNEMENT,
        ];
    }
}
