<?php

include __DIR__ . '/inc/main.inc.php';
include __DIR__ . '/inc/auth.inc.php';
include __DIR__ . '/inc/upload.inc.php';

// Accès réservé aux administrateurs WordPress (SSO)
requireAdminSso();


// Clonage d'un événement : copie sans les participations
if (isset($_GET['clone'])) {
    $copie = cloneEvenement($_GET['clone']);
    if ($copie) {
        rediriger('admin.php?id=' . $copie['id']);
    }
    rediriger('admin.php');
}

// Envoi dépassant post_max_size : PHP vide $_POST et $_FILES
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && intval($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    rediriger('admin.php' . (!empty($_GET['id']) ? '?id=' . urlencode($_GET['id']) . '&' : '?') . 'erreur=' . urlencode('Envoi trop volumineux (8 Mo maximum).'));
}

$form = $_POST['form'] ?? [];

if ($form) {
    $idForm = $form['id'] ?? '';
    // L'image actuelle vient de la base, pas du formulaire : elle n'est jamais écrasée sans action explicite
    $ancienne = null;
    if ($idForm) {
        $ancienne = supabase()->read('evenements', ['id' => $idForm])[0]['image_url'] ?? null;
    }
    $nouvelle = $ancienne;
    $erreur = null;
    $fichier = $_FILES['image_file'] ?? null;
    if ($fichier && ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$url, $erreur] = enregistrerImageUpload($fichier);
        if ($url) {
            $nouvelle = $url;
        }
    } elseif (!empty($_POST['image_supprimer'])) {
        $nouvelle = null;
    }
    $form['image_url'] = $nouvelle;

    $evenement = upsertEvenement($form);

    // Nettoyage de l'ancien fichier local si l'image a changé et n'est plus utilisée ailleurs
    if ($ancienne && $ancienne !== $nouvelle && !imageUtiliseeAilleurs($ancienne, $evenement['id'] ?? $idForm)) {
        supprimerImageUpload($ancienne);
    }

    rediriger('admin.php?id=' . $evenement['id'] . ($erreur ? '&erreur=' . urlencode($erreur) : ''));
}
$evenements = getEvenements();
$new = isset($_GET['new']);

$id = $_GET['id'] ?? false;
if ($evenement = getEvenement($id)) {
    $participations = getParticipations($id);
    $titre = $evenement['evenement'];
} else {
    $titre = 'Nouvel évenement';
}
$erreur = $_GET['erreur'] ?? '';
$couleurValide = function ($c) {
    return preg_match('/^#[0-9a-f]{6}$/i', $c ?? '') ? $c : '#e9b142';
};
$dateCourte = function ($e) {
    if (empty($e['withdate']) || empty($e['date'])) {
        return '';
    }
    try {
        $d = new DateTime($e['date']);
    } catch (Exception $ex) {
        return '';
    }
    $jours = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $txt = $jours[$d->format('w')] . ' ' . $d->format('j') . ' ' . $mois[$d->format('n') - 1];
    if ($d->format('Y') !== date('Y')) {
        $txt .= ' ' . $d->format('Y');
    }
    if (!empty($e['heure'])) {
        $txt .= ' · ' . formatTimeToHHMM($e['heure']);
    }
    return $txt;
};
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= htmlspecialchars($titre); ?> - Evenements</title>
    <link rel="icon" type="image/png" sizes="32x32" href="https://coworking-metz.fr/favicon/favicon-32x32.png?v=2">
    <meta name="theme-color" content="#f2af10">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@1/css/pico.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
    <script type="text/javascript" defer async src="https://cloudflare.coworking-metz.fr/cf.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Affichage conditionnel des champs date/heure
            const checkbox = document.querySelector('input[name="form[withdate]"]');
            const dateField = document.querySelector('.date');
            if (checkbox && dateField) {
                const toggleFields = () => dateField.classList.toggle('hidden', !checkbox.checked);
                toggleFields();
                checkbox.addEventListener('change', toggleFields);
            }

            // Recherche instantanée dans la liste
            const champ = document.getElementById('recherche');
            const effacer = document.getElementById('effacer');
            const cartes = Array.from(document.querySelectorAll('#cartes > article.evt'));
            const aucun = document.getElementById('aucun');
            const compteur = document.getElementById('compteur');
            const norm = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const index = cartes.map((c) => norm(c.dataset.recherche));
            const filtrer = () => {
                const mots = norm(champ.value).split(/\s+/).filter(Boolean);
                let n = 0;
                cartes.forEach((c, i) => {
                    const ok = mots.every((m) => index[i].includes(m));
                    c.classList.toggle('hidden', !ok);
                    if (ok) n++;
                });
                aucun.classList.toggle('hidden', n > 0);
                effacer.classList.toggle('hidden', !champ.value);
                compteur.textContent = n + ' événement' + (n > 1 ? 's' : '');
                const sel = document.querySelector('#cartes > article.selected:not(.hidden)');
                if (sel && mots.length) sel.scrollIntoView({block: 'nearest'});
            };
            if (champ) {
                champ.addEventListener('input', filtrer);
                champ.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Escape') { champ.value = ''; filtrer(); }
                });
                effacer.addEventListener('click', () => { champ.value = ''; filtrer(); champ.focus(); });
                filtrer();
            }

            // Image : aperçu du fichier choisi, contrôle de taille côté client
            const fileInput = document.getElementById('image_file');
            const preview = document.getElementById('imageContainer');
            const remove = document.getElementById('image_supprimer');
            const erreur = document.getElementById('imageErreur');
            const MAX = 8 * 1024 * 1024;
            const nomFichier = document.getElementById('nomFichier');
            const depot = document.getElementById('depot');
            const majNom = () => {
                const f = fileInput.files[0];
                nomFichier.textContent = f ? f.name : 'ou glisser-déposer ici';
            };
            if (fileInput) {
                const initial = preview.innerHTML;
                fileInput.addEventListener('change', function() {
                    erreur.textContent = '';
                    const f = fileInput.files[0];
                    setTimeout(majNom, 0);
                    if (!f) {
                        preview.innerHTML = initial;
                        return;
                    }
                    if (f.size > MAX) {
                        erreur.textContent = 'Image trop volumineuse (8 Mo maximum).';
                        fileInput.value = '';
                        preview.innerHTML = initial;
                        return;
                    }
                    const img = document.createElement('img');
                    img.alt = 'Aperçu';
                    img.src = URL.createObjectURL(f);
                    preview.innerHTML = '';
                    preview.appendChild(img);
                    if (remove) remove.checked = false;
                });
                if (remove) {
                    remove.addEventListener('change', function() {
                        preview.classList.toggle('barree', remove.checked);
                        if (remove.checked) fileInput.value = '';
                        majNom();
                    });
                }
                // Glisser-déposer sur la zone d'upload
                ['dragenter', 'dragover'].forEach((t) => depot.addEventListener(t, (ev) => { ev.preventDefault(); depot.classList.add('survol'); }));
                ['dragleave', 'drop'].forEach((t) => depot.addEventListener(t, (ev) => { ev.preventDefault(); depot.classList.remove('survol'); }));
                depot.addEventListener('drop', (ev) => {
                    if (ev.dataTransfer && ev.dataTransfer.files.length) {
                        fileInput.files = ev.dataTransfer.files;
                        fileInput.dispatchEvent(new Event('change'));
                    }
                });
                // Couleur : pastille et code hexa synchronisés (champ vide = couleur par défaut, inchangé à l'enregistrement)
                const cTxt = document.getElementById('couleur');
                const cPick = document.getElementById('couleur_picker');
                if (cTxt && cPick) {
                    cTxt.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(cTxt.value)) cPick.value = cTxt.value; });
                    cPick.addEventListener('input', () => { cTxt.value = cPick.value; });
                }
            }
        });
    </script>
    <style>
        :root {
            --primary: #e9b142;
            --primary-hover: #d99f2c;
            --primary-focus: rgba(233, 177, 66, .25);
            --primary-inverse: #111;
            --primary-rgb: 233, 177, 66;
            --card-shadow: 0 1px 3px rgba(0, 0, 0, .08), 0 8px 24px rgba(0, 0, 0, .06);
        }

        body {
            background: #f6f4ef;
        }

        .hidden {
            display: none !important;
        }

        /* En-tête */
        body > main.container {
            padding-top: 1.25rem;
            padding-bottom: 0;
        }

        .entete {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            margin: 0 0 1.25rem;
            padding: 0;
            flex-wrap: wrap;
        }

        .entete img {
            width: 56px;
            height: 56px;
            flex: none;
        }

        .entete .titres {
            flex: 1;
            min-width: 12rem;
        }

        .entete h1 {
            margin: 0;
            font-size: 1.8rem;
            line-height: 1.15;
        }

        .entete p {
            margin: .25rem 0 0;
            color: var(--muted-color);
        }

        .entete .actions {
            display: flex;
            gap: .6rem;
            flex-wrap: wrap;
        }

        /* Boutons arrondis */
        button,
        [role="button"],
        input[type="submit"] {
            border-radius: 999px;
            font-weight: 600;
        }

        .actions [role="button"],
        .actions button {
            width: auto;
            margin: 0;
            padding: .55rem 1.1rem;
            font-size: .9rem;
        }

        [role="button"].secondary,
        button.secondary {
            background: #fff;
            color: #333;
            border: 1px solid #d9d5ca;
        }

        [role="button"].secondary:hover {
            background: #f6f4ef;
        }

        /* Mise en page */
        main.container {
            max-width: 1760px;
            width: 100%;
            padding-left: 1rem;
            padding-right: 1rem;
        }

        @media (min-width: 1200px) {
            main.container {
                padding-left: 3rem;
                padding-right: 3rem;
            }
        }

        .zone-form { grid-area: form; }
        .zone-side { grid-area: side; }
        .zone-liste { grid-area: liste; }

        .admin-grid {
            display: grid;
            grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
            grid-template-areas: "form side" "form liste";
            grid-template-rows: auto 1fr;
            gap: 0 1.5rem;
            align-items: start;
            padding-bottom: 3rem;
        }

        /* Grand écran : 3 colonnes (liste | formulaire | participations) */
        @media (min-width: 1200px) {
            .admin-grid:not(.liste-seule) {
                grid-template-columns: 320px minmax(0, 1fr) minmax(340px, 28%);
                grid-template-areas: "liste form side";
                grid-template-rows: auto;
                gap: 1.75rem;
            }

            .admin-grid:not(.liste-seule) .zone-liste {
                position: sticky;
                top: 1rem;
                max-height: calc(100vh - 2rem);
                overflow-y: auto;
                padding: 0 .5rem .5rem .25rem;
                margin: 0 -.5rem 0 -.25rem;
            }

            .liste-tete {
                position: sticky;
                top: 0;
                z-index: 5;
            }

            .admin-grid:not(.liste-seule) .zone-side {
                position: sticky;
                top: 1rem;
            }

            .participations { max-height: 45vh; }
        }

        @media (min-width: 1500px) {
            .admin-grid:not(.liste-seule) {
                grid-template-columns: 360px minmax(0, 1fr) minmax(380px, 26%);
            }
        }

        .admin-grid.liste-seule {
            grid-template-columns: minmax(0, 1fr);
            grid-template-areas: "liste";
            max-width: 760px;
        }

        .admin-grid>div {
            min-width: 0;
        }

        @media (max-width: 900px) {
            .admin-grid {
                grid-template-columns: minmax(0, 1fr);
                grid-template-areas: "form" "side" "liste";
                grid-template-rows: auto;
            }

            .entete h1 {
                font-size: 1.5rem;
            }
        }

        /* Cartes */
        article {
            background: #fff;
            border: 0;
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            margin: 0 0 1.5rem;
            padding: 1.25rem 1.5rem;
        }

        article h1 {
            font-size: 1.5rem;
            margin-bottom: 1.25rem;
        }

        article h3 {
            font-size: 1.1rem;
            margin: 0 0 1rem;
        }

        article hr {
            margin: 1.5rem 0;
        }

        input:not([type=checkbox]):not([type=radio]):not([type=color]),
        select,
        textarea {
            border-radius: 10px;
            background: #fbfaf7;
        }

        input[type="color"] {
            border-radius: 10px;
        }

        form small {
            color: var(--muted-color);
        }

        /* Formulaire d'édition */
        .zone-form .champ {
            margin: 0 0 1.1rem;
            min-width: 0;
        }

        .zone-form .champ label:not(.interrupteur):not(.case):not(.bouton-fichier) {
            margin: 0 0 .4rem;
            font-weight: 600;
            font-size: .9rem;
        }

        .zone-form .champ input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=file]),
        .zone-form .champ select,
        .zone-form .champ textarea {
            margin: 0 !important;
            width: 100%;
            min-width: 0;
            box-sizing: border-box;
        }

        .zone-form .champ input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=file]),
        .zone-form .champ select {
            height: 3rem;
        }

        .zone-form small.opt {
            font-weight: 400;
            font-size: .75rem;
            color: var(--muted-color);
            margin-left: .35rem;
        }

        .form-sections {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1.25rem;
            margin: 1.5rem 0 0;
            align-items: stretch;
        }

        .form-sections .col {
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
            min-width: 0;
        }

        .form-sections .col > .bloc:last-child {
            flex: 1;
        }

        .bloc {
            background: #fbfaf7;
            border: 1px solid #ece8dc;
            border-radius: 14px;
            padding: 1.25rem 1.25rem .15rem;
            margin: 0;
            min-width: 0;
        }

        .bloc h3 {
            font-size: 1rem;
            margin: 0 0 1rem;
        }

        .bloc input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=file]),
        .bloc select,
        .bloc textarea {
            background: #fff;
        }

        .date {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 0 1rem;
        }

        .ligne-2 {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 0 1rem;
        }

        @media (max-width: 500px) {
            .date,
            .ligne-2 {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        /* Cases et interrupteurs */
        .zone-form label.interrupteur,
        .zone-form label.case {
            display: flex;
            align-items: center;
            gap: .7rem;
            margin: 0;
            font-weight: 500;
            font-size: .95rem;
            cursor: pointer;
        }

        .zone-form label.interrupteur input,
        .zone-form label.case input {
            margin: 0;
            flex: none;
        }

        .zone-form label.case {
            margin-top: .9rem;
            font-size: .9rem;
        }

        /* Couleur */
        .couleur {
            display: flex;
            gap: .6rem;
            align-items: center;
        }

        .couleur input[type=color] {
            -webkit-appearance: none;
            appearance: none;
            flex: none;
            width: 3rem;
            height: 3rem;
            padding: 0;
            margin: 0;
            border: 1px solid var(--form-element-border-color, #cfd5da);
            border-radius: 50%;
            background: none;
            cursor: pointer;
            overflow: hidden;
        }

        .couleur input[type=color]::-webkit-color-swatch-wrapper {
            padding: 0;
        }

        .couleur input[type=color]::-webkit-color-swatch {
            border: 0;
            border-radius: 50%;
        }

        .couleur input[type=color]::-moz-color-swatch {
            border: 0;
            border-radius: 50%;
        }

        .zone-form .couleur input[type=text] {
            flex: 1;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            text-transform: lowercase;
        }

        /* Image */
        #imageContainer {
            width: 100%;
            max-width: 420px;
            aspect-ratio: 16 / 9;
            border-radius: 12px;
            overflow: hidden;
            background: #f0ede4;
            margin: 0 0 .75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
            font-size: .85rem;
        }

        #imageContainer img {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: cover;
        }

        #imageContainer.barree img {
            opacity: .25;
            filter: grayscale(1);
        }

        .sr-only {
            position: absolute !important;
            width: 1px;
            height: 1px;
            margin: -1px !important;
            padding: 0 !important;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            border: 0 !important;
            opacity: 0;
        }

        .depot {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .6rem;
            border: 1.5px dashed #d9d5ca;
            border-radius: 12px;
            background: #fff;
            min-width: 0;
            flex-wrap: wrap;
            transition: border-color .15s, background .15s;
        }

        .depot.survol {
            border-color: var(--primary);
            background: #fdf6e6;
        }

        .depot:has(input:focus-visible) {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-focus);
        }

        .zone-form label.bouton-fichier {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            flex: none;
            margin: 0;
            padding: .55rem 1rem;
            border-radius: 999px;
            background: var(--primary);
            color: #111;
            font-weight: 600;
            font-size: .85rem;
            cursor: pointer;
            white-space: nowrap;
        }

        .zone-form label.bouton-fichier:hover {
            background: var(--primary-hover);
        }

        .nom-fichier {
            min-width: 0;
            flex: 1 1 8rem;
            font-size: .85rem;
            color: var(--muted-color);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .aide {
            display: block;
            margin-top: .5rem;
            font-size: .78rem;
            line-height: 1.4;
        }

        .erreur-inline {
            color: #8a1f17;
            display: block;
            min-height: 0;
        }

        .erreur-inline:empty {
            display: none;
        }

        /* Barre d'actions */
        .form-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 1.5rem;
            padding-top: 1.25rem;
            border-top: 1px solid var(--muted-border-color);
        }

        .form-actions button {
            width: auto;
            margin: 0;
            padding: .8rem 2.5rem;
        }

        @media (max-width: 500px) {
            .form-actions button {
                width: 100%;
            }
        }

        .message-erreur {
            background: #fdecea;
            color: #8a1f17;
            border-radius: 10px;
            padding: .7rem 1rem;
            margin: 0 0 1.25rem;
            font-size: .9rem;
        }

        /* Participations */
        .participations {
            font-size: .85rem;
            max-height: 60vh;
            overflow-y: auto;
            margin-top: .75rem;
        }

        .participations table {
            margin: 0;
        }

        .participations th,
        .participations td {
            padding: .45rem .5rem;
            word-break: break-word;
        }

        .participations thead th {
            position: sticky;
            top: 0;
            background: #fff;
            font-size: .75rem;
            white-space: nowrap;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #777;
        }

        /* Partage */
        article code {
            display: block;
            white-space: normal;
            word-break: break-all;
            margin: .5rem 0 1rem;
            border-radius: 8px;
            font-size: .8rem;
        }

        article figure {
            margin: 1rem 0 0;
        }

        a[target="_blank"]::after {
            content: '⇗';
            margin-left: .4em;
            font-size: .75em;
            vertical-align: middle;
        }

        /* Liste des événements */
        h2.titre-liste {
            font-size: 1.2rem;
            margin: 0 0 1rem;
            color: #555;
        }

        .liste-tete {
            background: #f6f4ef;
            padding: .25rem 0 .75rem;
        }

        .liste-tete h2.titre-liste {
            margin: 0 0 .6rem;
            font-size: 1.05rem;
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: .5rem;
        }

        .liste-tete .compteur {
            font-size: .75rem;
            font-weight: 400;
            white-space: nowrap;
            color: var(--muted-color);
        }

        .recherche {
            position: relative;
        }

        .recherche > i.fa-magnifying-glass {
            position: absolute;
            left: .85rem;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            pointer-events: none;
            font-size: .85rem;
        }

        .recherche input[type=search] {
            margin: 0;
            padding-left: 2.2rem;
            padding-right: 2.2rem;
            border-radius: 999px;
            background: #fff;
            height: 2.6rem;
            font-size: .85rem;
            text-overflow: ellipsis;
            background-image: none;
        }

        .recherche .effacer {
            position: absolute;
            right: .4rem;
            top: 50%;
            transform: translateY(-50%);
            width: 1.8rem;
            height: 1.8rem;
            padding: 0;
            margin: 0;
            border: 0;
            border-radius: 50%;
            background: #eee;
            color: #555;
            font-size: .75rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .recherche .effacer:hover {
            background: var(--primary);
            color: #111;
        }

        .aucun-resultat {
            text-align: center;
            color: var(--muted-color);
            padding: 1.5rem .5rem;
        }

        article.evt {
            --c: #e9b142;
            border-left: 5px solid var(--c);
            padding: .6rem .75rem .6rem .6rem;
            margin-bottom: .75rem;
            display: grid;
            grid-template-columns: 112px minmax(0, 1fr);
            gap: .75rem;
            align-items: start;
            transition: box-shadow .15s ease;
        }

        article.evt:hover {
            box-shadow: 0 2px 6px rgba(0, 0, 0, .1), 0 14px 32px rgba(0, 0, 0, .1);
        }

        article.evt .vignette {
            position: relative;
            display: block;
            aspect-ratio: 16 / 9;
            border-radius: 8px;
            background: var(--c);
            overflow: visible;
        }

        article.evt .vignette > img.fond {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 8px;
            display: block;
        }

        article.evt .vignette > img.pastille {
            position: absolute;
            right: -.3rem;
            bottom: -.3rem;
            width: 30px;
            height: 30px;
            object-fit: contain;
            background: #fff;
            border-radius: 8px;
            padding: 2px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .25);
        }

        article.evt .infos {
            min-width: 0;
        }

        article.evt .infos > a.titre {
            font-weight: 700;
            color: #111;
            text-decoration: none;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.25;
            font-size: .95rem;
        }

        article.evt .infos .quand {
            display: block;
            margin-top: .15rem;
            font-size: .8rem;
            color: #666;
        }

        article.evt .infos small.parts {
            display: block;
            margin-top: .1rem;
            font-size: .75rem;
            line-height: 1.3;
        }

        article.evt .outils {
            display: flex;
            gap: .35rem;
            margin-top: .4rem;
        }

        article.evt .outils a {
            width: 1.9rem;
            height: 1.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #f6f4ef;
            color: #333;
            text-decoration: none;
            font-size: .75rem;
        }

        article.evt .outils a:hover {
            background: var(--c);
        }

        article.selected {
            outline: 2px solid var(--c, #e9b142);
        }

        article.past {
            opacity: .65;
        }
    </style>
</head>

<body>
    <main class="container">
        <header class="entete">
            <img src="img/logo.png" alt="Coworking Metz">
            <div class="titres">
                <h1>Administration</h1>
                <p>Événements du Coworking Metz</p>
            </div>
            <div class="actions">
                <a role="button" class="secondary" href="/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour au site</a>
                <a role="button" href="admin.php?new"><i class="fa-solid fa-plus" aria-hidden="true"></i> Créer un événement</a>
            </div>
        </header>
        <div class="admin-grid <?= ($id || $new) ? '' : 'liste-seule'; ?>">
            <?php if ($id || $new) { ?>
                <article class="zone-form">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="form[id]" value="<?= htmlspecialchars($evenement['id'] ?? ''); ?>">
                        <h1><?= htmlspecialchars($titre); ?>
                        </h1>
                        <?php if ($erreur) { ?><p class="message-erreur" role="alert"><?= htmlspecialchars($erreur); ?></p><?php } ?>

                        <div class="champ">
                            <label for="evenement">Nom de l'événement</label>
                            <input type="text" id="evenement" name="form[evenement]" required value="<?= htmlspecialchars($evenement['evenement'] ?? ''); ?>">
                        </div>
                        <div class="champ">
                            <label for="description">Description <small class="opt">Facultatif</small></label>
                            <textarea id="description" name="form[description]"><?= htmlspecialchars($evenement['description'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-sections">
                            <div class="col">
                                <section class="bloc">
                                    <h3>Date et lieu</h3>
                                    <div class="champ">
                                        <label for="lieu">Lieu <small class="opt">Facultatif</small></label>
                                        <input type="text" id="lieu" name="form[lieu]" value="<?= htmlspecialchars($evenement['lieu'] ?? ''); ?>">
                                    </div>
                                    <div class="champ">
                                        <label class="interrupteur" for="withdate">
                                            <input type="checkbox" role="switch" name="form[withdate]" id="withdate" value="1" <?= ($evenement['withdate'] ?? '') ? 'checked' : ''; ?>>
                                            <span>Définir une date pour l'évènement</span>
                                        </label>
                                    </div>
                                    <div class="date">
                                        <div class="champ">
                                            <label for="date">Date</label>
                                            <input type="date" id="date" name="form[date]" value="<?= htmlspecialchars($evenement['date'] ?? ''); ?>">
                                        </div>
                                        <div class="champ">
                                            <label for="heure">Heure <small class="opt">Facultatif</small></label>
                                            <input type="time" id="heure" name="form[heure]" value="<?= htmlspecialchars($evenement['heure'] ?? ''); ?>">
                                        </div>
                                    </div>
                                </section>
                                <section class="bloc">
                                    <h3>Calendrier</h3>
                                    <div class="champ">
                                        <label class="interrupteur" for="calendrier">
                                            <input type="checkbox" role="switch" name="form[calendrier]" id="calendrier" value="1" <?= ($evenement['calendrier'] ?? '') ? 'checked' : ''; ?>>
                                            <span>Faire figurer dans le calendrier du coworking</span>
                                        </label>
                                    </div>
                                </section>
                            </div>
                            <div class="col">
                                <section class="bloc">
                                    <h3>Personnalisation</h3>
                                    <?php $couleurSaisie = $evenement['couleur'] ?? ''; $couleurPicker = preg_match('/^#[0-9a-f]{6}$/i', $couleurSaisie) ? $couleurSaisie : '#e9b142'; ?>
                                    <div class="ligne-2">
                                        <div class="champ">
                                            <label for="couleur">Couleur</label>
                                            <div class="couleur">
                                                <input type="color" id="couleur_picker" aria-label="Choisir la couleur" value="<?= htmlspecialchars($couleurPicker); ?>">
                                                <input type="text" id="couleur" name="form[couleur]" placeholder="#e9b142" maxlength="7" spellcheck="false" autocomplete="off" value="<?= htmlspecialchars($couleurSaisie); ?>">
                                            </div>
                                        </div>
                                        <div class="champ">
                                            <label for="logo">Logo</label>
                                            <select id="logo" name="form[logo]"><?php foreach (logos() as $logo) { ?>
                                                    <option <?= $logo['url'] == ($evenement['logo'] ?? false) ? 'selected' : ''; ?> value="<?= $logo['url']; ?>"><?= $logo['nom']; ?></option>
                                                <?php } ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="champ">
                                        <label for="image_file">Image</label>
                                        <?php $imageActuelle = $evenement['image_source'] ?? $evenement['image_url'] ?? ''; ?>
                                        <div id="imageContainer"><?php if ($imageActuelle) { ?><img src="<?= htmlspecialchars($imageActuelle); ?>" alt="Image actuelle"><?php } else { ?>Aucune image<?php } ?></div>
                                        <div class="depot" id="depot">
                                            <input type="file" id="image_file" name="image_file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif">
                                            <label for="image_file" class="bouton-fichier"><i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i> Choisir une image…</label>
                                            <span class="nom-fichier" id="nomFichier">ou glisser-déposer ici</span>
                                        </div>
                                        <small class="aide">JPEG, PNG, WebP ou GIF — 8 Mo maximum.<?= $imageActuelle ? ' Choisir un fichier remplace l\'image actuelle.' : ''; ?></small>
                                        <small class="erreur-inline" id="imageErreur" role="alert"></small>
                                        <?php if ($imageActuelle) { ?>
                                            <label class="case" for="image_supprimer">
                                                <input type="checkbox" name="image_supprimer" id="image_supprimer" value="1">
                                                <span>Supprimer l'image actuelle</span>
                                            </label>
                                        <?php } ?>
                                    </div>
                                </section>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button type="submit">Enregistrer</button>
                        </div>
                    </form>
                </article>
            <?php } ?>
            <div class="zone-side">
                <?php if ($evenement['id'] ?? false) { ?>
                    <article>
                        <h3>Participations</h3>
                        <small><?= participationEvenement($evenement) ?></small>
                        <div class="participations">
                            <?php if ($participations) { ?>
                                <table role="grid">
                                    <thead>
                                        <tr>
                                            <th scope="col">Réponse</th>
                                            <th scope="col">Participant</th>
                                            <th scope="col">Pers.</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($participations as $participation) { ?>
                                            <tr>
                                                <td>
                                                    <?= $participation['participe'] == 'ok' ? '👍' : '' ?>
                                                    <?= $participation['participe'] == 'ko' ? '🚫' : '' ?>
                                                    <?= $participation['participe'] == 'maybe' ? '🤔' : '' ?>
                                                </td>
                                                <td><b><?= strstr($participation['email'], '@') ? htmlspecialchars($participation['email']) : '<i>Anonyme</i>'; ?></b></td>
                                                <td><?= $participation['nb'] > 1 ? '+ ' . ($participation['nb'] - 1) . ' accompagnateur(s)' : '1'; ?></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            <?php } else { ?>
                                Pas de réponses pour l'instant
                            <?php } ?>
                        </div>
                    </article>
                    <article>
                        <label>Url à partager pour que les gens indiquent leur participation
                            <a target="_blank" href="<?= urlEvenement($evenement); ?>">Voir la page de l'évènement</a></label>
                        <code><?= urlEvenement($evenement); ?></code>
                        <b>Liens rapides :</b>
                        <a href="<?= urlEvenement($evenement); ?>?p=ok&email={{contact.EMAIL}}">oui</a> |
                        <a href="<?= urlEvenement($evenement); ?>?p=ko&email={{contact.EMAIL}}">non</a> |
                        <a href="<?= urlEvenement($evenement); ?>?p=maybe&email={{contact.EMAIL}}">peut-être</a>
                        <figure>
                            <img width="150" alt="QR code" src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=<?= urlEvenement($evenement); ?>">
                        </figure>
                    </article>
                    <article>
                        <a role="button" class="secondary" href="admin.php?clone=<?= urlencode($evenement['id']); ?>" onclick="return confirm('Cloner cet événement ?');"><i class="fa-solid fa-clone" aria-hidden="true"></i> Cloner cet événement</a>
                    </article>
                <?php } ?>
            </div>
            <div class="zone-liste">
                <div class="liste-tete">
                    <h2 class="titre-liste">Tous les événements <span class="compteur" id="compteur" aria-live="polite"></span></h2>
                    <div class="recherche" role="search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" id="recherche" placeholder="Rechercher un événement…" aria-label="Rechercher un événement" autocomplete="off">
                        <button type="button" class="effacer hidden" id="effacer" title="Effacer la recherche" aria-label="Effacer la recherche"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </div>
                </div>
                <div id="cartes">
                <?php foreach ($evenements as $e) {
                    $quand = $dateCourte($e);
                    $logoE = !empty($e['logo']) ? $e['logo'] : 'img/logo.png';
                    $recherche = implode(' ', [
                        $e['evenement'] ?? '',
                        $e['lieu'] ?? '',
                        $e['description'] ?? '',
                        $quand,
                        (!empty($e['withdate']) && !empty($e['date'])) ? formatDateToFrench($e['date']) : '',
                    ]);
                ?>
                    <article class="evt <?= $e['id'] == $id ? 'selected' : ''; ?> <?= $e['date'] < date('Y-m-d') ? 'past' : ''; ?>" style="--c:<?= $couleurValide($e['couleur'] ?? ''); ?>" data-recherche="<?= htmlspecialchars($recherche); ?>">
                        <a class="vignette" href="admin.php?id=<?= htmlspecialchars($e['id']); ?>" tabindex="-1" aria-hidden="true">
                            <?php if (!empty($e['image_url'])) { ?><img class="fond" src="<?= htmlspecialchars($e['image_url']); ?>" alt="" loading="lazy" decoding="async"><?php } ?>
                            <img class="pastille" src="<?= htmlspecialchars($logoE); ?>" alt="" loading="lazy" decoding="async">
                        </a>
                        <div class="infos">
                            <a class="titre" href="admin.php?id=<?= htmlspecialchars($e['id']); ?>"><?= htmlspecialchars($e['evenement'] ?? ''); ?></a>
                            <?php if ($quand) { ?><span class="quand"><?= htmlspecialchars($quand); ?></span><?php } ?>
                            <small class="parts"><?= participationEvenement($e, true) ?></small>
                            <div class="outils"><a href="admin.php?id=<?= htmlspecialchars($e['id']); ?>" title="Modifier" aria-label="Modifier"><i class="fa-solid fa-pen" aria-hidden="true"></i></a> <a title="Cloner" aria-label="Cloner" href="admin.php?clone=<?= urlencode($e['id']); ?>" onclick="return confirm('Cloner cet événement ?');"><i class="fa-solid fa-clone" aria-hidden="true"></i></a> <a href="<?= urlEvenement($e); ?>" title="Voir" aria-label="Voir"><i class="fa-solid fa-eye" aria-hidden="true"></i></a></div>
                        </div>
                    </article>
                <?php } ?>
                </div>
                <p class="aucun-resultat hidden" id="aucun">Aucun résultat</p>
            </div>
        </div>
    </main>
</body>

</html>
