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

$participations = $participations ?? [];
// --- Agencement : classement des événements (à venir / sans date / passés) ---
$aujourdhui = date('Y-m-d');
$statutEvt = function ($e) use ($aujourdhui) {
    if (empty($e['withdate']) || empty($e['date'])) {
        return 'sans';
    }
    if ($e['date'] < $aujourdhui) {
        return 'passe';
    }
    return $e['date'] === $aujourdhui ? 'aujourdhui' : 'avenir';
};
$libStatut = ['sans' => 'Sans date', 'passe' => 'Passé', 'aujourdhui' => "Aujourd'hui", 'avenir' => 'À venir'];
$groupes = ['avenir' => [], 'sans' => [], 'passe' => []];
foreach ((is_array($evenements) ? $evenements : []) as $e) {
    if (!is_array($e) || !isset($e['id'])) {
        continue;
    }
    $s = $statutEvt($e);
    $groupes[$s === 'aujourdhui' ? 'avenir' : $s][] = $e;
}
$cle = function ($e) {
    return ($e['date'] ?? '') . ' ' . ($e['heure'] ?? '');
};
usort($groupes['avenir'], function ($a, $b) use ($cle) {
    return strcmp($cle($a), $cle($b));
});
usort($groupes['passe'], function ($a, $b) use ($cle) {
    return strcmp($cle($b), $cle($a));
});
$totalEvt = count($groupes['avenir']) + count($groupes['sans']) + count($groupes['passe']);
$modeEdition = ($id || $new);
$idSel = $evenement['id'] ?? null;

// Pastilles de réponses (présents / indécis / refus)
$pastilles = function ($e) {
    $ok = intval($e['ok'] ?? 0);
    $maybe = intval($e['maybe'] ?? 0);
    $ko = intval($e['ko'] ?? 0);
    if (!$ok && !$maybe && !$ko) {
        return '<span class="cpt vide">Aucune réponse</span>';
    }
    return '<span class="cpt ok" title="Participants"><i class="fa-solid fa-check" aria-hidden="true"></i> ' . $ok . '</span>'
        . '<span class="cpt maybe" title="Indécis"><i class="fa-solid fa-question" aria-hidden="true"></i> ' . $maybe . '</span>'
        . '<span class="cpt ko" title="Refus"><i class="fa-solid fa-xmark" aria-hidden="true"></i> ' . $ko . '</span>';
};

// Carte d'un événement (même balisage pour la grille du tableau de bord et la liste latérale)
$carte = function ($e) use ($id, $couleurValide, $dateCourte, $statutEvt, $libStatut, $pastilles) {
    $quand = $dateCourte($e);
    $statut = $statutEvt($e);
    $logoE = !empty($e['logo']) ? $e['logo'] : 'img/logo.png';
    $recherche = implode(' ', [
        $e['evenement'] ?? '',
        $e['lieu'] ?? '',
        $e['description'] ?? '',
        $quand,
        (!empty($e['withdate']) && !empty($e['date'])) ? formatDateToFrench($e['date']) : '',
    ]);
?>
    <article class="evt <?= $e['id'] == $id ? 'selected' : ''; ?> <?= $statut === 'passe' ? 'past' : ''; ?>" style="--c:<?= $couleurValide($e['couleur'] ?? ''); ?>" data-recherche="<?= htmlspecialchars($recherche); ?>">
        <a class="vignette" href="admin.php?id=<?= htmlspecialchars($e['id']); ?>" tabindex="-1" aria-hidden="true">
            <?php if (!empty($e['image_url'])) { ?><img class="fond" src="<?= htmlspecialchars($e['image_url']); ?>" alt="" loading="lazy" decoding="async"><?php } ?>
            <img class="pastille" src="<?= htmlspecialchars($logoE); ?>" alt="" loading="lazy" decoding="async">
        </a>
        <div class="infos">
            <div class="ligne-quand">
                <span class="badge st-<?= $statut; ?>"><?= htmlspecialchars($libStatut[$statut]); ?></span>
                <?php if ($quand) { ?><span class="quand"><?= htmlspecialchars($quand); ?></span><?php } ?>
            </div>
            <a class="titre" href="admin.php?id=<?= htmlspecialchars($e['id']); ?>"><?= htmlspecialchars($e['evenement'] ?? ''); ?></a>
            <?php if (!empty($e['lieu'])) { ?><span class="lieu-evt"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?= htmlspecialchars($e['lieu']); ?></span><?php } ?>
            <div class="cpts" title="<?= htmlspecialchars(participationEvenement($e, true)); ?>"><?= $pastilles($e); ?></div>
            <div class="outils"><a class="modif" href="admin.php?id=<?= htmlspecialchars($e['id']); ?>" title="Modifier" aria-label="Modifier"><i class="fa-solid fa-pen" aria-hidden="true"></i><span>Modifier</span></a> <a title="Cloner" aria-label="Cloner" href="admin.php?clone=<?= urlencode($e['id']); ?>" onclick="return confirm('Cloner cet événement ?');"><i class="fa-solid fa-clone" aria-hidden="true"></i></a> <a href="<?= urlEvenement($e); ?>" title="Voir" aria-label="Voir"><i class="fa-solid fa-eye" aria-hidden="true"></i></a></div>
        </div>
    </article>
<?php
};

// Sections de la liste : [clé, titre, icône, ouverte par défaut]
$passeContientSel = false;
foreach ($groupes['passe'] as $e) {
    if ($e['id'] == $id) {
        $passeContientSel = true;
    }
}
$sections = [
    ['avenir', 'À venir', 'fa-calendar-day', true],
    ['sans', 'Sans date', 'fa-calendar-minus', true],
    ['passe', 'Passés', 'fa-clock-rotate-left', $passeContientSel],
];

// Résumé de l'événement en cours
$statutCourant = $idSel ? $statutEvt($evenement) : '';
$totalPersonnes = function ($statut) use ($participations) {
    $n = 0;
    foreach (($participations ?? []) as $p) {
        if (($p['participe'] ?? '') === $statut) {
            $n += max(1, intval($p['nb'] ?? 1));
        }
    }
    return $n;
};
$emailsContact = [];
foreach (($participations ?? []) as $p) {
    if (in_array($p['participe'] ?? '', ['ok', 'maybe'], true) && strstr($p['email'] ?? '', '@')) {
        $emailsContact[] = $p['email'];
    }
}
$urlPublique = $idSel ? urlEvenement($evenement) : '';
?>
<!DOCTYPE html>
<html lang="fr" data-theme="light">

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
            const $ = (id) => document.getElementById(id);

            // Affichage conditionnel des champs date/heure
            const checkbox = document.querySelector('input[name="form[withdate]"]');
            const dateField = document.querySelector('.date');
            if (checkbox && dateField) {
                const toggleFields = () => dateField.classList.toggle('hidden', !checkbox.checked);
                toggleFields();
                checkbox.addEventListener('change', toggleFields);
            }

            // Recherche instantanée dans la liste (sections à venir / sans date / passés)
            const champ = $('recherche');
            const effacer = $('effacer');
            const cartes = Array.from(document.querySelectorAll('#cartes article.evt'));
            const groupes = Array.from(document.querySelectorAll('#cartes details.groupe'));
            const aucun = $('aucun');
            const compteur = $('compteur');
            const norm = (t) => (t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
            const index = cartes.map((c) => norm(c.dataset.recherche));
            let enRecherche = false;
            const filtrer = () => {
                const mots = norm(champ.value).split(/\s+/).filter(Boolean);
                let n = 0;
                cartes.forEach((c, i) => {
                    const ok = mots.every((m) => index[i].includes(m));
                    c.classList.toggle('hidden', !ok);
                    if (ok) n++;
                });
                const actif = mots.length > 0;
                groupes.forEach((g) => {
                    const v = g.querySelectorAll('article.evt:not(.hidden)').length;
                    g.querySelector('.n').textContent = v;
                    g.classList.toggle('hidden', actif && v === 0);
                    if (actif !== enRecherche) g.open = actif ? true : g.dataset.init === '1';
                });
                enRecherche = actif;
                if (aucun) aucun.classList.toggle('hidden', n > 0 || !cartes.length);
                effacer.classList.toggle('hidden', !champ.value);
                compteur.textContent = n + ' événement' + (n > 1 ? 's' : '');
                const sel = document.querySelector('#cartes article.selected:not(.hidden)');
                if (sel && actif) sel.scrollIntoView({block: 'nearest'});
            };
            if (champ) {
                champ.addEventListener('input', filtrer);
                champ.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Escape') { champ.value = ''; filtrer(); }
                });
                effacer.addEventListener('click', () => { champ.value = ''; filtrer(); champ.focus(); });
                filtrer();
            }

            // Copie dans le presse-papiers (lien public, e-mails)
            document.querySelectorAll('[data-copier]').forEach((b) => {
                b.addEventListener('click', async () => {
                    const texte = b.dataset.copier;
                    try {
                        await navigator.clipboard.writeText(texte);
                    } catch (e) {
                        const t = document.createElement('textarea');
                        t.value = texte;
                        document.body.appendChild(t);
                        t.select();
                        try { document.execCommand('copy'); } catch (e2) {}
                        t.remove();
                    }
                    const lib = b.querySelector('span');
                    const avant = lib.textContent;
                    lib.textContent = 'Copié';
                    setTimeout(() => { lib.textContent = avant; }, 1500);
                });
            });

            // Formulaire : image, couleur, aperçu en direct, état des modifications
            const form = document.querySelector('form.form-evt');
            const fileInput = $('image_file');
            const remove = $('image_supprimer');
            const erreur = $('imageErreur');
            const MAX = 8 * 1024 * 1024;
            const nomFichier = $('nomFichier');
            const depot = $('depot');
            const cTxt = $('couleur');
            const cPick = $('couleur_picker');
            const pv = $('apercu');
            let imageInitiale = pv ? (pv.dataset.image || '') : '';
            let blobUrl = '';
            const majApercu = () => {
                if (!pv) return;
                const mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
                const jours = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
                const titre = $('evenement').value.trim();
                $('pvTitre').textContent = titre || "Nom de l'événement";
                $('pvTitre').classList.toggle('vide', !titre);
                const c = /^#[0-9a-f]{6}$/i.test(cTxt.value) ? cTxt.value : '#e9b142';
                pv.style.setProperty('--c', c);
                $('pvLogo').src = $('logo').value || 'img/logo.png';
                let quand = '';
                const dv = $('date').value;
                if (checkbox.checked && /^\d{4}-\d{2}-\d{2}$/.test(dv)) {
                    const [y, m, j] = dv.split('-').map(Number);
                    const d = new Date(y, m - 1, j);
                    quand = jours[d.getDay()] + ' ' + j + ' ' + mois[m - 1];
                    if (y !== new Date().getFullYear()) quand += ' ' + y;
                    if ($('heure').value) quand += ' · ' + $('heure').value.slice(0, 5);
                }
                $('pvQuand').textContent = quand;
                $('pvQuand').classList.toggle('hidden', !quand);
                const lieu = $('lieu').value.trim();
                $('pvLieuTxt').textContent = lieu;
                $('pvLieu').classList.toggle('hidden', !lieu);
                const f = fileInput && fileInput.files[0];
                const src = (remove && remove.checked) ? '' : (f ? blobUrl : imageInitiale);
                const img = $('pvImg');
                if (src) { img.src = src; img.classList.remove('hidden'); } else { img.removeAttribute('src'); img.classList.add('hidden'); }
            };
            if (form) {
                const dirty = $('etat');
                form.addEventListener('input', () => { if (dirty) { dirty.textContent = 'Modifications non enregistrées'; dirty.classList.add('modifie'); } majApercu(); });
                form.addEventListener('change', () => { if (dirty) { dirty.textContent = 'Modifications non enregistrées'; dirty.classList.add('modifie'); } majApercu(); });
            }
            const majNom = () => {
                const f = fileInput.files[0];
                nomFichier.textContent = f ? f.name : 'ou glisser-déposer ici';
            };
            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    erreur.textContent = '';
                    const f = fileInput.files[0];
                    setTimeout(majNom, 0);
                    if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = ''; }
                    if (!f) { majApercu(); return; }
                    if (f.size > MAX) {
                        erreur.textContent = 'Image trop volumineuse (8 Mo maximum).';
                        fileInput.value = '';
                        majApercu();
                        return;
                    }
                    blobUrl = URL.createObjectURL(f);
                    if (remove) remove.checked = false;
                    majApercu();
                });
                if (remove) {
                    remove.addEventListener('change', function() {
                        if (remove.checked) fileInput.value = '';
                        majNom();
                        majApercu();
                    });
                }
                // Glisser-déposer sur la zone d'upload
                ['dragenter', 'dragover'].forEach((t) => depot.addEventListener(t, (ev) => { ev.preventDefault(); depot.classList.add('survol'); }));
                ['dragleave', 'drop'].forEach((t) => depot.addEventListener(t, (ev) => { ev.preventDefault(); depot.classList.remove('survol'); }));
                depot.addEventListener('drop', (ev) => {
                    if (ev.dataTransfer && ev.dataTransfer.files.length) {
                        fileInput.files = ev.dataTransfer.files;
                        fileInput.dispatchEvent(new Event('change', {bubbles: true}));
                    }
                });
                // Couleur : pastille et code hexa synchronisés (champ vide = couleur par défaut, inchangé à l'enregistrement)
                if (cTxt && cPick) {
                    cTxt.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(cTxt.value)) cPick.value = cTxt.value; });
                    cPick.addEventListener('input', () => { cTxt.value = cPick.value; });
                }
                majApercu();
            }
        });
    </script>
    <style>
        /* Accent du site : jaune, texte foncé.
           Pico définit --primary sur :root:not([data-theme=dark]) : on doit utiliser le même sélecteur (chargé après) pour gagner. */
        :root:not([data-theme="dark"]) {
            --primary: #e9b142;
            --primary-hover: #d99f2c;
            --primary-focus: rgba(233, 177, 66, .3);
            --primary-inverse: #1a1a1a;
            --primary-rgb: 233, 177, 66;
            --card-shadow: 0 1px 3px rgba(0, 0, 0, .08), 0 8px 24px rgba(0, 0, 0, .06);
            --bord: #e4dfd2;
            --encre: #1a1a1a;
            --lien: #8a5a00;
        }

        html,
        body {
            background: #f6f4ef;
        }

        .hidden {
            display: none !important;
        }

        a:not([role="button"]) {
            --color: var(--lien);
        }

        a:not([role="button"]):is(:hover, :active, :focus) {
            --color: #5c3b00;
        }

        /* Boutons */
        button,
        [role="button"],
        input[type="submit"] {
            border-radius: 999px;
            font-weight: 600;
            width: auto;
            margin: 0;
            border-color: var(--primary);
        }

        button:not(.secondary):not(.effacer),
        [role="button"]:not(.secondary),
        [type="submit"] {
            background: var(--primary);
            border-color: var(--primary);
            color: var(--primary-inverse);
        }

        button:not(.secondary):not(.effacer):is(:hover, :active, :focus),
        [role="button"]:not(.secondary):is(:hover, :active, :focus),
        [type="submit"]:is(:hover, :active, :focus) {
            background: var(--primary-hover);
            border-color: var(--primary-hover);
            color: var(--primary-inverse);
        }

        [role="button"]:focus,
        button:focus,
        [type="submit"]:focus {
            --box-shadow: 0 0 0 3px var(--primary-focus);
        }

        [role="button"].secondary,
        button.secondary {
            background: #fff;
            color: #333;
            border: 1px solid #d5d0c2;
        }

        [role="button"].secondary:is(:hover, :focus),
        button.secondary:is(:hover, :focus) {
            background: #f6f4ef;
            color: #111;
            border-color: #bdb7a6;
        }

        .btn-s {
            padding: .5rem 1rem;
            font-size: .88rem;
        }

        /* Cadre général */
        main.container {
            max-width: 1760px;
            width: 100%;
            padding: 1.25rem 1rem 0;
        }

        @media (min-width: 1200px) {
            main.container {
                padding-left: 2.5rem;
                padding-right: 2.5rem;
            }
        }

        /* En-tête */
        .entete {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 0 0 1.5rem;
            padding: 0 0 1.1rem;
            border-bottom: 1px solid var(--bord);
            flex-wrap: wrap;
        }

        .entete img {
            width: 48px;
            height: 48px;
            flex: none;
        }

        .entete .titres {
            flex: 1;
            min-width: 12rem;
        }

        .entete h1 {
            margin: 0;
            font-size: 1.6rem;
            line-height: 1.15;
        }

        .entete p {
            margin: .15rem 0 0;
            font-size: .9rem;
            color: var(--muted-color);
        }

        .entete .actions {
            display: flex;
            gap: .6rem;
            flex-wrap: wrap;
        }

        /* Cartes blanches */
        article,
        .resume {
            background: #fff;
            border: 0;
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            margin: 0 0 1.25rem;
            padding: 1.25rem 1.5rem;
        }

        article h3,
        .resume h2 {
            margin: 0;
        }

        .carte-titre {
            display: flex;
            align-items: center;
            gap: .6rem;
            margin: 0 0 1.1rem !important;
            font-size: 1.05rem;
        }

        .carte-titre i {
            color: #b98414;
            width: 1.1rem;
            text-align: center;
        }

        .carte-titre .aide-titre {
            margin-left: auto;
            font-size: .78rem;
            font-weight: 400;
            color: var(--muted-color);
        }

        /* Grille de la page */
        .admin-grid {
            display: grid;
            gap: 0 1.75rem;
            align-items: start;
            padding-bottom: 3rem;
        }

        .admin-grid > div,
        .admin-grid > section {
            min-width: 0;
        }

        .zone-main { grid-area: main; }
        .zone-side { grid-area: side; }
        .zone-liste { grid-area: liste; }

        /* Mode tableau de bord (aucun événement ouvert) */
        .admin-grid.mode-liste {
            grid-template-columns: minmax(0, 1fr);
            grid-template-areas: "liste";
        }

        /* Mode édition : mobile = une colonne */
        .admin-grid.mode-edit {
            grid-template-columns: minmax(0, 1fr);
            grid-template-areas: "main" "side" "liste";
        }

        @media (min-width: 860px) {
            .admin-grid.mode-edit {
                grid-template-columns: 290px minmax(0, 1fr);
                grid-template-areas: "liste main" "liste side";
                grid-template-rows: auto 1fr;
            }
        }

        @media (min-width: 1240px) {
            .admin-grid.mode-edit {
                grid-template-columns: 310px minmax(0, 1fr) 360px;
                grid-template-areas: "liste main side";
                grid-template-rows: auto;
            }

            .mode-edit .zone-side {
                position: sticky;
                top: 1rem;
                max-height: calc(100vh - 2rem);
                overflow-y: auto;
                padding: 0 .35rem .35rem 0;
                margin: 0 -.35rem 0 0;
            }
        }

        @media (min-width: 1600px) {
            .admin-grid.mode-edit {
                grid-template-columns: 340px minmax(0, 1fr) 400px;
            }
        }

        @media (min-width: 860px) {
            .mode-edit .zone-liste {
                position: sticky;
                top: 1rem;
                max-height: calc(100vh - 2rem);
                overflow-y: auto;
                padding: 0 .5rem .5rem .25rem;
                margin: 0 -.5rem 0 -.25rem;
            }
        }

        /* Liste : tête, recherche */
        .liste-tete {
            padding: .25rem 0 .9rem;
        }

        .mode-edit .liste-tete {
            position: sticky;
            top: 0;
            z-index: 5;
            background: #f6f4ef;
        }

        .liste-tete h2.titre-liste {
            font-size: 1.05rem;
            margin: 0 0 .6rem;
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: .5rem;
        }

        .mode-liste .liste-tete {
            display: flex;
            align-items: center;
            gap: 1rem 1.5rem;
            flex-wrap: wrap;
        }

        .mode-liste .liste-tete h2.titre-liste {
            margin: 0;
            font-size: 1.3rem;
        }

        .mode-liste .recherche {
            flex: 1 1 320px;
            max-width: 560px;
            margin-left: auto;
        }

        .liste-tete .compteur {
            font-size: .78rem;
            font-weight: 400;
            white-space: nowrap;
            color: var(--muted-color);
        }

        .recherche {
            position: relative;
        }

        .recherche > i.fa-magnifying-glass {
            position: absolute;
            left: .95rem;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            pointer-events: none;
            font-size: .85rem;
        }

        .recherche input[type=search] {
            margin: 0;
            padding-left: 2.4rem;
            padding-right: 2.4rem;
            border-radius: 999px;
            background: #fff;
            height: 2.7rem;
            font-size: .9rem;
            text-overflow: ellipsis;
            background-image: none;
        }

        .recherche .effacer {
            position: absolute;
            right: .45rem;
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

        /* Sections repliables de la liste */
        details.groupe {
            border: 0;
            margin: 0 0 1.25rem;
            padding: 0;
        }

        details.groupe > summary {
            display: flex;
            align-items: center;
            gap: .6rem;
            margin: 0 0 .8rem;
            padding: 0;
            font-size: .8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #6b665a;
            line-height: 1.4;
        }

        details.groupe > summary:focus {
            --box-shadow: none;
            color: #111;
        }

        details.groupe > summary .t {
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        details.groupe > summary .n {
            background: #ebe6d8;
            border-radius: 999px;
            padding: .05rem .55rem;
            font-size: .75rem;
            letter-spacing: 0;
            color: #4b473d;
        }

        details.groupe > summary::after {
            margin-left: auto;
        }

        details.groupe[open] > summary {
            margin-bottom: .8rem;
        }

        .cartes {
            display: grid;
            gap: 1.25rem;
            grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
        }

        .mode-edit .cartes {
            grid-template-columns: minmax(0, 1fr);
            gap: .6rem;
        }

        .vide-liste {
            text-align: center;
            padding: 3rem 1.5rem;
            color: var(--muted-color);
        }

        .vide-liste i {
            font-size: 2rem;
            color: #c9c2ad;
            margin-bottom: .75rem;
            display: block;
        }

        .vide-liste p {
            margin: 0 0 1rem;
        }

        .vide-liste.compact {
            padding: 1.25rem 1rem;
            font-size: .88rem;
        }

        .aucun-resultat {
            text-align: center;
            color: var(--muted-color);
            padding: 1.5rem .5rem;
        }

        /* Carte d'événement : version grille (tableau de bord) */
        article.evt {
            --c: #e9b142;
            position: relative;
            display: flex;
            flex-direction: column;
            padding: 0;
            margin: 0;
            overflow: hidden;
            border-top: 5px solid var(--c);
            transition: box-shadow .15s ease, transform .15s ease;
        }

        article.evt:hover {
            box-shadow: 0 2px 6px rgba(0, 0, 0, .1), 0 14px 32px rgba(0, 0, 0, .12);
            transform: translateY(-2px);
        }

        article.evt .vignette {
            position: relative;
            display: block;
            aspect-ratio: 16 / 9;
            background: color-mix(in srgb, var(--c) 30%, #fff);
        }

        article.evt .vignette > img.fond {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        article.evt .vignette > img.pastille {
            position: absolute;
            right: .6rem;
            bottom: .6rem;
            width: 38px;
            height: 38px;
            object-fit: contain;
            background: #fff;
            border-radius: 9px;
            padding: 3px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .25);
        }

        article.evt .infos {
            min-width: 0;
            padding: .85rem 1rem 1rem;
            display: flex;
            flex-direction: column;
            flex: 1;
            gap: .3rem;
        }

        article.evt .ligne-quand {
            display: flex;
            align-items: center;
            gap: .5rem;
            flex-wrap: wrap;
            font-size: .8rem;
            color: #666;
        }

        article.evt .infos > a.titre {
            font-weight: 700;
            color: var(--encre);
            text-decoration: none;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            line-height: 1.25;
            font-size: 1.05rem;
        }

        /* La carte entière est cliquable ; les outils restent au-dessus */
        article.evt .infos > a.titre::after {
            content: '';
            position: absolute;
            inset: 0;
            z-index: 1;
        }

        article.evt .lieu-evt {
            font-size: .8rem;
            color: #666;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        article.evt .lieu-evt i {
            color: #b98414;
            margin-right: .2rem;
        }

        .cpts {
            display: flex;
            gap: .35rem;
            flex-wrap: wrap;
            margin-top: .15rem;
        }

        .cpt {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            padding: .1rem .55rem;
            border-radius: 999px;
            font-size: .75rem;
            font-weight: 600;
            background: #f0ede4;
            color: #444;
        }

        .cpt.ok { background: #e3f3e6; color: #1d6b2f; }
        .cpt.maybe { background: #fdf1d6; color: #8a5a00; }
        .cpt.ko { background: #fbe5e2; color: #8a1f17; }
        .cpt.vide { background: none; padding-left: 0; font-weight: 400; color: var(--muted-color); }

        .badge {
            display: inline-block;
            padding: .08rem .6rem;
            border-radius: 999px;
            font-size: .7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            background: #eee;
            color: #555;
        }

        .badge.st-avenir { background: #e3f3e6; color: #1d6b2f; }
        .badge.st-aujourdhui { background: var(--primary); color: #1a1a1a; }
        .badge.st-passe { background: #ece9e0; color: #6b665a; }
        .badge.st-sans { background: #e8eef8; color: #2d4a7a; }

        article.evt .outils {
            display: flex;
            gap: .35rem;
            margin-top: auto;
            padding-top: .6rem;
            position: relative;
            z-index: 2;
        }

        article.evt .outils a {
            height: 2rem;
            min-width: 2rem;
            padding: 0 .55rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .4rem;
            border-radius: 999px;
            background: #f6f4ef;
            color: #333;
            text-decoration: none;
            font-size: .78rem;
            font-weight: 600;
        }

        article.evt .outils a:hover {
            background: var(--c);
            color: #111;
        }

        article.evt .outils a.modif {
            margin-right: auto;
        }

        article.past .vignette,
        article.past .infos > a.titre {
            opacity: .7;
        }

        article.selected {
            outline: 2px solid var(--c, #e9b142);
            outline-offset: 0;
        }

        /* Carte d'événement : version compacte (liste latérale en édition) */
        .mode-edit article.evt {
            flex-direction: row;
            align-items: stretch;
            border-top: 0;
            border-left: 5px solid var(--c);
            border-radius: 12px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .07);
        }

        .mode-edit article.evt:hover {
            transform: none;
        }

        .mode-edit article.evt .vignette {
            flex: none;
            width: 84px;
            aspect-ratio: auto;
            align-self: stretch;
            min-height: 72px;
        }

        .mode-edit article.evt .vignette > img.pastille {
            width: 24px;
            height: 24px;
            right: .25rem;
            bottom: .25rem;
            border-radius: 6px;
            padding: 2px;
        }

        .mode-edit article.evt .infos {
            padding: .5rem .65rem;
            gap: .1rem;
        }

        .mode-edit article.evt .infos > a.titre {
            font-size: .88rem;
        }

        .mode-edit article.evt .ligne-quand {
            order: 2;
            font-size: .75rem;
        }

        .mode-edit article.evt .ligne-quand .badge,
        .mode-edit article.evt .lieu-evt {
            display: none;
        }

        .mode-edit article.evt .cpts {
            order: 3;
            margin: 0;
        }

        .mode-edit article.evt .cpt {
            font-size: .68rem;
            padding: 0 .45rem;
        }

        .mode-edit article.evt .cpt.vide {
            display: none;
        }

        .mode-edit article.evt .outils {
            display: none;
        }

        .mode-edit article.evt:hover .outils,
        .mode-edit article.evt:focus-within .outils {
            display: flex;
            position: absolute;
            right: .4rem;
            top: .4rem;
            padding: .2rem;
            background: #fff;
            border-radius: 999px;
            box-shadow: 0 1px 6px rgba(0, 0, 0, .2);
            margin: 0;
        }

        .mode-edit article.evt .outils a {
            height: 1.7rem;
            min-width: 1.7rem;
            padding: 0;
        }

        .mode-edit article.evt .outils a.modif span {
            display: none;
        }

        .mode-edit article.evt .outils a.modif {
            margin: 0;
        }

        /* Résumé de l'événement en cours */
        .resume {
            --c: #e9b142;
            display: grid;
            grid-template-columns: 168px minmax(0, 1fr);
            gap: 1rem 1.4rem;
            align-items: center;
            padding: 1rem 1.25rem 1rem 1rem;
            border-top: 5px solid var(--c);
        }

        .resume.nouveau {
            grid-template-columns: minmax(0, 1fr);
            padding: 1.1rem 1.5rem;
        }

        .resume-vignette {
            position: relative;
            aspect-ratio: 16 / 9;
            border-radius: 10px;
            background: color-mix(in srgb, var(--c) 30%, #fff);
        }

        .resume-vignette img.fond {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 10px;
            display: block;
        }

        .resume-vignette img.pastille {
            position: absolute;
            right: -.35rem;
            bottom: -.35rem;
            width: 34px;
            height: 34px;
            object-fit: contain;
            background: #fff;
            border-radius: 8px;
            padding: 3px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .25);
        }

        .resume h2 {
            font-size: 1.45rem;
            line-height: 1.2;
            margin: .35rem 0 .3rem;
        }

        .resume .meta {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: .4rem .75rem;
            font-size: .88rem;
            color: #555;
        }

        .resume .meta i {
            color: #b98414;
            margin-right: .25rem;
        }

        .resume .cpts {
            margin-top: .6rem;
        }

        .resume .cpt {
            font-size: .82rem;
            padding: .15rem .7rem;
        }

        .resume-actions {
            grid-column: 1 / -1;
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
            padding-top: .9rem;
            border-top: 1px solid #f0ede4;
        }

        .resume-actions [role="button"],
        .resume-actions button {
            padding: .5rem 1rem;
            font-size: .85rem;
            white-space: nowrap;
            text-align: center;
        }

        .resume.nouveau h2 {
            margin: 0;
        }

        .resume.nouveau p {
            margin: .25rem 0 0;
            color: var(--muted-color);
            font-size: .9rem;
        }

        @media (max-width: 560px) {
            .resume:not(.nouveau) {
                grid-template-columns: 110px minmax(0, 1fr);
            }

            .resume h2 {
                font-size: 1.2rem;
            }
        }

        /* Formulaire */
        .form-evt .champ {
            margin: 0 0 1.1rem;
            min-width: 0;
        }

        .form-evt .champ label:not(.interrupteur):not(.case):not(.bouton-fichier) {
            margin: 0 0 .4rem;
            font-weight: 600;
            font-size: .9rem;
        }

        .form-evt .champ input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=file]),
        .form-evt .champ select,
        .form-evt .champ textarea {
            margin: 0 !important;
            width: 100%;
            min-width: 0;
            box-sizing: border-box;
            border-radius: 10px;
            background: #fbfaf7;
        }

        .form-evt .champ input:not([type=checkbox]):not([type=radio]):not([type=color]):not([type=file]),
        .form-evt .champ select {
            height: 3rem;
        }

        .form-evt textarea {
            min-height: 9rem;
            resize: vertical;
        }

        .form-evt small.opt {
            font-weight: 400;
            font-size: .75rem;
            color: var(--muted-color);
            margin-left: .35rem;
        }

        .form-evt .champ.nom input {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .quand-bloc {
            background: #fbfaf7;
            border: 1px solid #ece8dc;
            border-radius: 12px;
            padding: .9rem 1rem .1rem;
            margin: 0 0 1.1rem;
        }

        .quand-bloc .champ:last-child {
            margin-bottom: .9rem;
        }

        .quand-bloc .date {
            margin-top: .9rem;
        }

        .quand-bloc .date .champ:last-child {
            margin-bottom: .9rem;
        }

        .date,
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

        .form-evt label.interrupteur {
            display: flex;
            align-items: center;
            gap: .7rem;
            margin: 0;
            font-weight: 600;
            font-size: .95rem;
            cursor: pointer;
        }

        .form-evt label.case {
            display: flex;
            align-items: center;
            gap: .6rem;
            margin: .9rem 0 0;
            font-weight: 500;
            font-size: .88rem;
            cursor: pointer;
        }

        .form-evt label.interrupteur input,
        .form-evt label.case input {
            margin: 0;
            flex: none;
        }

        .form-evt .sous-aide {
            display: block;
            margin: .35rem 0 0 3.1rem;
            font-size: .78rem;
            font-weight: 400;
            color: var(--muted-color);
        }

        /* Apparence : champs + aperçu en direct */
        .apparence {
            container-type: inline-size;
        }

        .apparence-grille {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1.25rem 2rem;
            align-items: start;
        }

        .apparence-apercu {
            max-width: 340px;
        }

        @container (min-width: 500px) {
            .apparence-grille {
                grid-template-columns: minmax(0, 1fr) 250px;
            }

            .apparence-apercu {
                order: 2;
                position: sticky;
                top: 1rem;
            }

            .apparence-champs .ligne-2 {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        @container (min-width: 760px) {
            .apparence-grille {
                grid-template-columns: minmax(0, 1fr) 300px;
            }

            .apparence-champs .ligne-2 {
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            }
        }

        .apercu-label {
            font-size: .8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #6b665a;
            margin: 0 0 .6rem;
            display: flex;
            align-items: center;
            gap: .4rem;
        }

        .apercu-label small {
            text-transform: none;
            letter-spacing: 0;
            font-weight: 400;
        }

        .apercu {
            --c: #e9b142;
            background: #fff;
            border-radius: 14px;
            overflow: hidden;
            border-top: 5px solid var(--c);
            box-shadow: var(--card-shadow);
            pointer-events: none;
            user-select: none;
        }

        .apercu .pv-visuel {
            position: relative;
            aspect-ratio: 16 / 9;
            background: color-mix(in srgb, var(--c) 30%, #fff);
        }

        .apercu .pv-visuel > img#pvImg {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .apercu .pv-visuel > img#pvLogo {
            position: absolute;
            right: .6rem;
            bottom: .6rem;
            width: 38px;
            height: 38px;
            object-fit: contain;
            background: #fff;
            border-radius: 9px;
            padding: 3px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .25);
        }

        .apercu .pv-corps {
            padding: .85rem 1rem 1rem;
        }

        .apercu .pv-quand {
            font-size: .8rem;
            font-weight: 600;
            color: #8a5a00;
            margin: 0 0 .2rem;
        }

        .apercu .pv-titre {
            font-weight: 700;
            font-size: 1.05rem;
            line-height: 1.25;
            margin: 0;
            color: var(--encre);
        }

        .apercu .pv-titre.vide {
            color: #aaa;
            font-weight: 500;
        }

        .apercu .pv-lieu {
            font-size: .8rem;
            color: #666;
            margin: .3rem 0 0;
        }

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

        .form-evt .couleur input[type=text] {
            flex: 1;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            text-transform: lowercase;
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
            border: 1.5px dashed #d5d0c2;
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

        .form-evt label.bouton-fichier {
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

        .form-evt label.bouton-fichier:hover {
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

        .message-erreur {
            background: #fdecea;
            color: #8a1f17;
            border-radius: 10px;
            padding: .7rem 1rem;
            margin: 0 0 1.25rem;
            font-size: .9rem;
        }

        /* Barre d'enregistrement collante */
        .form-actions {
            position: sticky;
            bottom: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: .75rem;
            margin: 0 -.5rem;
            padding: .85rem 1.25rem;
            background: rgba(255, 255, 255, .96);
            backdrop-filter: blur(6px);
            border: 1px solid var(--bord);
            border-radius: 14px;
            box-shadow: 0 -4px 18px rgba(0, 0, 0, .08);
        }

        .form-actions .etat {
            margin-right: auto;
            font-size: .85rem;
            color: var(--muted-color);
        }

        .form-actions .etat.modifie {
            color: #8a5a00;
            font-weight: 600;
        }

        .form-actions .etat.modifie::before {
            content: '';
            display: inline-block;
            width: .55rem;
            height: .55rem;
            border-radius: 50%;
            background: var(--primary);
            margin-right: .5rem;
        }

        .form-actions [type="submit"] {
            width: auto;
            white-space: nowrap;
            padding: .7rem 2.2rem;
        }

        .form-actions [role="button"] {
            padding: .7rem 1.3rem;
        }

        @media (max-width: 500px) {
            .form-actions {
                flex-wrap: wrap;
                margin: 0;
            }

            .form-actions .etat {
                flex: 1 0 100%;
            }

            .form-actions [type="submit"] {
                flex: 1;
            }
        }

        /* Colonne latérale : participations et partage */
        .totaux {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: .5rem;
            margin: 0 0 1rem;
        }

        .totaux div {
            border-radius: 10px;
            padding: .55rem .4rem;
            text-align: center;
            background: #f0ede4;
            line-height: 1.1;
        }

        .totaux b {
            display: block;
            font-size: 1.5rem;
        }

        .totaux span {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .totaux .ok { background: #e3f3e6; color: #1d6b2f; }
        .totaux .maybe { background: #fdf1d6; color: #8a5a00; }
        .totaux .ko { background: #fbe5e2; color: #8a1f17; }

        .resume-texte {
            display: block;
            margin: 0 0 .9rem;
            color: var(--muted-color);
        }

        .reponses {
            max-height: 42vh;
            overflow-y: auto;
            margin: 0 -.25rem;
            padding: 0 .25rem;
        }

        .reponses h4 {
            margin: .9rem 0 .3rem;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #6b665a;
        }

        .reponses h4:first-child {
            margin-top: 0;
        }

        .reponses ul {
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .reponses li {
            display: flex;
            align-items: baseline;
            gap: .5rem;
            padding: .4rem 0;
            border-bottom: 1px solid #f0ede4;
            font-size: .85rem;
            margin: 0;
        }

        .reponses li b {
            flex: 1;
            min-width: 0;
            overflow-wrap: anywhere;
            font-weight: 600;
        }

        .reponses li .acc {
            flex: none;
            font-size: .75rem;
            color: var(--muted-color);
        }

        .vide-rep {
            margin: 0;
            padding: 1rem;
            text-align: center;
            background: #fbfaf7;
            border-radius: 10px;
            color: var(--muted-color);
            font-size: .88rem;
        }

        .outil-bas {
            margin-top: .9rem;
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
        }

        .outil-bas button {
            padding: .45rem .95rem;
            font-size: .82rem;
        }

        .partage .lien {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
            align-items: center;
            margin: 0 0 .9rem;
        }

        .partage .lien code {
            flex: 1 1 100%;
            min-width: 0;
            display: block;
            white-space: normal;
            word-break: break-all;
            margin: 0;
            border-radius: 10px;
            font-size: .78rem;
            padding: .5rem .7rem;
        }

        .partage .lien button {
            flex: none;
            margin: 0;
            padding: .4rem .9rem;
            font-size: .82rem;
        }

        .partage .legende {
            font-size: .82rem;
            color: var(--muted-color);
            margin: 0 0 .9rem;
            display: block;
        }

        .partage .rapides {
            font-size: .85rem;
            margin: 0;
        }

        .partage figure {
            margin: 1rem 0 0;
            text-align: center;
        }

        .partage figure img {
            border-radius: 10px;
            border: 1px solid var(--bord);
            padding: 6px;
            background: #fff;
        }

        a[target="_blank"]::after {
            content: '⇗';
            margin-left: .4em;
            font-size: .75em;
            vertical-align: middle;
        }

        .resume-actions a[target="_blank"]::after,
        a.pas-fleche::after {
            content: none;
        }

        .astuce p {
            margin: 0;
            font-size: .88rem;
            color: var(--muted-color);
        }

        .astuce ul {
            margin: .6rem 0 0;
            padding-left: 1.1rem;
            font-size: .88rem;
        }
    </style>
</head>

<body>
    <main class="container">
        <header class="entete">
            <img src="img/logo.png" alt="Coworking Metz">
            <div class="titres">
                <h1><a href="admin.php" class="pas-fleche" style="color:inherit;text-decoration:none">Événements</a></h1>
                <p>Administration du Coworking Metz<?php if ($totalEvt) { ?> · <?= count($groupes['avenir']); ?> à venir, <?= count($groupes['passe']); ?> passé<?= count($groupes['passe']) > 1 ? 's' : ''; ?><?php } ?></p>
            </div>
            <div class="actions">
                <a role="button" class="secondary" href="/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour au site</a>
                <a role="button" href="admin.php?new"><i class="fa-solid fa-plus" aria-hidden="true"></i> Créer un événement</a>
            </div>
        </header>
        <div class="admin-grid <?= $modeEdition ? 'mode-edit' : 'mode-liste'; ?>">
            <?php if ($modeEdition) { ?>
                <div class="zone-main">
                    <?php if ($idSel) { ?>
                        <?php $couleurResume = $couleurValide($evenement['couleur'] ?? ''); $imageResume = $evenement['image_url'] ?? ''; $logoResume = !empty($evenement['logo']) ? $evenement['logo'] : 'img/logo.png'; $quandResume = $dateCourte($evenement); ?>
                        <section class="resume" style="--c:<?= $couleurResume; ?>">
                            <div class="resume-vignette">
                                <?php if ($imageResume) { ?><img class="fond" src="<?= htmlspecialchars($imageResume); ?>" alt=""><?php } ?>
                                <img class="pastille" src="<?= htmlspecialchars($logoResume); ?>" alt="">
                            </div>
                            <div>
                                <div class="meta">
                                    <span class="badge st-<?= $statutCourant; ?>"><?= htmlspecialchars($libStatut[$statutCourant]); ?></span>
                                    <?php if ($quandResume) { ?><span><i class="fa-regular fa-calendar" aria-hidden="true"></i><?= htmlspecialchars($quandResume); ?></span><?php } ?>
                                    <?php if (!empty($evenement['lieu'])) { ?><span><i class="fa-solid fa-location-dot" aria-hidden="true"></i><?= htmlspecialchars($evenement['lieu']); ?></span><?php } ?>
                                </div>
                                <h2><?= htmlspecialchars($titre); ?></h2>
                                <div class="cpts" title="<?= htmlspecialchars(participationEvenement($evenement, true)); ?>"><?= $pastilles($evenement); ?></div>
                            </div>
                            <div class="resume-actions">
                                <a role="button" class="secondary" href="<?= urlEvenement($evenement); ?>"><i class="fa-solid fa-eye" aria-hidden="true"></i> Voir la page</a>
                                <button type="button" class="secondary" data-copier="<?= htmlspecialchars($urlPublique); ?>"><i class="fa-solid fa-link" aria-hidden="true"></i> <span>Copier le lien</span></button>
                                <a role="button" class="secondary" href="admin.php?clone=<?= urlencode($evenement['id']); ?>" onclick="return confirm('Cloner cet événement ?');"><i class="fa-solid fa-clone" aria-hidden="true"></i> Cloner</a>
                            </div>
                        </section>
                    <?php } else { ?>
                        <section class="resume nouveau">
                            <h2>Nouvel événement</h2>
                            <p>Renseignez l'essentiel, personnalisez l'apparence, puis enregistrez : le lien à partager et le suivi des réponses apparaîtront ensuite.</p>
                        </section>
                    <?php } ?>

                    <form method="post" enctype="multipart/form-data" class="form-evt">
                        <input type="hidden" name="form[id]" value="<?= htmlspecialchars($evenement['id'] ?? ''); ?>">
                        <?php if ($erreur) { ?><p class="message-erreur" role="alert"><?= htmlspecialchars($erreur); ?></p><?php } ?>

                        <article>
                            <h3 class="carte-titre"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> L'essentiel</h3>
                            <div class="champ nom">
                                <label for="evenement">Nom de l'événement</label>
                                <input type="text" id="evenement" name="form[evenement]" required value="<?= htmlspecialchars($evenement['evenement'] ?? ''); ?>">
                            </div>
                            <div class="quand-bloc">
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
                            </div>
                            <div class="champ">
                                <label for="lieu">Lieu <small class="opt">Facultatif</small></label>
                                <input type="text" id="lieu" name="form[lieu]" value="<?= htmlspecialchars($evenement['lieu'] ?? ''); ?>">
                            </div>
                            <div class="champ">
                                <label for="description">Description <small class="opt">Facultatif</small></label>
                                <textarea id="description" name="form[description]"><?= htmlspecialchars($evenement['description'] ?? ''); ?></textarea>
                            </div>
                        </article>

                        <?php $couleurSaisie = $evenement['couleur'] ?? ''; $couleurPicker = preg_match('/^#[0-9a-f]{6}$/i', $couleurSaisie) ? $couleurSaisie : '#e9b142'; ?>
                        <?php $imageActuelle = $evenement['image_source'] ?? $evenement['image_url'] ?? ''; ?>
                        <?php $logoActuel = !empty($evenement['logo']) ? $evenement['logo'] : 'img/logo.png'; ?>
                        <article class="apparence">
                            <h3 class="carte-titre"><i class="fa-solid fa-palette" aria-hidden="true"></i> Apparence <span class="aide-titre">Image, logo et couleur de la carte</span></h3>
                            <div class="apparence-grille">
                                <div class="apparence-apercu">
                                    <p class="apercu-label"><i class="fa-regular fa-eye" aria-hidden="true"></i> Aperçu <small>carte de l'accueil</small></p>
                                    <div class="apercu" id="apercu" style="--c:<?= htmlspecialchars($couleurPicker); ?>" data-image="<?= htmlspecialchars($imageActuelle); ?>">
                                        <div class="pv-visuel">
                                            <img id="pvImg" alt="" <?= $imageActuelle ? 'src="' . htmlspecialchars($imageActuelle) . '"' : 'class="hidden"'; ?>>
                                            <img id="pvLogo" alt="" src="<?= htmlspecialchars($logoActuel); ?>">
                                        </div>
                                        <div class="pv-corps">
                                            <p class="pv-quand <?= $dateCourte($evenement ?: []) ? '' : 'hidden'; ?>" id="pvQuand"><?= htmlspecialchars($dateCourte($evenement ?: [])); ?></p>
                                            <p class="pv-titre <?= !empty($evenement['evenement']) ? '' : 'vide'; ?>" id="pvTitre"><?= htmlspecialchars(!empty($evenement['evenement']) ? $evenement['evenement'] : "Nom de l'événement"); ?></p>
                                            <p class="pv-lieu <?= !empty($evenement['lieu']) ? '' : 'hidden'; ?>" id="pvLieu"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <span id="pvLieuTxt"><?= htmlspecialchars($evenement['lieu'] ?? ''); ?></span></p>
                                        </div>
                                    </div>
                                </div>
                                <div class="apparence-champs">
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
                                </div>
                            </div>
                        </article>

                        <article>
                            <h3 class="carte-titre"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Options</h3>
                            <div class="champ" style="margin:0">
                                <label class="interrupteur" for="calendrier">
                                    <input type="checkbox" role="switch" name="form[calendrier]" id="calendrier" value="1" <?= ($evenement['calendrier'] ?? '') ? 'checked' : ''; ?>>
                                    <span>Faire figurer dans le calendrier du coworking</span>
                                </label>
                            </div>
                        </article>

                        <div class="form-actions">
                            <span class="etat" id="etat" aria-live="polite"><?= $idSel ? 'Aucune modification' : 'Non enregistré'; ?></span>
                            <a role="button" class="secondary" href="<?= $idSel ? 'admin.php?id=' . urlencode($evenement['id']) : 'admin.php'; ?>">Annuler</a>
                            <button type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <?= $idSel ? 'Enregistrer' : 'Créer l\'événement'; ?></button>
                        </div>
                    </form>
                </div>

                <div class="zone-side">
                    <?php if ($idSel) { ?>
                        <article>
                            <h3 class="carte-titre"><i class="fa-solid fa-users" aria-hidden="true"></i> Participations</h3>
                            <div class="totaux">
                                <div class="ok"><b><?= $totalPersonnes('ok'); ?></b><span>Présents</span></div>
                                <div class="maybe"><b><?= $totalPersonnes('maybe'); ?></b><span>Indécis</span></div>
                                <div class="ko"><b><?= $totalPersonnes('ko'); ?></b><span>Refus</span></div>
                            </div>
                            <small class="resume-texte"><?= participationEvenement($evenement) ?></small>
                            <div class="reponses">
                                <?php if ($participations) {
                                    $titresRep = ['ok' => 'Présents', 'maybe' => 'Indécis', 'ko' => 'Refus'];
                                    $iconesRep = ['ok' => '👍', 'maybe' => '🤔', 'ko' => '🚫'];
                                    foreach ($titresRep as $cleRep => $libRep) {
                                        $lignes = array_filter($participations, function ($p) use ($cleRep) {
                                            return ($p['participe'] ?? '') === $cleRep;
                                        });
                                        if (!$lignes) {
                                            continue;
                                        } ?>
                                        <h4><?= $libRep; ?> (<?= count($lignes); ?>)</h4>
                                        <ul>
                                            <?php foreach ($lignes as $participation) { ?>
                                                <li>
                                                    <span aria-hidden="true"><?= $iconesRep[$cleRep]; ?></span>
                                                    <b><?= strstr($participation['email'], '@') ? htmlspecialchars($participation['email']) : '<i>Anonyme</i>'; ?></b>
                                                    <span class="acc"><?= $participation['nb'] > 1 ? '+ ' . ($participation['nb'] - 1) . ' accompagnateur(s)' : ''; ?></span>
                                                </li>
                                            <?php } ?>
                                        </ul>
                                    <?php }
                                } else { ?>
                                    <p class="vide-rep">Pas de réponses pour l'instant</p>
                                <?php } ?>
                            </div>
                            <?php if ($emailsContact) { ?>
                                <div class="outil-bas">
                                    <button type="button" class="secondary" data-copier="<?= htmlspecialchars(implode(', ', $emailsContact)); ?>" title="Copie les e-mails des présents et des indécis"><i class="fa-regular fa-copy" aria-hidden="true"></i> <span>Copier les e-mails</span></button>
                                </div>
                            <?php } ?>
                        </article>
                        <article class="partage">
                            <h3 class="carte-titre"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i> Partager</h3>
                            <span class="legende">Url à partager pour que les gens indiquent leur participation</span>
                            <div class="lien">
                                <code><?= htmlspecialchars($urlPublique); ?></code>
                                <button type="button" data-copier="<?= htmlspecialchars($urlPublique); ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i> <span>Copier</span></button>
                            </div>
                            <a target="_blank" href="<?= htmlspecialchars($urlPublique); ?>">Voir la page de l'évènement</a>
                            <p class="rapides" style="margin-top:.9rem"><b>Liens rapides :</b>
                                <a href="<?= htmlspecialchars($urlPublique); ?>?p=ok&amp;email={{contact.EMAIL}}">oui</a> |
                                <a href="<?= htmlspecialchars($urlPublique); ?>?p=ko&amp;email={{contact.EMAIL}}">non</a> |
                                <a href="<?= htmlspecialchars($urlPublique); ?>?p=maybe&amp;email={{contact.EMAIL}}">peut-être</a></p>
                            <figure>
                                <img width="150" alt="QR code" src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&amp;data=<?= rawurlencode($urlPublique); ?>">
                            </figure>
                        </article>
                    <?php } else { ?>
                        <article class="astuce">
                            <h3 class="carte-titre"><i class="fa-regular fa-lightbulb" aria-hidden="true"></i> Après l'enregistrement</h3>
                            <p>Vous retrouverez ici, pour cet événement :</p>
                            <ul>
                                <li>le suivi des réponses (présents, indécis, refus) ;</li>
                                <li>le lien à partager, les liens rapides et le QR code ;</li>
                                <li>le bouton pour cloner l'événement.</li>
                            </ul>
                        </article>
                    <?php } ?>
                </div>
            <?php } ?>

            <div class="zone-liste">
                <div class="liste-tete">
                    <h2 class="titre-liste"><?= $modeEdition ? 'Événements' : 'Vos événements'; ?> <span class="compteur" id="compteur" aria-live="polite"></span></h2>
                    <div class="recherche" role="search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" id="recherche" placeholder="Rechercher un événement…" aria-label="Rechercher un événement" autocomplete="off">
                        <button type="button" class="effacer hidden" id="effacer" title="Effacer la recherche" aria-label="Effacer la recherche"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </div>
                </div>
                <div id="cartes">
                    <?php if (!$totalEvt) { ?>
                        <article class="vide-liste">
                            <i class="fa-regular fa-calendar-plus" aria-hidden="true"></i>
                            <p>Aucun événement pour l'instant.</p>
                            <a role="button" href="admin.php?new"><i class="fa-solid fa-plus" aria-hidden="true"></i> Créer le premier événement</a>
                        </article>
                    <?php } ?>
                    <?php foreach ($sections as [$cleSec, $libSec, $iconeSec, $ouverte]) {
                        $liste = $groupes[$cleSec];
                        if (!$liste && $cleSec !== 'avenir') {
                            continue;
                        }
                        if (!$liste && !$totalEvt) {
                            continue;
                        } ?>
                        <details class="groupe" data-groupe="<?= $cleSec; ?>" data-init="<?= $ouverte ? '1' : '0'; ?>" <?= $ouverte ? 'open' : ''; ?>>
                            <summary><span class="t"><i class="fa-solid <?= $iconeSec; ?>" aria-hidden="true"></i> <?= $libSec; ?></span><span class="n"><?= count($liste); ?></span></summary>
                            <?php if (!$liste) { ?>
                                <article class="vide-liste <?= $modeEdition ? 'compact' : ''; ?>">
                                    <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                    <p>Aucun événement à venir.</p>
                                    <?php if (!$modeEdition) { ?><a role="button" href="admin.php?new"><i class="fa-solid fa-plus" aria-hidden="true"></i> Créer un événement</a><?php } ?>
                                </article>
                            <?php } else { ?>
                                <div class="cartes">
                                    <?php foreach ($liste as $e) {
                                        $carte($e);
                                    } ?>
                                </div>
                            <?php } ?>
                        </details>
                    <?php } ?>
                </div>
                <p class="aucun-resultat hidden" id="aucun">Aucun résultat</p>
            </div>
        </div>
    </main>
</body>

</html>
