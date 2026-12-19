<?php
/**
 * Layout public (haut) : topbar contact + navigation + flash.
 * Utilisé par l'accueil, l'inscription, la demande de salle, la connexion.
 */
$cheminCourant = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$routeActive = static function (string $route) use ($cheminCourant): string {
    return rtrim($cheminCourant, '/') === rtrim(base_path() . $route, '/') ? ' class="actif"' : '';
};

// Référencement : titre, description et URL canonique de la page publique.
$descSeo = $descPage ?? 'Formations en informatique et réservation de salles équipées à l\'ONG-GAS : catalogue, inscription en ligne et demande de salle.';
$titreSeo = isset($titrePage) ? $titrePage . ' · Formations & Réservations' : 'Formations & Réservations : formations et réservation de salles, ONG-GAS';
$urlSeo = 'https://planninggaspipt.com' . $cheminCourant;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="<?= e($descSeo) ?>">
<title><?= e($titreSeo) ?></title>
<link rel="canonical" href="<?= e($urlSeo) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Formations &amp; Réservations">
<meta property="og:title" content="<?= e($titreSeo) ?>">
<meta property="og:description" content="<?= e($descSeo) ?>">
<meta property="og:url" content="<?= e($urlSeo) ?>">
<meta property="og:image" content="https://planninggaspipt.com/public/assets/img/og-gcf.png">
<meta property="og:locale" content="fr_FR">
<meta name="twitter:card" content="summary_large_image">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="publique">

    <!-- Navigation principale -->
    <header class="navbar-publique">
        <div class="conteneur navbar-inner">
            <a class="marque" href="<?= url('/') ?>">
                <img class="logo" src="<?= asset('img/logo-gcf.png') ?>" alt="" width="46" height="46">
                <span class="marque-texte">Formations<br>&amp; Réservations</span>
            </a>

            <nav class="menu-public" aria-label="Navigation du site">
                <div class="menu-public-liens">
                    <a href="<?= url('/') ?>"<?= $routeActive('/') ?>>Accueil</a>
                    <a href="<?= url('/#formations') ?>">Nos formations</a>
                    <a href="<?= url('/nos-salles') ?>"<?= $routeActive('/nos-salles') ?>>Nos salles</a>
                    <a href="<?= url('/comment-ca-marche') ?>">Comment ça marche</a>
                    <a href="<?= url('/contact') ?>"<?= $routeActive('/contact') ?>>Contact</a>
                </div>
                <div class="menu-public-actions">
                    <a class="btn btn-discret" href="<?= url('/login') ?>">Espace personnel</a>
                    <a class="btn btn-primaire" href="<?= url('/inscription') ?>">S'inscrire</a>
                </div>
            </nav>

            <button class="burger" type="button" aria-label="Ouvrir le menu" aria-expanded="false"><i class="fas fa-bars"></i></button>
        </div>
    </header>

    <div class="voile" id="voilePublic"></div>

    <main class="publique-corps">
        <?php foreach (App\Core\Flash::tous() as $flash): ?>
            <div class="conteneur" style="padding-top:16px;">
                <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            </div>
        <?php endforeach; ?>
