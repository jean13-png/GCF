<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\Flash;
use App\Core\Mailer;
use App\Core\Pays;
use App\Core\Paiement;
use App\Core\Validator;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;

final class ReservationController
{
    private const TRANSITIONS = [
        'valider'  => 'CONFIRMEE',
        'refuser'  => 'REFUSEE',
        'occuper'  => 'OCCUPEE',
        'liberer'  => 'TERMINEE',
        'annuler'  => 'ANNULEE',
    ];

    public function index(): void
    {
        view('reservations/index', [
            'reservations' => Reservation::tous($_GET),
            'salles'       => Salle::tous(),
        ]);
    }

    /** Formulaire interne (personnel du centre connecté). */
    public function form(): void
    {
        view('reservations/form', [
            'salles' => Salle::actives(),
            'dispo'  => self::consommerPropositions(),
        ]);
    }

    /** Formulaire public de demande de réservation (page d'accueil → Réserver une salle). */
    public function formPublique(): void
    {
        view('reservations/publique', [
            'salles'       => Salle::actives(),
            'dispo'        => self::consommerPropositions(),
            // Salle choisie sur « Nos salles » (lien /reserver?salle=ID) : présélectionnée.
            'salleChoisie' => (int) ($_GET['salle'] ?? 0),
        ]);
    }

    /** Récupère (une seule fois) les propositions de disponibilité nées d'un refus de conflit. */
    private static function consommerPropositions(): ?array
    {
        $dispo = $_SESSION['dispo_conflit'] ?? null;
        unset($_SESSION['dispo_conflit']);
        return $dispo;
    }

    public function enregistrer(): void
    {
        $this->traiterDemande('/reservations', false);
    }

    public function enregistrerPublique(): void
    {
        $this->traiterDemande('/reserver', true);
    }

    /**
     * Traite une demande de réservation (dépôt interne ou public).
     * La demande naît « En attente » : la salle n'est acquise qu'après
     * validation par le gestionnaire.
     */
    private function traiterDemande(string $retour, bool $publique): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect($retour);
        }
        $v = new Validator($_POST);
        $v->required('salle_id', 'salle')->dans('salle_id', 'salle', array_map('strval', array_column(Salle::tous(), 'id')))
          ->required('demandeur_nom', 'nom du demandeur')->maxLength('demandeur_nom', 'nom du demandeur', 150)
          ->required('evenement', 'intitulé de l\'événement')->maxLength('evenement', 'intitulé de l\'événement', 200)
          ->required('date_reservation', 'date')->date('date_reservation', 'date')
          ->required('heure_debut', 'heure de début')->heure('heure_debut', 'heure de début')
          ->required('heure_fin', 'heure de fin')->heure('heure_fin', 'heure de fin')
          ->apres('heure_debut', 'heure_fin', 'début', 'fin')
          ->required('demandeur_email', 'e-mail')->email('demandeur_email', 'e-mail')
          ->entier('nb_personnes', 'nombre de personnes', 0, 2000);
        if ($publique) {
            $v->required('pays', 'pays du demandeur')->dans('pays', 'pays du demandeur', array_keys(Pays::liste()));
        }

        if ($v->echoue()) {
            Flash::set('erreur', $v->premierMessage());
            Flash::setOld($_POST);
            redirect($retour);
        }

        $salle = Salle::trouver((int) $_POST['salle_id']);
        if ($salle === null || (int) $salle['maintenance'] === 1) {
            Flash::set('erreur', 'Cette salle n\'est pas disponible (maintenance ou inexistante).');
            Flash::setOld($_POST);
            redirect($retour);
        }

        if (Reservation::conflitExiste((int) $_POST['salle_id'], $_POST['date_reservation'], $_POST['date_reservation'], $_POST['heure_debut'], $_POST['heure_fin'], null)) {
            // Refus + propositions concrètes : créneaux libres du jour et prochaines dates disponibles.
            $_SESSION['dispo_conflit'] = [
                'salle'        => $salle['nom'],
                'date'         => $_POST['date_reservation'],
                'debut'        => $_POST['heure_debut'],
                'fin'          => $_POST['heure_fin'],
                'propositions' => Reservation::propositions(
                    (int) $_POST['salle_id'],
                    $_POST['date_reservation'],
                    $_POST['heure_debut'],
                    $_POST['heure_fin']
                ),
            ];
            Flash::set('erreur', 'Désolé, la salle ' . $salle['nom'] . ' est déjà réservée le '
                . format_date_fr($_POST['date_reservation']) . ' de ' . format_heure($_POST['heure_debut'])
                . ' à ' . format_heure($_POST['heure_fin']) . '. Les disponibilités vous sont proposées juste en dessous.');
            Flash::setOld($_POST);
            redirect($retour);
        }

        // Montant calculé sur le tarif de la salle et la durée (quart d'heure supérieur).
        $duree = Paiement::dureeFacturee($_POST['heure_debut'], $_POST['heure_fin']);
        $montant = Paiement::montant($salle['tarif_horaire'] !== null ? (float) $salle['tarif_horaire'] : null, $duree);
        $pays = $publique ? strtoupper((string) $_POST['pays']) : null;
        $modePaiement = $montant === null ? null : ($pays !== null ? Paiement::modePourPays($pays) : Paiement::MODE_MANUEL);
        $jeton = Paiement::jeton();

        $id = Reservation::creer(array_merge($_POST, [
            'pays'           => $pays,
            'montant_total'  => $montant,
            'duree_facturee' => $montant === null ? null : $duree,
            'paiement_mode'  => $modePaiement,
            'paiement_statut' => $montant === null ? 'NON_REQUIS' : 'A_PAYER',
            'jeton_suivi'    => $jeton,
        ]));
        Auth::journaliser('RESERVATION_CREEE', 'Réservation #' . $id . ' · ' . $_POST['evenement']);

        // Accusé de réception au demandeur, puis notification de l'équipe (gestionnaires + adresse de l'ONG).
        $this->accuserReception($_POST, $salle, $id, $jeton, $montant, $duree);
        $this->notifierEquipe($_POST, $salle, $id, $montant, $modePaiement);

        if ($publique && $montant !== null) {
            Flash::set('succes', 'Votre demande est enregistrée (référence #' . $id . '). Réglez maintenant ' . format_fcfa($montant) . ' pour que le gestionnaire puisse la confirmer.');
            redirect('/reserver/suivi/' . $jeton);
        }
        Flash::set('succes', 'Votre demande est enregistrée et passe « En attente » : le gestionnaire va l\'examiner et vous répondre par e-mail.');
        redirect($retour);
    }

    /** Accusé de réception envoyé au demandeur dès l'enregistrement, avec le lien de suivi et le montant. */
    private function accuserReception(array $donnees, array $salle, int $id, string $jeton, ?int $montant, float $duree): void
    {
        $dateTexte = format_date_fr($donnees['date_reservation']) . ' de ' . format_heure($donnees['heure_debut']) . ' à ' . format_heure($donnees['heure_fin']);
        $paiement = $montant === null
            ? ''
            : '<li><strong>Montant :</strong> ' . e(format_fcfa($montant)) . ' (' . e(rtrim(rtrim(number_format($duree, 2, ',', ''), '0'), ',')) . ' h)</li>';
        $corps = '<p>Bonjour ' . e($donnees['demandeur_nom']) . ',</p>'
            . '<p>Nous avons bien reçu votre demande de réservation. Merci pour votre confiance.</p>'
            . '<ul><li><strong>Référence :</strong> #' . $id . '</li>'
            . '<li><strong>Événement :</strong> ' . e($donnees['evenement']) . '</li>'
            . '<li><strong>Salle :</strong> ' . e($salle['nom']) . '</li>'
            . '<li><strong>Date :</strong> ' . e($dateTexte) . '</li>' . $paiement . '</ul>'
            . '<p><strong>Statut : en attente de validation.</strong> La salle n\'est pas encore réservée. '
            . 'Vous recevrez un e-mail dès que le gestionnaire aura confirmé ou refusé votre demande.</p>'
            . ($montant === null ? '' : '<p>Pour suivre votre demande et régler le montant :</p>'
                . Mailer::bouton(url('/reserver/suivi/' . $jeton), 'Suivre ma réservation et payer'));
        Mailer::envoyer($donnees['demandeur_email'], 'Accusé de réception de votre demande de réservation', $corps);
    }

    /** Notification immédiate : chaque gestionnaire actif et l'adresse officielle de l'ONG. */
    private function notifierEquipe(array $donnees, array $salle, int $id, ?int $montant, ?string $modePaiement): void
    {
        $destinataires = [];
        foreach (User::gestionnaires() as $gestionnaire) {
            $destinataires[strtolower($gestionnaire['email'])] = [$gestionnaire['email'], $gestionnaire['prenom']];
        }
        $adresseOng = config('notifications.ong_email');
        if (is_string($adresseOng) && $adresseOng !== '' && !isset($destinataires[strtolower($adresseOng)])) {
            $destinataires[strtolower($adresseOng)] = [$adresseOng, null];
        }

        $contact = e($donnees['demandeur_email'])
            . (!empty($donnees['demandeur_telephone']) ? ' · ' . e($donnees['demandeur_telephone']) : '');

        foreach ($destinataires as [$email, $prenom]) {
            Mailer::envoyer(
                $email,
                'Nouvelle demande de réservation à valider',
                '<p>Bonjour' . ($prenom ? ' ' . e($prenom) : '') . ',</p>'
                . '<p>Une nouvelle demande de réservation attend votre validation :</p>'
                . '<ul><li><strong>Référence :</strong> #' . $id . '</li>'
                . '<li><strong>Salle :</strong> ' . e($salle['nom']) . '</li>'
                . '<li><strong>Événement :</strong> ' . e($donnees['evenement']) . '</li>'
                . '<li><strong>Demandeur :</strong> ' . e($donnees['demandeur_nom']) . '</li>'
                . '<li><strong>Contact :</strong> ' . $contact . '</li>'
                . '<li><strong>Date :</strong> ' . e(format_date_fr($donnees['date_reservation'])) . ' de ' . e(format_heure($donnees['heure_debut'])) . ' à ' . e(format_heure($donnees['heure_fin'])) . '</li>'
                . ($montant === null ? '' : '<li><strong>Paiement :</strong> ' . e(format_fcfa($montant)) . ' · ' . e($modePaiement === Paiement::MODE_FEDAPAY ? 'en ligne (FedaPay)' : 'manuel (dépôt ou espèces)') . '</li>')
                . '</ul>'
                . Mailer::bouton(url('/paiements'), 'Examiner la demande et les paiements')
            );
        }
    }

    /** Le gestionnaire coche : valider, refuser, occuper, libérer, annuler. */
    public function changerStatut(string $id): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/reservations');
        }
        $reservation = Reservation::trouver((int) $id);
        if ($reservation === null) {
            Flash::set('erreur', 'Réservation introuvable.');
            redirect('/reservations');
        }

        $action = $_POST['action'] ?? '';
        if (!isset(self::TRANSITIONS[$action])) {
            Flash::set('erreur', 'Action inconnue.');
            redirect('/reservations');
        }

        if ($action === 'valider' && $reservation['montant_total'] !== null && $reservation['paiement_statut'] !== 'PAYE') {
            Flash::set('erreur', 'Validation impossible : le paiement de cette réservation n\'est pas encore confirmé. Vérifiez-le dans la page Paiements.');
            redirect('/reservations');
        }

        if (in_array($action, ['valider', 'occuper'], true)
            && Reservation::conflitExiste((int) $reservation['salle_id'], $reservation['date_reservation'], $reservation['date_reservation'], $reservation['heure_debut'], $reservation['heure_fin'], (int) $reservation['id'])) {
            Flash::set('erreur', 'Impossible : une autre réservation occupe déjà ce créneau sur cette salle.');
            redirect('/reservations');
        }

        $nouveauStatut = self::TRANSITIONS[$action];
        Reservation::changerStatut((int) $id, $nouveauStatut, trim($_POST['commentaire'] ?? '') ?: null);
        Auth::journaliser('RESERVATION_STATUT', 'Réservation #' . $id . ' → ' . $nouveauStatut);

        if (!empty($reservation['demandeur_email'])) {
            $this->notifierDemandeur($reservation, $nouveauStatut, trim($_POST['commentaire'] ?? ''));
        }

        Flash::set('succes', 'Statut mis à jour : ' . statuts_reservation()[$nouveauStatut][0] . '.');
        redirect('/reservations');
    }

    private function notifierDemandeur(array $resa, string $statut, string $commentaire): void
    {
        $salle = $resa['salle_nom'];
        $dateTexte = format_date_fr($resa['date_reservation']) . ' de ' . format_heure($resa['heure_debut']) . ' à ' . format_heure($resa['heure_fin']);
        $note = $commentaire !== '' ? '<p><em>Note du gestionnaire : ' . e($commentaire) . '</em></p>' : '';

        $messages = [
            'CONFIRMEE' => ['Votre réservation est confirmée',
                '<p>Bonne nouvelle : votre réservation a été <strong>confirmée</strong>.</p><p><strong>' . e($resa['evenement']) . '</strong><br>Salle : ' . e($salle) . '<br>' . e($dateTexte) . '</p>' . $note . '<p>Merci de vous présenter 15 minutes avant le début.</p>'],
            'REFUSEE' => ['Votre demande de réservation ne peut être retenue',
                '<p>Nous sommes désolés : votre demande pour <strong>' . e($resa['evenement']) . '</strong> (salle ' . e($salle) . ', ' . e($dateTexte) . ') n\'a pas pu être retenue.</p>' . $note . '<p>N\'hésitez pas à reformuler une demande sur un autre créneau.</p>'],
            'OCCUPEE' => ['Votre événement a commencé : salle occupée',
                '<p>Votre événement <strong>' . e($resa['evenement']) . '</strong> a débuté dans la salle ' . e($salle) . '.</p><p>Bon événement !</p>'],
            'TERMINEE' => ['Fin de votre réservation : la salle est libérée',
                '<p>Votre réservation du ' . e($dateTexte) . ' (salle ' . e($salle) . ') est terminée et la salle a été libérée.</p><p>Merci d\'avoir choisi notre centre.</p>'],
            'ANNULEE' => ['Votre réservation a été annulée',
                '<p>Votre réservation <strong>' . e($resa['evenement']) . '</strong> (salle ' . e($salle) . ', ' . e($dateTexte) . ') a été annulée.</p>' . $note],
        ];

        if (isset($messages[$statut])) {
            [$sujet, $corps] = $messages[$statut];
            Mailer::envoyer($resa['demandeur_email'], $sujet, $corps);
        }
    }
}
