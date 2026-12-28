<?php
use App\Core\Pays;
use App\Core\Paiement;
$titrePage = 'Suivre ma réservation';
$descPage = 'Suivi de votre demande de réservation et règlement.';
$statutLibelle = ['NON_REQUIS' => 'Non requis', 'A_PAYER' => 'À payer', 'EN_VERIFICATION' => 'Paiement en cours de vérification', 'PAYE' => 'Payé'];
require dirname(__DIR__) . '/layout/haut_publique.php';
$ouvert = in_array($r['paiement_statut'], ['A_PAYER', 'EN_VERIFICATION'], true);
?>
<div class="conteneur page-publique">
    <div class="entete-page-publique">
        <h1>Réservation #<?= (int) $r['id'] ?></h1>
        <p><?= e($r['evenement']) ?> · <?= e($r['salle_nom']) ?> · <?= e(format_date_fr($r['date_reservation'])) ?>, de <?= e(format_heure($r['heure_debut'])) ?> à <?= e(format_heure($r['heure_fin'])) ?></p>
    </div>

    <div class="carte-publique-large">
        <p><strong>Statut de la demande :</strong>
            <?= e(['EN_ATTENTE' => 'En attente de validation', 'CONFIRMEE' => 'Confirmée', 'OCCUPEE' => 'Occupée', 'REFUSEE' => 'Refusée', 'ANNULEE' => 'Annulée', 'TERMINEE' => 'Terminée', 'A_REPORTER' => 'À reporter'][$r['statut']] ?? $r['statut']) ?></p>

        <?php if ($r['montant_total'] !== null): ?>
            <p><strong>Montant :</strong> <?= e(format_fcfa($r['montant_total'])) ?>
                (<?= e(rtrim(rtrim(number_format((float) $r['duree_facturee'], 2, ',', ''), '0'), ',')) ?> h, tarif horaire de la salle)</p>
            <p><strong>Paiement :</strong> <?= e($statutLibelle[$r['paiement_statut']] ?? $r['paiement_statut']) ?></p>

            <?php if ($r['paiement_statut'] === 'A_PAYER' && !empty($r['paiement_note'])): ?>
                <div class="encart-info" style="border-color:#d97706;">
                    <strong>Paiement non reçu :</strong> <?= e($r['paiement_note']) ?>
                </div>
            <?php endif; ?>

            <?php if ($ouvert && $modeEnLigne): ?>
                <h3>Payer en ligne</h3>
                <?php if ($fedapayDispo): ?>
                    <form method="post" action="<?= url('/reserver/suivi/' . $r['jeton_suivi'] . '/fedapay') ?>">
                        <?= csrf_champ() ?>
                        <button type="submit" class="btn btn-primaire btn-grand">Payer <?= e(format_fcfa($r['montant_total'])) ?> en ligne</button>
                    </form>
                <?php else: ?>
                    <div class="encart-info">Le paiement en ligne est momentanément indisponible. Réessayez plus tard ou contactez l'ONG.</div>
                <?php endif; ?>

            <?php elseif ($ouvert): ?>
                <h3>Régler votre montant</h3>
                <p>Choisissez votre moyen de paiement :</p>

                <?php if ($numeroDepot !== ''): ?>
                    <div class="carte-publique" style="margin-bottom:16px;">
                        <h4>Option 1 · Dépôt mobile</h4>
                        <p>Envoyez <strong><?= e(format_fcfa($r['montant_total'])) ?></strong> au numéro
                            <strong><?= e($numeroDepot) ?></strong><?= $operateur !== '' ? ' (' . e($operateur) . ')' : '' ?>.</p>
                        <p class="texte-discret">Ajoutez ensuite 1 à <?= (int) $maxPreuves ?> captures d'écran de la confirmation de dépôt (JPEG, PNG ou WebP, 5 Mo max chacune). Le paiement est vérifié par l'équipe avant la validation de votre réservation.</p>
                        <form method="post" action="<?= url('/reserver/suivi/' . $r['jeton_suivi'] . '/depot') ?>" enctype="multipart/form-data">
                            <?= csrf_champ() ?>
                            <input type="file" name="preuves[]" accept="image/jpeg,image/png,image/webp" multiple required>
                            <div class="form-actions"><button type="submit" class="btn btn-primaire">Envoyer mes captures</button></div>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="carte-publique">
                    <h4><?= $numeroDepot !== '' ? 'Option 2' : 'Option unique' ?> · Espèces</h4>
                    <p>Vous réglez <strong><?= e(format_fcfa($r['montant_total'])) ?></strong> en espèces au centre. Cochez ce choix pour que l'équipe le prépare. La réservation est validée après réception du paiement.</p>
                    <form method="post" action="<?= url('/reserver/suivi/' . $r['jeton_suivi'] . '/especes') ?>">
                        <?= csrf_champ() ?>
                        <button type="submit" class="btn">Je paierai en espèces</button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($r['paiement_statut'] === 'EN_VERIFICATION'): ?>
                <div class="encart-info">Vos captures ont bien été reçues. Le paiement est en cours de vérification ; vous recevrez un e-mail dès qu'il sera confirmé.</div>
                <?php if ($preuves !== []): ?>
                    <p class="texte-discret"><?= count($preuves) ?> capture(s) envoyée(s).</p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($r['paiement_statut'] === 'PAYE'): ?>
                <div class="encart-info">Paiement reçu, merci. La réservation est validée par le gestionnaire ; vous recevrez un e-mail de confirmation.</div>
            <?php endif; ?>
        <?php endif; ?>

        <p class="texte-discret" style="margin-top:20px;">Conservez ce lien : il vous permet de suivre votre réservation et de payer.</p>
    </div>
</div>
<?php require dirname(__DIR__) . '/layout/bas_publique.php'; ?>
