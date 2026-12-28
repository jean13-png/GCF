<?php
namespace App\Models;

use App\Core\Database;

/** Paramètres simples de l'application (table parametres : cle, valeur). */
final class Parametre
{
    public static function get(string $cle, string $defaut = ''): string
    {
        $ligne = Database::selectOne('SELECT valeur FROM parametres WHERE cle = ?', [$cle]);
        return $ligne === null || $ligne['valeur'] === null ? $defaut : (string) $ligne['valeur'];
    }

    public static function set(string $cle, string $valeur): void
    {
        Database::execute(
            'INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)',
            [$cle, $valeur]
        );
    }
}
