    <?php
    $niveauLib = ['DEBUTANT' => 'Débutant', 'INTERMEDIAIRE' => 'Intermédiaire', 'AVANCE' => 'Avancé'];
    $niveauCls = ['DEBUTANT' => 'niveau-debutant', 'INTERMEDIAIRE' => 'niveau-intermediaire', 'AVANCE' => 'niveau-avance'];

    // Une photo réelle par formation, selon son intitulé
    $imageParFormation = [
        'Initiation à l\'informatique'                              => 'formation-initiation.jpg',
        'Bureautique professionnelle : Word, Excel, PowerPoint'     => 'formation-bureautique.jpg',
        'Internet et outils numériques'                             => 'formation-internet.jpg',
        'Développement web : HTML, CSS et JavaScript'               => 'formation-web.jpg',
        'Créer son site avec WordPress'                             => 'formation-wordpress.jpg',
        'Cybersécurité : se protéger au quotidien'                  => 'formation-securite.jpg',
        'Réseaux informatiques : les fondamentaux'                  => 'formation-reseaux.jpg',
        'Maintenance et dépannage des ordinateurs'                  => 'formation-maintenance.jpg',
    ];
    $altParImage = [
        'formation-initiation.jpg'   => 'Débutants en apprentissage de l\'informatique en salle de formation',
        'formation-bureautique.jpg'  => 'Apprenante en formation bureautique devant un ordinateur portable, tableur et document à l\'écran',
        'formation-internet.jpg'     => 'Apprenant utilisant un smartphone et un ordinateur portable pour se connecter',
        'formation-web.jpg'          => 'Développeur web au travail sur du code dans un bureau moderne',
        'formation-wordpress.jpg'    => 'Création de site web sur écran d\'ordinateur',
        'formation-securite.jpg'     => 'Cadenas posé sur un clavier d\'ordinateur, symbole de la sécurité informatique',
        'formation-reseaux.jpg'      => 'Câbles réseau raccordés à une baie serveur',
        'formation-maintenance.jpg'  => 'Réparation d\'une carte mère d\'ordinateur au tournevis',
    ];

    foreach ($formations as $f):
        $image = $imageParFormation[$f['titre']] ?? 'formation-web.jpg';
    ?>
        <article class="carte-formation reveal">
            <a class="carte-formation-visuel" href="<?= url('/inscription') ?>" tabindex="-1" aria-hidden="true">
                <img src="<?= asset('img/' . $image) ?>" alt="<?= e($altParImage[$image]) ?>" loading="lazy" decoding="async" width="800" height="500">
                <span class="badge <?= e($niveauCls[$f['niveau']]) ?>"><?= e($niveauLib[$f['niveau']]) ?></span>
            </a>
            <div class="carte-formation-corps">
                <span class="carte-formation-theme"><?= e($f['theme']) ?></span>
                <h3><a href="<?= url('/inscription') ?>"><?= e($f['titre']) ?></a></h3>
                <p><?= e(mb_substr($f['description'] ?? '', 0, 120)) ?><?= ($f['description'] && mb_strlen($f['description']) > 120) ? '…' : '' ?></p>
                <div class="carte-formation-meta">
                    <span><i class="fas fa-clock" aria-hidden="true"></i> <?= (int) $f['duree_heures'] ?> heures</span>
                    <span class="carte-formation-prix"><?= format_fcfa($f['tarif']) ?></span>
                </div>
                <a class="carte-formation-lien" href="<?= url('/inscription') ?>">S'inscrire <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </article>
    <?php endforeach; ?>
