<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture Oracle impossible (réseau, délai, erreur ORA-…), par opposition à une erreur de
 * paramètres. Même réponse HTTP que DonneesInvalidesException (400, message), mais
 * SofOracleLignesCache peut servir à la place la dernière lecture réussie.
 */
final class LectureOracleException extends DonneesInvalidesException
{
}
