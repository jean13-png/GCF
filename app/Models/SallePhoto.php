<?php
namespace App\Models;

use App\Core\Database;

/**
 * Photos d'une salle : jusqu'à MAX photos, stockées dans public/uploads/salles.
 * Chaque image est revalidée et réencodée en JPEG (GD) : les métadonnées
 * (EXIF, GPS) sont supprimées et la taille est bornée.
 */
final class SallePhoto
{
    public const MAX = 5;
    private const TAILLE_MAX_OCTETS = 6 * 1024 * 1024;
    private const COTE_MAX = 1600;
    private const QUALITE = 82;

    public static function lister(int $salleId): array
    {
        return Database::select(
            'SELECT id, salle_id, fichier, ordre FROM salle_photos WHERE salle_id = ? ORDER BY ordre, id',
            [$salleId]
        );
    }

    /** Photos de plusieurs salles en une requête : [salle_id => [photo, …]]. */
    public static function pourSalles(array $salleIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $salleIds)));
        if ($ids === []) {
            return [];
        }
        $marques = implode(',', array_fill(0, count($ids), '?'));
        $lignes = Database::select(
            "SELECT id, salle_id, fichier, ordre FROM salle_photos WHERE salle_id IN ($marques) ORDER BY ordre, id",
            $ids
        );
        $groupes = [];
        foreach ($lignes as $ligne) {
            $groupes[(int) $ligne['salle_id']][] = $ligne;
        }
        return $groupes;
    }

    public static function compter(int $salleId): int
    {
        return (int) Database::selectOne('SELECT COUNT(*) AS n FROM salle_photos WHERE salle_id = ?', [$salleId])['n'];
    }

    public static function trouver(int $photoId): ?array
    {
        return Database::selectOne('SELECT * FROM salle_photos WHERE id = ?', [$photoId]);
    }

    /** Adresse publique d'une photo (préfixe identique aux fichiers statiques). */
    public static function url(string $fichier): string
    {
        $prefixe = defined('DEPUIS_RACINE') ? '/public' : '';
        return url($prefixe . '/uploads/salles/' . $fichier);
    }

    public static function dossierDisque(): string
    {
        return dirname(__DIR__, 2) . '/public/uploads/salles';
    }

    /**
     * Ajoute une photo envoyée. Retourne null si succès, sinon un message d'erreur lisible.
     *
     * @param array{tmp_name:string,error:int,size:int} $fichier
     */
    public static function ajouter(int $salleId, array $fichier): ?string
    {
        if (in_array($fichier['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return 'Une photo est trop lourde pour être envoyée. Réduisez-la puis réessayez.';
        }
        if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
            return 'Une photo n\'a pas pu être reçue.';
        }
        if ($fichier['size'] > self::TAILLE_MAX_OCTETS) {
            return 'Une photo dépasse 6 Mo.';
        }
        if (self::compter($salleId) >= self::MAX) {
            return 'Maximum ' . self::MAX . ' photos par salle.';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $type = $finfo->file($fichier['tmp_name']);
        $source = match ($type) {
            'image/jpeg' => @imagecreatefromjpeg($fichier['tmp_name']),
            'image/png'  => @imagecreatefrompng($fichier['tmp_name']),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($fichier['tmp_name']) : false,
            default      => false,
        };
        if ($source === false) {
            return 'Format non accepté : utilisez JPEG, PNG ou WebP.';
        }

        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $echelle = min(1, self::COTE_MAX / max($largeur, $hauteur));
        $nouvelleLargeur = max(1, (int) round($largeur * $echelle));
        $nouvelleHauteur = max(1, (int) round($hauteur * $echelle));

        $image = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
        $blanc = imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, $blanc);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);
        imagedestroy($source);

        $dossier = self::dossierDisque();
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            imagedestroy($image);
            return 'Impossible de préparer le dossier des photos.';
        }
        $nom = 'salle' . $salleId . '-' . bin2hex(random_bytes(8)) . '.jpg';
        $chemin = $dossier . '/' . $nom;
        $ok = imagejpeg($image, $chemin, self::QUALITE);
        imagedestroy($image);
        if (!$ok) {
            return 'La photo n\'a pas pu être enregistrée.';
        }
        @chmod($chemin, 0644);

        $ordre = self::compter($salleId) + 1;
        Database::insert(
            'INSERT INTO salle_photos (salle_id, fichier, ordre) VALUES (?, ?, ?)',
            [$salleId, $nom, $ordre]
        );
        return null;
    }

    /** Supprime une photo (fichier et ligne). Ne fait rien si elle n'appartient pas à la salle. */
    public static function supprimer(int $photoId, int $salleId): void
    {
        $photo = self::trouver($photoId);
        if ($photo === null || (int) $photo['salle_id'] !== $salleId) {
            return;
        }
        $chemin = self::dossierDisque() . '/' . basename($photo['fichier']);
        if (is_file($chemin)) {
            @unlink($chemin);
        }
        Database::execute('DELETE FROM salle_photos WHERE id = ?', [$photoId]);
    }
}
