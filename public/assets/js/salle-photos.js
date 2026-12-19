/* Formulaire salle (admin) : réduction des photos avant envoi, limite de 5 photos.
 * Le serveur contrôle de nouveau tout ; ce script évite seulement un envoi trop lourd. */
(function () {
    'use strict';

    var MAX = 5;
    var COTE_MAX = 1600;
    var QUALITE = 0.85;

    var form = document.getElementById('form-salle');
    if (!form) { return; }
    var entree = form.querySelector('.js-photos');
    var aide = document.getElementById('photos-aide');
    var existantes = form.querySelectorAll('.js-supprimer-photo');
    var bouton = form.querySelector('button[type="submit"]');
    if (!entree || !aide || !bouton) { return; }

    var traitement = false;
    var nouvellesPretes = 0;
    var messageErreur = '';

    function conservees() {
        var n = 0;
        existantes.forEach(function (c) { if (!c.checked) { n++; } });
        return n;
    }

    function miseAJour() {
        var total = conservees() + nouvellesPretes;
        var texte;
        if (traitement) {
            texte = 'Préparation des photos…';
        } else if (total > MAX) {
            texte = 'Trop de photos : ' + total + ' sur ' + MAX + ' maximum. Décochez « Supprimer » ou retirez des fichiers.';
        } else {
            texte = total + ' photo' + (total > 1 ? 's' : '') + ' sur ' + MAX + ' maximum. Les photos sont réduites automatiquement avant l\'envoi.';
        }
        if (messageErreur) { texte += ' ' + messageErreur; }
        aide.textContent = texte;
        aide.style.color = total > MAX ? '#b42318' : '';
        bouton.disabled = total > MAX || traitement;
    }

    function reduire(fichier) {
        return createImageBitmap(fichier).then(function (bitmap) {
            var r = Math.min(1, COTE_MAX / Math.max(bitmap.width, bitmap.height));
            var w = Math.max(1, Math.round(bitmap.width * r));
            var h = Math.max(1, Math.round(bitmap.height * r));
            var canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, w, h);
            ctx.drawImage(bitmap, 0, 0, w, h);
            if (bitmap.close) { bitmap.close(); }
            return new Promise(function (resoudre, rejeter) {
                canvas.toBlob(function (blob) {
                    if (!blob) { rejeter(new Error('conversion')); return; }
                    resoudre(new File([blob], 'photo-' + Date.now() + '.jpg', { type: 'image/jpeg' }));
                }, 'image/jpeg', QUALITE);
            });
        });
    }

    entree.addEventListener('change', function () {
        var choisis = Array.prototype.slice.call(entree.files || []);
        messageErreur = '';
        if (choisis.length === 0) {
            nouvellesPretes = 0;
            miseAJour();
            return;
        }
        traitement = true;
        miseAJour();

        var echecs = 0;
        Promise.all(choisis.map(function (f) {
            return reduire(f).catch(function () { echecs++; return null; });
        })).then(function (resultats) {
            var prets = resultats.filter(function (f) { return f !== null; });
            var dt = new DataTransfer();
            prets.forEach(function (f) { dt.items.add(f); });
            entree.files = dt.files;
            nouvellesPretes = prets.length;
            if (echecs > 0) {
                messageErreur = echecs + ' fichier' + (echecs > 1 ? 's' : '') + ' ignoré' + (echecs > 1 ? 's' : '') + ' (image non lisible).';
            }
            traitement = false;
            miseAJour();
        });
    });

    existantes.forEach(function (c) { c.addEventListener('change', miseAJour); });

    form.addEventListener('submit', function (ev) {
        if (traitement) {
            ev.preventDefault();
            aide.textContent = 'Patientez, les photos sont en cours de préparation.';
        }
    });

    miseAJour();
})();
