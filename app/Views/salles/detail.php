<?php
use App\Models\SallePhoto;
$titrePage = 'Salle : ' . $salle['nom'];
$descPage = 'Détails de la salle ' . $salle['nom'] . ' : capacité, équipements, localisation, tarif horaire et photos.';
$equipements = array_filter(array_map('trim', explode(',', (string) $salle['equipements'])));
?>
<?php require dirname(__DIR__) . '/layout/haut_publique.php'; ?>

<div class="conteneur page-publique">
    <p class="salle-detail-retour"><a href="<?= url('/nos-salles') ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Retour aux salles</a></p>

    <div class="entete-page-publique">
        <h1><?= e($salle['nom']) ?></h1>
        <p class="salle-detail-capacite"><i class="fas fa-users" aria-hidden="true"></i> <?= (int) $salle['capacite'] ?> places</p>
    </div>

    <div class="salle-detail-photos">
        <?php if ($photos !== []): ?>
            <?php foreach ($photos as $n => $photo): ?>
                <a href="<?= e(SallePhoto::url($photo['fichier'])) ?>" target="_blank" rel="noopener" class="salle-detail-photo">
                    <img src="<?= e(SallePhoto::url($photo['fichier'])) ?>" alt="<?= e('Salle ' . $salle['nom'] . ', photo ' . ($n + 1)) ?>" loading="lazy" decoding="async">
                </a>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="salle-detail-photo">
                <img src="<?= asset('img/salle-formation.jpg') ?>" alt="<?= e('Salle ' . $salle['nom']) ?>" loading="lazy" decoding="async">
            </div>
        <?php endif; ?>
    </div>

    <div class="carte salle-detail-fiche">
        <?php if ($equipements !== []): ?>
            <div class="carte-salle-equipements">
                <?php foreach ($equipements as $eq): ?>
                    <span class="chip"><i class="fas fa-check" aria-hidden="true"></i>&nbsp; <?= e(mb_ucfirst($eq)) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <ul class="carte-salle-details">
            <li><i class="fas fa-location-dot" aria-hidden="true"></i> <?= e($salle['localisation'] ?: 'Lieu précisé à la réservation') ?></li>
            <?php if (!empty($salle['tarif_horaire'])): ?>
                <li><i class="fas fa-clock" aria-hidden="true"></i> <?= format_fcfa($salle['tarif_horaire']) ?> par heure</li>
            <?php endif; ?>
        </ul>
        <div class="salle-detail-actions">
            <a class="btn btn-primaire" href="<?= url('/reserver?salle=' . (int) $salle['id']) ?>">Demander cette salle <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
    </div>
</div>

<?php require dirname(__DIR__) . '/layout/bas_publique.php'; ?>
