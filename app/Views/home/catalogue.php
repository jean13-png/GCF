<?php $titrePage = 'Toutes les formations'; $descPage = "Catalogue complet des formations du centre : niveaux, durées, tarifs et inscription en ligne."; ?>
<?php require dirname(__DIR__) . '/layout/haut_publique.php'; ?>

<div class="conteneur page-publique page-publique-large">

    <div class="entete-page-publique">
        <h1>Toutes les formations</h1>
        <p><?= count($formations) ?> formations au catalogue, du grand débutant au niveau avancé.</p>
    </div>

    <div class="cartes-formations">
        <?php include dirname(__DIR__) . '/formations/_cartes.php'; ?>
    </div>

    <div class="voir-plus">
        <a class="btn btn-contour-bleu" href="<?= url('/') ?>#formations"><i class="fas fa-arrow-left" aria-hidden="true"></i> Retour à l'accueil</a>
    </div>

</div>

<?php require dirname(__DIR__) . '/layout/bas_publique.php'; ?>
