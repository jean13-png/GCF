<?php
namespace App\Core;

use App\Models\Parametre;

/**
 * Règles de calcul et de mode de paiement des réservations de salles.
 *
 * - Durée facturée : arrondie au quart d'heure supérieur (1 h 10 → 1,25 h).
 * - Montant : tarif horaire × durée facturée, arrondi au franc CFA.
 * - Pays couvert par FedaPay → paiement en ligne ; sinon paiement manuel
 *   (dépôt avec captures, ou espèces validées par l'administration).
 */
final class Paiement
{
    public const MODE_FEDAPAY = 'FEDAPAY';
    public const MODE_MANUEL = 'MANUEL';

    public static function paysFedapay(): array
    {
        return array_map('strtoupper', (array) config('paiement.fedapay_pays', []));
    }

    /**
     * Pays couvert ET FedaPay configuré → paiement en ligne.
     * Sans clé FedaPay, le paiement manuel prend le relais (sinon le demandeur ne pourrait pas payer).
     */
    public static function modePourPays(?string $code): string
    {
        $couvert = in_array(strtoupper((string) $code), self::paysFedapay(), true);
        return $couvert && FedaPay::disponible() ? self::MODE_FEDAPAY : self::MODE_MANUEL;
    }

    /** Durée en heures, arrondie au quart d'heure supérieur. 0 si la fin n'est pas après le début. */
    public static function dureeFacturee(string $debut, string $fin): float
    {
        $minutes = self::minutesDuJour($fin) - self::minutesDuJour($debut);
        if ($minutes <= 0) {
            return 0.0;
        }
        return round((int) ceil($minutes / 15) * 0.25, 2);
    }

    /** Montant en FCFA, ou null si la salle n'a pas de tarif (aucun paiement demandé). */
    public static function montant(?float $tarifHoraire, float $duree): ?int
    {
        if ($tarifHoraire === null || $tarifHoraire <= 0 || $duree <= 0) {
            return null;
        }
        return (int) round($tarifHoraire * $duree);
    }

    public static function jeton(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Numéro de dépôt configuré par l'administration (vide = dépôt non proposé). */
    public static function numeroDepot(): string
    {
        return trim(Parametre::get('paiement_numero_depot'));
    }

    public static function operateurDepot(): string
    {
        return trim(Parametre::get('paiement_operateur_depot'));
    }

    private static function minutesDuJour(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($heure, 0, 5)));
        return $h * 60 + $m;
    }
}
