<?php
use App\Core\Auth;
use App\Core\Paiement;
use App\Core\Pays;
$titrePage = 'Paiements des salles';
$peutTarifs = Auth::is(['ADMIN']);
require dirname(__DIR__) . '/layout/haut.php';
?>
<div class="page-entete">
    <h1>Paiements des salles</h1>
    <p class="texte-discret">Vérifiez chaque paiement réel avant de le marquer « Payé ». La réservation se valide ensuite dans la page Réservations.</p>
</div>

<?php if ($peutTarifs): ?>
<section class="carte">
    <h2>Tarifs horaires et dépôt</h2>
    <form method="post" action="<?= url('/paiements/tarifs') ?>">
        <?= csrf_champ() ?>
        <table class="tableau">
            <thead><tr><th>Salle</th><th>Tarif horaire (FCFA)</th></tr></thead>
            <tbody>
            <?php foreach ($salles as $s): ?>
                <tr>
                    <td><?= e($s['nom']) ?></td>
                    <td>
                        <input type="number" name="tarif[<?= (int) $s['id'] ?>]" min="0" step="1" max="1000000"
                               value="<?= $s['tarif_horaire'] !== null ? e((int) $s['tarif_horaire']) : '' ?>" placeholder="Sans tarif">
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="aide-champ">Laissez vide une salle sans tarif : elle ne demande aucun paiement.</p>
        <div class="form-grille">
            <div>
                <label for="numero_depot">Numéro de dépôt mobile</label>
                <input type="text" id="numero_depot" name="numero_depot" maxlength="40" value="<?= e($numeroDepot) ?>" placeholder="Ex. +237 6xx xxx xxx">
            </div>
            <div>
                <label for="operateur_depot">Opérateur</label>
                <input type="text" id="operateur_depot" name="operateur_depot" maxlength="60" value="<?= e($operateurDepot) ?>" placeholder="Ex. MTN MoMo, Orange Money">
            </div>
        </div>
        <p class="aide-champ">Ce numéro est affiché aux demandeurs dont le pays n'est pas couvert par le paiement en ligne. Vide = dépôt non proposé (espèces seulement).</p>
        <div class="form-actions"><button type="submit" class="btn btn-primaire">Enregistrer</button></div>
    </form>
</section>
<?php endif; ?>

<section class="carte">
    <h2>À vérifier (<?= count($aVerifier) ?>)</h2>
    <?php if ($aVerifier === []): ?>
        <p class="texte-discret">Aucun paiement en attente de vérification.</p>
    <?php endif; ?>
    <?php foreach ($aVerifier as $r): ?>
        <?php $preuves = App\Models\Reservation::preuves((int) $r['id']); ?>
        <article class="paiement-carte" style="border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin:12px 0;">
            <header>
                <strong>#<?= (int) $r['id'] ?> · <?= e($r['evenement']) ?></strong>
                <span class="texte-discret">· <?= e($r['salle_nom']) ?> · <?= e(format_date_fr($r['date_reservation'])) ?> de <?= e(format_heure($r['heure_debut'])) ?> à <?= e(format_heure($r['heure_fin'])) ?></span>
            </header>
            <p>
                <strong>Demandeur :</strong> <?= e($r['demandeur_nom']) ?>
                <?php if (!empty($r['demandeur_telephone'])): ?> · <?= e($r['demandeur_telephone']) ?><?php endif; ?>
                <?php if (!empty($r['pays'])): ?> · <?= e(Pays::nom($r['pays'])) ?><?php endif; ?>
            </p>
            <p>
                <strong>Montant attendu :</strong> <?= e(format_fcfa($r['montant_total'])) ?>
                (<?= e(rtrim(rtrim(number_format((float) $r['duree_facturee'], 2, ',', ''), '0'), ',')) ?> h)
                · <strong>Mode :</strong>
                <?= $r['paiement_methode'] === 'ESPECES' ? 'espèces' : ($r['paiement_methode'] === 'DEPOT' ? 'dépôt mobile' : 'à choisir') ?>
            </p>
            <?php if ($preuves !== []): ?>
                <p><strong>Captures :</strong>
                    <?php foreach ($preuves as $i => $p): ?>
                        <a href="<?= url('/paiements/' . (int) $r['id'] . '/preuve/' . (int) $p['id']) ?>" target="_blank" rel="noopener">capture <?= $i + 1 ?></a><?= $i < count($preuves) - 1 ? ' · ' : '' ?>
                    <?php endforeach; ?>
                </p>
            <?php else: ?>
                <p class="texte-discret">Aucune capture (paiement en espèces annoncé).</p>
            <?php endif; ?>

            <div class="form-actions" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-start;">
                <form method="post" action="<?= url('/paiements/' . (int) $r['id'] . '/valider') ?>" onsubmit="return confirm('Confirmez-vous avoir reçu le montant réel ?');">
                    <?= csrf_champ() ?>
                    <button type="submit" class="btn btn-primaire">Marquer « Payé »</button>
                </form>
                <form method="post" action="<?= url('/paiements/' . (int) $r['id'] . '/refuser') ?>" style="display:flex;gap:6px;">
                    <?= csrf_champ() ?>
                    <input type="text" name="motif" maxlength="255" required minlength="3" placeholder="Motif (envoyé au demandeur)" style="min-width:240px;">
                    <button type="submit" class="btn">Paiement non reçu</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<section class="carte">
    <h2>Derniers paiements</h2>
    <?php if ($recents === []): ?>
        <p class="texte-discret">Aucun paiement enregistré.</p>
    <?php else: ?>
        <table class="tableau">
            <thead><tr><th>Réservation</th><th>Salle</th><th>Montant</th><th>Mode</th><th>Statut</th><th>Validé le</th></tr></thead>
            <tbody>
            <?php foreach ($recents as $r): ?>
                <tr>
                    <td>#<?= (int) $r['id'] ?> · <?= e($r['evenement']) ?></td>
                    <td><?= e($r['salle_nom']) ?></td>
                    <td><?= e(format_fcfa($r['montant_total'])) ?></td>
                    <td><?= e($r['paiement_methode'] ?: '—') ?></td>
                    <td><?= e(['NON_REQUIS' => 'Non requis', 'A_PAYER' => 'À payer', 'EN_VERIFICATION' => 'À vérifier', 'PAYE' => 'Payé'][$r['paiement_statut']] ?? $r['paiement_statut']) ?></td>
                    <td><?= $r['paiement_valide_le'] ? e(date('d/m/Y H:i', strtotime($r['paiement_valide_le']))) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/layout/bas.php'; ?>
