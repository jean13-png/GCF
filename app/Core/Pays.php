<?php
namespace App\Core;

/** Pays proposés sur le formulaire de réservation (code ISO 3166-1 alpha-2 => nom). */
final class Pays
{
    private const LISTE = [
        'BJ' => 'Bénin', 'TG' => 'Togo', 'CI' => "Côte d'Ivoire", 'SN' => 'Sénégal', 'NE' => 'Niger',
        'BF' => 'Burkina Faso', 'ML' => 'Mali', 'GN' => 'Guinée', 'GW' => 'Guinée-Bissau', 'MR' => 'Mauritanie',
        'CM' => 'Cameroun', 'GA' => 'Gabon', 'CG' => 'Congo', 'CD' => 'RD Congo', 'TD' => 'Tchad',
        'CF' => 'Centrafrique', 'GQ' => 'Guinée équatoriale', 'GH' => 'Ghana', 'NG' => 'Nigeria',
        'MA' => 'Maroc', 'DZ' => 'Algérie', 'TN' => 'Tunisie', 'MG' => 'Madagascar', 'KE' => 'Kenya',
        'RW' => 'Rwanda', 'BI' => 'Burundi', 'ET' => 'Éthiopie', 'LB' => 'Liban',
        'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'CA' => 'Canada', 'DE' => 'Allemagne',
        'IT' => 'Italie', 'ES' => 'Espagne', 'PT' => 'Portugal', 'GB' => 'Royaume-Uni', 'US' => 'États-Unis',
        'XX' => 'Autre pays',
    ];

    /** @return array<string, string> trié par nom, « Autre pays » en dernier */
    public static function liste(): array
    {
        $liste = self::LISTE;
        $autre = $liste['XX'];
        unset($liste['XX']);
        uasort($liste, static function (string $a, string $b): int {
            $cle = static fn (string $nom): string => strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom));
            return $cle($a) <=> $cle($b);
        });
        $liste['XX'] = $autre;
        return $liste;
    }

    public static function valide(string $code): bool
    {
        return array_key_exists(strtoupper($code), self::LISTE);
    }

    public static function nom(string $code): string
    {
        return self::LISTE[strtoupper($code)] ?? $code;
    }
}
