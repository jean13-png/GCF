<?php
namespace App\Controllers;

use App\Core\Router;
use App\Models\Formation;
use App\Models\Salle;
use App\Models\SallePhoto;
use App\Models\SessionFormation;
use App\Models\User;

/**
 * Page d'accueil publique : présentation du centre, formations, salles,
 * chiffres clés et appels à l'action (inscription / demande de salle).
 */
final class HomeController
{
    public function accueil(): void
    {
        view('home/index', [
            'salles'           => Salle::actives(),
            'formations'       => array_slice(Formation::tous(true), 0, 3),
            'nbFormations'     => count(Formation::tous(true)),
            'sessionsOuvertes' => array_slice(SessionFormation::ouvertes(), 0, 3),
            'stats'            => [
                'salles'     => count(Salle::actives()),
                'formations' => count(Formation::tous(true)),
                'apprenants' => User::compterApprenants(),
                'sessions'   => count(SessionFormation::ouvertes()),
            ],
        ]);
    }

    /**
     * Page publique « Toutes les formations » : catalogue complet, atteint
     * depuis le bouton « Voir plus de formations » de l'accueil.
     */
    public function catalogue(): void
    {
        view('home/catalogue', [
            'formations' => Formation::tous(true),
        ]);
    }

    /**
     * Page publique « Nos salles » : présentation des salles actives,
     * leurs équipements et leur tarif horaire, avec accès à la demande.
     */
    public function salles(): void
    {
        $salles = Salle::actives();
        view('salles/publique', [
            'salles'  => $salles,
            'photos'  => SallePhoto::pourSalles(array_map(static fn (array $s): int => (int) $s['id'], $salles)),
        ]);
    }

    /** Page publique d'une salle : détails et toutes ses photos. Salle en maintenance ou inconnue : 404. */
    public function salleDetail(string $id): void
    {
        $salle = Salle::trouver((int) $id);
        if ($salle === null || (int) $salle['maintenance'] === 1) {
            Router::pageErreur(404, 'Salle introuvable', 'Cette salle n\'existe pas ou n\'est plus proposée à la réservation.');
        }
        view('salles/detail', [
            'salle'  => $salle,
            'photos' => SallePhoto::lister((int) $salle['id']),
        ]);
    }

    /**
     * Page publique « Comment ça marche » : les deux parcours,
     * inscription à une formation et demande de réservation de salle.
     */
    public function commentCaMarche(): void
    {
        view('home/comment-ca-marche', [
            'nbSalles' => Salle::compterActives(),
        ]);
    }
}
