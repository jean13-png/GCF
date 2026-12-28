<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\CSRF;
use App\Core\FedaPay;
use App\Core\Flash;
use App\Core\Mailer;
use App\Core\Paiement;
use App\Core\Pays;
use App\Core\Router;
use App\Models\Parametre;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;

/**
 * Paiements des réservations de salles.
 *  - Espace administrateur : tarifs horaires, vérification des paiements (dépôt, espèces, FedaPay).
 *  - Espace public : suivi par lien personnel (jeton), paiement en ligne, dépôt avec captures, espèces.
 * Une réservation ne passe « Réservée » qu'après paiement confirmé (sauf salle sans tarif).
 */
final class PaiementController
{
    private const MAX_PREUVES = 3;
    private const TAILLE_MAX_PREUVE = 5242880; // 5 Mo
    private const TYPES_PREUVE = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /* ═══════════════════════ Espace administrateur ═══════════════════════ */

    public function index(): void
    {
        view('paiements/index', [
            'salles'         => Salle::tous(),
            'aVerifier'      => Reservation::aVerifier(),
            'recents'        => Reservation::paiementsRecents(30),
            'numeroDepot'    => Parametre::get('paiement_numero_depot'),
            'operateurDepot' => Parametre::get('paiement_operateur_depot'),
            'paysFedapay'    => Paiement::paysFedapay(),
            'fedapayDispo'   => FedaPay::disponible(),
        ]);
    }

    /** Tarifs horaires des salles et moyens de paiement manuel (administrateur). */
    public function enregistrerTarifs(): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/paiements');
        }

        $erreurs = [];
        $tarifs = is_array($_POST['tarif'] ?? null) ? $_POST['tarif'] : [];
        $idsConnus = array_map(static fn (array $s): int => (int) $s['id'], Salle::tous());
        $modifiees = 0;
        foreach ($tarifs as $salleId => $saisie) {
            $salleId = (int) $salleId;
            if (!in_array($salleId, $idsConnus, true)) {
                continue;
            }
            $saisie = trim((string) $saisie);
            if ($saisie === '') {
                Salle::definirTarif($salleId, null);
                $modifiees++;
            } elseif (is_numeric($saisie) && (float) $saisie >= 0 && (float) $saisie <= 1000000) {
                Salle::definirTarif($salleId, round((float) $saisie, 2));
                $modifiees++;
            } else {
                $erreurs[] = 'Tarif invalide : « ' . $saisie . ' » (nombre positif attendu).';
            }
        }

        $numero = mb_substr(trim((string) ($_POST['numero_depot'] ?? '')), 0, 40);
        $operateur = mb_substr(trim((string) ($_POST['operateur_depot'] ?? '')), 0, 60);
        Parametre::set('paiement_numero_depot', $numero);
        Parametre::set('paiement_operateur_depot', $operateur);

        Auth::journaliser('TARIFS_SALLES', $modifiees . ' tarif(s) enregistré(s)');
        if ($erreurs !== []) {
            Flash::set('erreur', implode(' ', $erreurs));
        } else {
            Flash::set('succes', 'Tarifs et moyens de paiement enregistrés.');
        }
        redirect('/paiements');
    }

    /** L'administration confirme qu'un paiement (dépôt, espèces ou FedaPay) est bien reçu. */
    public function valider(string $id): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/paiements');
        }
        $resa = Reservation::trouver((int) $id);
        if ($resa === null || $resa['montant_total'] === null) {
            Flash::set('erreur', 'Réservation introuvable ou sans paiement à valider.');
            redirect('/paiements');
        }
        if ($resa['paiement_statut'] === 'PAYE') {
            Flash::set('info', 'Ce paiement est déjà validé.');
            redirect('/paiements');
        }

        Reservation::majPaiement((int) $id, [
            'paiement_statut'      => 'PAYE',
            'paiement_valide_par'  => Auth::id(),
            'paiement_valide_le'   => date('Y-m-d H:i:s'),
            'paiement_note'        => null,
        ]);
        Auth::journaliser('PAIEMENT_VALIDE', 'Réservation #' . $id . ' · ' . (int) $resa['montant_total'] . ' FCFA');

        $resa = Reservation::trouver((int) $id) ?? $resa;
        $this->notifierDemandeurPaye($resa);

        Flash::set('succes', 'Paiement marqué « Payé ». Validez maintenant la réservation dans la page Réservations.');
        redirect('/paiements');
    }

    /** Paiement non reçu ou incomplet : retour à « à payer » avec un motif, le demandeur peut renvoyer une preuve. */
    public function refuser(string $id): void
    {
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/paiements');
        }
        $resa = Reservation::trouver((int) $id);
        if ($resa === null || $resa['montant_total'] === null) {
            Flash::set('erreur', 'Réservation introuvable ou sans paiement.');
            redirect('/paiements');
        }
        if ($resa['paiement_statut'] === 'PAYE') {
            Flash::set('erreur', 'Ce paiement est déjà marqué « Payé » : il ne peut plus être refusé.');
            redirect('/paiements');
        }
        $motif = mb_substr(trim((string) ($_POST['motif'] ?? '')), 0, 255);
        if (mb_strlen($motif) < 3) {
            Flash::set('erreur', 'Indiquez le motif du refus (il est envoyé au demandeur).');
            redirect('/paiements');
        }

        Reservation::majPaiement((int) $id, ['paiement_statut' => 'A_PAYER', 'paiement_note' => $motif]);
        Auth::journaliser('PAIEMENT_REFUSE', 'Réservation #' . $id . ' · ' . $motif);

        if (!empty($resa['demandeur_email'])) {
            $lien = url('/reserver/suivi/' . $resa['jeton_suivi']);
            Mailer::envoyer(
                $resa['demandeur_email'],
                'Paiement non reçu pour votre réservation',
                '<p>Bonjour ' . e($resa['demandeur_nom']) . ',</p>'
                . '<p>Nous n\'avons pas pu valider le paiement de votre réservation <strong>' . e($resa['evenement']) . '</strong>'
                . ' (salle ' . e($resa['salle_nom']) . ').</p>'
                . '<p><em>Motif : ' . e($motif) . '</em></p>'
                . '<p>Vous pouvez envoyer une nouvelle preuve ou régler autrement depuis votre espace de suivi :</p>'
                . Mailer::bouton($lien, 'Voir ma réservation')
            );
        }

        Flash::set('succes', 'Le demandeur a été informé du motif.');
        redirect('/paiements');
    }

    /** Affiche une capture de paiement (réservé à l'équipe, jamais publique). */
    public function preuve(string $id, string $numero): void
    {
        $preuve = Reservation::preuve((int) $id, (int) $numero);
        $chemin = $preuve === null ? null : $this->cheminPreuve($preuve['fichier']);
        if ($chemin === null) {
            Router::pageErreur(404, 'Introuvable', 'Cette capture n\'existe pas.');
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($chemin) ?: 'application/octet-stream';
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($chemin));
        $nomAffiche = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($preuve['nom_origine'] ?? 'capture'));
        header('Content-Disposition: inline; filename="' . $nomAffiche . '"');
        header('Cache-Control: private, no-store');
        readfile($chemin);
        exit;
    }

    /* ═══════════════════════ Espace public (lien personnel) ═══════════════════════ */

    public function suivi(string $jeton): void
    {
        $resa = $this->reservationDuJeton($jeton);
        view('paiement/suivi', [
            'r'            => $resa,
            'preuves'      => Reservation::preuves((int) $resa['id']),
            'modeEnLigne'  => Paiement::modePourPays($resa['pays']) === Paiement::MODE_FEDAPAY,
            'fedapayDispo' => FedaPay::disponible(),
            'numeroDepot'  => Paiement::numeroDepot(),
            'operateur'    => Paiement::operateurDepot(),
            'maxPreuves'   => self::MAX_PREUVES,
        ]);
    }

    /** Lance le paiement en ligne : création de la transaction FedaPay puis redirection vers son lien. */
    public function fedapay(string $jeton): void
    {
        $resa = $this->reservationDuJeton($jeton);
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/reserver/suivi/' . $jeton);
        }
        if ($resa['paiement_statut'] !== 'A_PAYER' || $resa['montant_total'] === null
            || Paiement::modePourPays($resa['pays']) !== Paiement::MODE_FEDAPAY || !FedaPay::disponible()) {
            Flash::set('erreur', 'Le paiement en ligne n\'est pas disponible pour cette réservation.');
            redirect('/reserver/suivi/' . $jeton);
        }

        try {
            $transaction = FedaPay::creerPaiement([
                'montant'     => (int) $resa['montant_total'],
                'description' => 'Réservation salle ' . $resa['salle_nom'] . ' · ' . $resa['evenement'] . ' (#' . $resa['id'] . ')',
                'retour'      => url('/reserver/suivi/' . $jeton . '/retour'),
                'prenom'      => $resa['demandeur_nom'],
                'nom'         => $resa['demandeur_nom'],
                'email'       => $resa['demandeur_email'] ?: (string) config('notifications.ong_email', ''),
                'telephone'   => (string) $resa['demandeur_telephone'],
                'pays'        => (string) $resa['pays'],
            ]);
        } catch (\Throwable $e) {
            error_log('[GCF Paiement] FedaPay indisponible (réservation #' . $resa['id'] . ') : ' . $e->getMessage());
            Flash::set('erreur', 'Le paiement en ligne est momentanément indisponible. Réessayez dans quelques minutes ou choisissez un autre moyen de paiement.');
            redirect('/reserver/suivi/' . $jeton);
        }

        Reservation::majPaiement((int) $resa['id'], ['fedapay_id' => $transaction['id'], 'paiement_mode' => Paiement::MODE_FEDAPAY, 'paiement_methode' => 'FEDAPAY']);
        header('Location: ' . $transaction['url'], true, 303);
        exit;
    }

    /** Retour du navigateur depuis FedaPay : le statut est relu côté serveur avant tout changement. */
    public function fedapayRetour(string $jeton): void
    {
        $resa = $this->reservationDuJeton($jeton);
        if (empty($resa['fedapay_id'])) {
            redirect('/reserver/suivi/' . $jeton);
        }

        try {
            $reel = FedaPay::statut((string) $resa['fedapay_id']);
        } catch (\Throwable $e) {
            error_log('[GCF Paiement] Vérification FedaPay impossible (réservation #' . $resa['id'] . ') : ' . $e->getMessage());
            Flash::set('erreur', 'Nous ne pouvons pas vérifier le paiement pour le moment. Rechargez cette page dans quelques minutes.');
            redirect('/reserver/suivi/' . $jeton);
        }

        if (!FedaPay::estPaye($reel['statut'])) {
            Flash::set('info', 'Le paiement n\'est pas encore confirmé (statut : ' . ($reel['statut'] ?? 'inconnu') . '). Si vous avez payé, patientez quelques minutes puis rechargez cette page.');
            redirect('/reserver/suivi/' . $jeton);
        }
        if ($reel['montant'] === null || (int) $reel['montant'] !== (int) $resa['montant_total']) {
            error_log('[GCF Paiement] Montant FedaPay incohérent (réservation #' . $resa['id'] . ')');
            Flash::set('erreur', 'Le montant encaissé ne correspond pas à votre réservation. Contactez l\'ONG en indiquant la référence #' . $resa['id'] . '.');
            redirect('/reserver/suivi/' . $jeton);
        }

        if ($resa['paiement_statut'] !== 'PAYE') {
            Reservation::majPaiement((int) $resa['id'], [
                'paiement_statut'     => 'PAYE',
                'paiement_methode'    => 'FEDAPAY',
                'paiement_valide_le'  => date('Y-m-d H:i:s'),
                'paiement_note'       => 'Confirmé automatiquement par FedaPay',
            ]);
            $resa = Reservation::trouverParJeton($jeton) ?? $resa;
            Auth::journaliser('PAIEMENT_FEDAPAY', 'Réservation #' . $resa['id'] . ' · ' . (int) $resa['montant_total'] . ' FCFA');
            $this->notifierDemandeurPaye($resa);
        }

        Flash::set('succes', 'Paiement reçu. Merci ! Votre réservation #' . $resa['id'] . ' est enregistrée.');
        redirect('/reserver/suivi/' . $jeton);
    }

    /** Paiement par dépôt mobile : envoi de 1 à 3 captures d'écran. */
    public function depot(string $jeton): void
    {
        $resa = $this->reservationDuJeton($jeton);
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/reserver/suivi/' . $jeton);
        }
        if (!$this->paiementManuelOuvert($resa) || Paiement::numeroDepot() === '') {
            Flash::set('erreur', 'Le dépôt n\'est pas disponible pour cette réservation.');
            redirect('/reserver/suivi/' . $jeton);
        }

        $fichiers = $this->normaliserFichiers($_FILES['preuves'] ?? null);
        if ($fichiers === []) {
            Flash::set('erreur', 'Ajoutez au moins une capture d\'écran de votre dépôt.');
            redirect('/reserver/suivi/' . $jeton);
        }
        if (count($fichiers) > self::MAX_PREUVES) {
            Flash::set('erreur', 'Maximum ' . self::MAX_PREUVES . ' captures à la fois.');
            redirect('/reserver/suivi/' . $jeton);
        }
        // Toutes les captures sont contrôlées avant la moindre écriture.
        foreach ($fichiers as $fichier) {
            $erreur = $this->verifierPreuve($fichier);
            if ($erreur !== null) {
                Flash::set('erreur', $erreur);
                redirect('/reserver/suivi/' . $jeton);
            }
        }

        $ecrites = [];
        foreach ($fichiers as $fichier) {
            $chemin = $this->stockerPreuve((int) $resa['id'], $fichier);
            if ($chemin === null) {
                foreach ($ecrites as $deja) {
                    @unlink($deja);
                }
                Flash::set('erreur', 'Impossible d\'enregistrer les captures pour le moment. Réessayez.');
                redirect('/reserver/suivi/' . $jeton);
            }
            $ecrites[] = $chemin;
        }

        Reservation::majPaiement((int) $resa['id'], [
            'paiement_mode'    => Paiement::MODE_MANUEL,
            'paiement_methode' => 'DEPOT',
            'paiement_statut'  => 'EN_VERIFICATION',
            'paiement_note'    => null,
        ]);
        Auth::journaliser('PAIEMENT_DEPOT_RECU', 'Réservation #' . $resa['id'] . ' · ' . count($ecrites) . ' capture(s)');

        $this->alerterEquipe(
            'Paiement par dépôt à vérifier · réservation #' . $resa['id'],
            '<p>Un dépôt a été signalé pour la réservation <strong>#' . $resa['id'] . '</strong> (' . e($resa['evenement']) . ', salle ' . e($resa['salle_nom']) . ').</p>'
            . '<p>Montant attendu : <strong>' . format_fcfa($resa['montant_total']) . '</strong> · ' . count($ecrites) . ' capture(s) dans l\'espace administrateur.</p>'
            . Mailer::bouton(url('/paiements'), 'Vérifier les paiements')
        );

        Flash::set('succes', 'Merci ! Vos captures sont transmises. Le paiement sera vérifié et vous recevrez la confirmation par e-mail.');
        redirect('/reserver/suivi/' . $jeton);
    }

    /** Paiement en espèces annoncé : à régler au centre, validé par l'administration à réception. */
    public function especes(string $jeton): void
    {
        $resa = $this->reservationDuJeton($jeton);
        if (!CSRF::verify()) {
            Flash::set('erreur', 'Session expirée, veuillez réessayer.');
            redirect('/reserver/suivi/' . $jeton);
        }
        if (!$this->paiementManuelOuvert($resa)) {
            Flash::set('erreur', 'Ce moyen de paiement n\'est pas disponible pour cette réservation.');
            redirect('/reserver/suivi/' . $jeton);
        }

        Reservation::majPaiement((int) $resa['id'], [
            'paiement_mode'    => Paiement::MODE_MANUEL,
            'paiement_methode' => 'ESPECES',
            'paiement_note'   => 'Paiement en espèces annoncé par le demandeur',
        ]);
        Auth::journaliser('PAIEMENT_ESPECES_ANNONCE', 'Réservation #' . $resa['id']);

        $this->alerterEquipe(
            'Paiement en espèces annoncé · réservation #' . $resa['id'],
            '<p>Le demandeur de la réservation <strong>#' . $resa['id'] . '</strong> (' . e($resa['evenement']) . ') paiera en espèces au centre.</p>'
            . '<p>Montant attendu : <strong>' . format_fcfa($resa['montant_total']) . '</strong>. Une fois l\'argent reçu, validez le paiement dans l\'espace administrateur.</p>'
            . Mailer::bouton(url('/paiements'), 'Ouvrir les paiements')
        );

        Flash::set('succes', 'Noté : vous réglerez ' . format_fcfa($resa['montant_total']) . ' en espèces au centre. La réservation sera confirmée après réception du paiement.');
        redirect('/reserver/suivi/' . $jeton);
    }

    /* ═══════════════════════ Outils internes ═══════════════════════ */

    /** Réservation désignée par le lien personnel, sinon page 404. */
    private function reservationDuJeton(string $jeton): array
    {
        $resa = Reservation::trouverParJeton($jeton);
        if ($resa === null) {
            Router::pageErreur(404, 'Lien introuvable', 'Ce lien de suivi n\'est pas valable. Vérifiez le lien reçu par e-mail.');
        }
        return $resa;
    }

    private function paiementManuelOuvert(array $resa): bool
    {
        return $resa['montant_total'] !== null
            && in_array($resa['paiement_statut'], ['A_PAYER', 'EN_VERIFICATION'], true)
            && Paiement::modePourPays($resa['pays']) === Paiement::MODE_MANUEL;
    }

    private function notifierDemandeurPaye(array $resa): void
    {
        if (empty($resa['demandeur_email'])) {
            return;
        }
        $dateTexte = format_date_fr($resa['date_reservation']) . ' de ' . format_heure($resa['heure_debut']) . ' à ' . format_heure($resa['heure_fin']);
        $statut = '<p>Votre paiement est bien reçu. Le gestionnaire va maintenant valider la réservation : vous recevrez un e-mail dès que ce sera fait.</p>';
        Mailer::envoyer(
            $resa['demandeur_email'],
            'Paiement reçu · réservation #' . $resa['id'],
            '<p>Bonjour ' . e($resa['demandeur_nom']) . ',</p>'
            . '<p>Nous avons bien reçu votre paiement de <strong>' . format_fcfa($resa['montant_total']) . '</strong>.</p>'
            . '<ul><li><strong>Événement :</strong> ' . e($resa['evenement']) . '</li>'
            . '<li><strong>Salle :</strong> ' . e($resa['salle_nom']) . '</li>'
            . '<li><strong>Date :</strong> ' . e($dateTexte) . '</li></ul>'
            . $statut
        );
    }

    /** Notification à l'équipe : gestionnaires et adresse officielle de l'ONG (en copie, sans doublon). */
    private function alerterEquipe(string $sujet, string $corpsHtml): void
    {
        $destinataires = [];
        foreach (User::gestionnaires() as $gestionnaire) {
            $destinataires[strtolower($gestionnaire['email'])] = $gestionnaire['email'];
        }
        $ong = config('notifications.ong_email');
        if (is_string($ong) && $ong !== '') {
            $destinataires[strtolower($ong)] = $ong;
        }
        foreach ($destinataires as $email) {
            Mailer::envoyer($email, $sujet, $corpsHtml);
        }
    }

    /** @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}> */
    private function normaliserFichiers(mixed $brut): array
    {
        if (!is_array($brut) || !isset($brut['name'])) {
            return [];
        }
        $liste = [];
        foreach ((array) $brut['name'] as $i => $nom) {
            if (($brut['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $liste[] = [
                'name'     => (string) $nom,
                'type'     => (string) ($brut['type'][$i] ?? ''),
                'tmp_name' => (string) ($brut['tmp_name'][$i] ?? ''),
                'error'    => (int) ($brut['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size'     => (int) ($brut['size'][$i] ?? 0),
            ];
        }
        return $liste;
    }

    /** Contrôle d'une capture (taille, type réel, image lisible). Retourne le message d'erreur ou null. */
    private function verifierPreuve(array $fichier): ?string
    {
        if (in_array($fichier['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $fichier['size'] > self::TAILLE_MAX_PREUVE) {
            return 'Une capture dépasse 5 Mo. Réduisez-la puis réessayez.';
        }
        if ($fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
            return 'Une capture n\'a pas pu être reçue.';
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        if (!isset(self::TYPES_PREUVE[$type]) || @getimagesize($fichier['tmp_name']) === false) {
            return 'Format non accepté : utilisez des captures JPEG, PNG ou WebP.';
        }
        return null;
    }

    /** Écrit une capture (nom aléatoire, hors dossier public) et l'enregistre. Retourne le chemin ou null. */
    private function stockerPreuve(int $reservationId, array $fichier): ?string
    {
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        $dossier = $this->racinePreuves() . '/' . $reservationId;
        if (!is_dir($dossier) && !mkdir($dossier, 0750, true) && !is_dir($dossier)) {
            return null;
        }
        $nomStocke = bin2hex(random_bytes(16)) . '.' . self::TYPES_PREUVE[$type];
        $chemin = $dossier . '/' . $nomStocke;
        if (!move_uploaded_file($fichier['tmp_name'], $chemin)) {
            return null;
        }
        @chmod($chemin, 0640);
        Reservation::ajouterPreuve($reservationId, $reservationId . '/' . $nomStocke, basename($fichier['name']));
        return $chemin;
    }

    private function racinePreuves(): string
    {
        return rtrim((string) config('paiement.dossier_preuves', '/var/lib/gcf/paiements'), '/');
    }

    /** Chemin réel d'une capture, seulement s'il reste sous la racine des preuves. */
    private function cheminPreuve(string $fichier): ?string
    {
        $racine = realpath($this->racinePreuves());
        $chemin = realpath($this->racinePreuves() . '/' . $fichier);
        if ($racine === false || $chemin === false || !str_starts_with($chemin, $racine . DIRECTORY_SEPARATOR) || !is_file($chemin)) {
            return null;
        }
        return $chemin;
    }
}
