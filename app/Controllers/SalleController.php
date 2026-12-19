<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\Flash;
use App\Core\Validator;
use App\Models\Salle;
use App\Models\SallePhoto;

final class SalleController
{
    public function index(): void
    {
        view('salles/index', ['salles' => Salle::tous()]);
    }

    public function form(?string $id = null): void
    {
        $salle = $id ? Salle::trouver((int) $id) : null;
        if ($id && $salle === null) {
            Flash::set('erreur', 'Cette salle n\'existe pas.');
            redirect('/salles');
        }
        view('salles/form', [
            'salle'  => $salle,
            'photos' => $salle ? SallePhoto::lister((int) $salle['id']) : [],
        ]);
    }

    public function enregistrer(): void
    {
        // Envoi trop lourd : PHP vide $_POST et $_FILES sans prévenir.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            Flash::set('erreur', 'L\'envoi est trop lourd. Réduisez la taille des photos puis réessayez.');
            redirect('/salles');
        }
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/salles');
        }
        $id = (int) ($_POST['id'] ?? 0);

        $v = new Validator($_POST);
        $v->required('nom', 'nom de la salle')->maxLength('nom', 'nom de la salle', 120)
          ->entier('capacite', 'capacité', 1, 2000)
          ->maxLength('equipements', 'équipements', 255)
          ->maxLength('localisation', 'localisation', 120);

        if ($v->echoue()) {
            Flash::set('erreur', $v->premierMessage());
            Flash::setOld($_POST);
            redirect($id ? "/salles/editer/$id" : '/salles/nouvelle');
        }

        // Photos : contrôle du total avant toute écriture.
        $existantes = $id > 0 ? SallePhoto::lister($id) : [];
        $idsExistantes = array_map(static fn (array $p): int => (int) $p['id'], $existantes);
        $aSupprimer = array_values(array_intersect(array_map('intval', $_POST['supprimer_photo'] ?? []), $idsExistantes));
        $nouvelles = $this->fichiersPhotos();
        $total = count($existantes) - count($aSupprimer) + count($nouvelles);
        if ($total > SallePhoto::MAX) {
            Flash::set('erreur', 'Maximum ' . SallePhoto::MAX . ' photos par salle. Supprimez-en avant d\'en ajouter.');
            Flash::setOld($_POST);
            redirect($id ? "/salles/editer/$id" : '/salles/nouvelle');
        }

        if ($id > 0) {
            Salle::maj($id, $_POST);
            Auth::journaliser('SALLE_MODIFIEE', 'Salle #' . $id . ' · ' . $_POST['nom']);
            $message = 'Salle mise à jour.';
        } else {
            $id = Salle::creer($_POST);
            Auth::journaliser('SALLE_CREEE', 'Salle #' . $id . ' · ' . $_POST['nom']);
            $message = 'Salle créée.';
        }

        foreach ($aSupprimer as $photoId) {
            SallePhoto::supprimer($photoId, $id);
        }
        $erreurs = [];
        foreach ($nouvelles as $fichier) {
            $erreur = SallePhoto::ajouter($id, $fichier);
            if ($erreur !== null) {
                $erreurs[] = $erreur;
            }
        }
        if ($nouvelles !== [] || $aSupprimer !== []) {
            Auth::journaliser('SALLE_PHOTOS', 'Salle #' . $id . ' · ajout ' . count($nouvelles) . ' · suppression ' . count($aSupprimer));
        }

        if ($erreurs !== []) {
            Flash::set('erreur', $message . ' Certaines photos n\'ont pas été ajoutées : ' . implode(' ', array_unique($erreurs)));
        } else {
            Flash::set('succes', $message);
        }
        redirect('/salles');
    }

    public function maintenance(string $id): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/salles');
        }
        Salle::basculerMaintenance((int) $id);
        Auth::journaliser('SALLE_MAINTENANCE', 'Bascule maintenance salle #' . $id);
        Flash::set('succes', 'Statut de la salle mis à jour.');
        redirect('/salles');
    }

    /**
     * Normalise $_FILES['photos'] (champ multiple) en une liste de fichiers reçus.
     *
     * @return list<array{tmp_name:string,error:int,size:int}>
     */
    private function fichiersPhotos(): array
    {
        $brut = $_FILES['photos'] ?? null;
        if (!is_array($brut) || !isset($brut['error'])) {
            return [];
        }
        $liste = [];
        foreach ((array) $brut['error'] as $i => $erreur) {
            if ((int) $erreur === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $liste[] = [
                'tmp_name' => (string) $brut['tmp_name'][$i],
                'error'    => (int) $erreur,
                'size'     => (int) $brut['size'][$i],
            ];
        }
        return $liste;
    }
}
