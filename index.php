<?php
include __DIR__ . '/inc/main.inc.php';

if ($id = $_POST['id'] ?? false) {
    $email = $_POST['email'] ?? false;
    if (!$email) {
        $email = sha1(time());
    }
    $participe = $_POST['participe'] ?? false;
    $nb = isset($_POST['nb']) ? intval($_POST['nb']) + 1 : 1;

    $participation = upsertParticipation($id, ['email' => $email, 'participe' => $participe, 'id_evenement' => $id, 'nb' => $nb]);
    rediriger(urlEvenement($id) . '?email=' . urlencode($email));
}

$id = $_GET['id'] ?? false;
if(!$id) {
    include __DIR__ . '/inc/liste.inc.php';
    exit;
}
$setNb = isset($_GET['set-nb']);
$changer = isset($_GET['changer']);
$email = $_GET['email'] ?? '';


if ($participe = $_GET['p'] ?? false) {
    $participation = upsertParticipation($id, ['email' => $email, 'participe' => $participe, 'id_evenement' => $id]);
    rediriger(urlEvenement($id) . '?email=' . urlencode($email));
}
$evenement = getEvenement($id);

if (!$evenement) {
    http_response_code(404);
    include __DIR__ . '/inc/liste.inc.php';
    exit;
}

$participation = getParticipation($email, $id);

$participe = $changer ? false : ($participation['participe'] ?? false);

$titre = htmlspecialchars($evenement['evenement'] . ' - Participez à cet évenement !');
$description = descriptionEvenement($evenement);
$href = urlEvenement($id) . '?email=' . urlencode($email);

$classes = [];

if ($setNb) {
    $classes[] = 'set-nb';
}

// --- Présentation ---
$couleur = preg_match('/^#[0-9a-f]{6}$/i', $evenement['couleur'] ?? '') ? $evenement['couleur'] : '#e9b142';
$rgb = hexToRgb($couleur);
list($cr, $cg, $cb) = array_map('intval', explode(',', $rgb));
$luminance = (0.299 * $cr + 0.587 * $cg + 0.114 * $cb) / 255;
$surCouleur = $luminance > 0.55 ? '#111' : '#fff';

$moisCourts = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$avecDate = !empty($evenement['withdate']) && !empty($evenement['date']);
$dateObj = $avecDate ? new DateTime($evenement['date']) : null;
$termine = $avecDate && $dateObj->format('Y-m-d') < date('Y-m-d');
$aVenirAujourdhui = $avecDate && $dateObj->format('Y-m-d') === date('Y-m-d');
$logo = !empty($evenement['logo']) ? $evenement['logo'] : './img/logo.png';
$image = $evenement['image_url'] ?? '';
$nbOk = intval($evenement['ok'] ?? 0);
$nbMaybe = intval($evenement['maybe'] ?? 0);
$emailVisible = empty($email) || strstr($email, '@');

// Lien "Ajouter à mon agenda" (Google Agenda, heure locale Europe/Paris)
$lienAgenda = '';
if ($avecDate) {
    $debut = $dateObj->format('Ymd');
    if (!empty($evenement['heure'])) {
        $t = explode(':', $evenement['heure']);
        $h = intval($t[0]);
        $m = intval($t[1] ?? 0);
        $dtDebut = $debut . sprintf('T%02d%02d00', $h, $m);
        $fin = (clone $dateObj)->setTime($h, $m)->modify('+1 hour');
        $dtFin = $fin->format('Ymd\THis');
        $dates = $dtDebut . '/' . $dtFin;
    } else {
        $dates = $debut . '/' . (clone $dateObj)->modify('+1 day')->format('Ymd');
    }
    $lienAgenda = 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE',
        'text' => $evenement['evenement'],
        'dates' => $dates,
        'ctz' => 'Europe/Paris',
        'details' => ($evenement['description'] ?? '') . "\n\n" . urlEvenement($id),
        'location' => $evenement['lieu'] ?? '',
    ]);
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= $titre ?></title>
    <base href="/">
    <script type="text/javascript" defer async src="https://cloudflare.coworking-metz.fr/cf.js"></script>

    <link rel="apple-touch-icon" sizes="180x180" href="https://coworking-metz.fr/favicon/apple-touch-icon.png?v=2">
    <link rel="icon" type="image/png" sizes="32x32" href="https://coworking-metz.fr/favicon/favicon-32x32.png?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="https://coworking-metz.fr/favicon/favicon-16x16.png?v=2">
    <link rel="manifest" href="https://coworking-metz.fr/favicon/site.webmanifest?v=2">
    <link rel="mask-icon" href="https://coworking-metz.fr/favicon/safari-pinned-tab.svg?v=2" color="#f3af10">
    <link rel="shortcut icon" href="https://coworking-metz.fr/favicon/favicon.ico?v=2">
    <meta name="apple-mobile-web-app-title" content="<?= $titre; ?>">
    <meta name="application-name" content="<?= $titre; ?>">
    <meta name="msapplication-TileColor" content="#da532c">
    <meta name="msapplication-config" content="https://coworking-metz.fr/favicon/browserconfig.xml?v=2">

    <meta http-equiv="X-UA-Compatible" content="IE=Edge">
    <meta name="description" content="<?= $description; ?>">
    <meta name="theme-color" content="#f2af10">
    <meta name="title" content="<?= $titre; ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:description" content="<?= $description; ?>">
    <meta name="twitter:image" content="<?= $evenement['image_url']; ?>">

    <meta property="og:description" content="<?= $description; ?>">
    <meta property="og:image" content="<?= $evenement['image_url']; ?>">
    <meta property="og:image:alt" content="<?= $titre; ?>">
    <meta property="og:image:secure_url" content="<?= $evenement['image_url']; ?>">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:url" content="<?= $evenement['image_url']; ?>">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:site_name" content="<?= $titre; ?>">
    <meta property="og:title" content="<?= $titre; ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= htmlspecialchars(urlEvenement($id)); ?>">

    <!-- Pico.css -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@1/css/pico.min.css" />
    <style>
        body {
            --primary: <?= $couleur; ?>;
            --primary-rgb: <?= $rgb; ?>;
            --primary-hover: <?= $couleur; ?>;
            --primary-focus: rgba(<?= $rgb; ?>, .35);
            --primary-inverse: <?= $surCouleur; ?>;
            --c: <?= $couleur; ?>;
            --sur-c: <?= $surCouleur; ?>;
            background: #f6f4ef;
        }

        html { background: #f6f4ef; }
        .page { display: flow-root; max-width: 880px; padding: 0 1rem 3rem; }

        .entete { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin: 1.25rem 0 1.25rem; }
        .entete .marque { display: flex; align-items: center; gap: .75rem; text-decoration: none; color: #222; font-weight: 700; }
        .entete .marque img { width: 44px; height: 44px; }
        .entete .marque span { display: none; }
        @media (min-width: 480px) { .entete .marque span { display: inline; } }
        .retour { white-space: nowrap; }
        .retour { display: inline-flex; align-items: center; gap: .35rem; background: #fff; color: #222; text-decoration: none;
            font-size: .9rem; font-weight: 600; padding: .45rem .95rem; border-radius: 999px; box-shadow: 0 1px 3px rgba(0,0,0,.12); }
        .retour:hover, .retour:focus { background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,.18); }

        .evt { background: #fff; border-radius: 18px; overflow: hidden; border-top: 6px solid var(--c); margin: 0; padding: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,.08), 0 12px 32px rgba(0,0,0,.08); }

        .hero { position: relative; aspect-ratio: 16 / 9; background: var(--c); overflow: hidden; }
        .hero.sans-image { aspect-ratio: 21 / 9; }
        .hero .duotone { position: absolute; inset: 0; margin: 0; padding: 0; }
        .hero .duotone img { width: 100%; height: 100%; object-fit: cover; display: block; filter: grayscale(100%); }
        .hero .duotone::after { content: ""; position: absolute; inset: 0; background: rgba(var(--primary-rgb), .6); mix-blend-mode: screen; pointer-events: none; }
        .hero .logo { position: absolute; right: .9rem; bottom: .9rem; z-index: 2; width: 72px; height: 72px; border-radius: 16px;
            background: #fff; padding: 8px; box-shadow: 0 4px 16px rgba(0,0,0,.25); object-fit: contain; }
        .hero.sans-image .logo { position: static; width: 110px; height: 110px; margin: auto; position: absolute; inset: 0; }
        .hero .date { position: absolute; top: .9rem; left: .9rem; z-index: 2; background: #fff; border-radius: 12px; padding: .35rem .8rem;
            text-align: center; line-height: 1.1; box-shadow: 0 2px 8px rgba(0,0,0,.25); }
        .hero .date b { display: block; font-size: 1.9rem; color: #111; }
        .hero .date span { font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; color: #555; }
        .termine { position: absolute; top: .9rem; right: .9rem; z-index: 2; background: #222; color: #fff; font-weight: 700; font-size: .85rem;
            padding: .35rem .9rem; border-radius: 999px; }

        .corps { padding: 1.4rem 1.25rem 1.6rem; }
        .corps h1 { font-size: 1.9rem; line-height: 1.15; margin: 0 0 1rem; color: #111; }

        .infos { list-style: none; margin: 0 0 1.25rem; padding: 0; display: flex; flex-direction: column; gap: .55rem; }
        .infos li { display: flex; align-items: center; gap: .7rem; margin: 0; padding: 0; list-style: none; color: #222; font-weight: 600; }
        .infos .ico { flex: none; width: 2.2rem; height: 2.2rem; border-radius: 50%; background: rgba(var(--primary-rgb), .25);
            display: inline-flex; align-items: center; justify-content: center; font-size: 1.05rem; }
        .agenda { display: inline-flex; align-items: center; gap: .4rem; font-size: .88rem; font-weight: 600; color: #222; text-decoration: none;
            border: 1.5px solid #ddd; border-radius: 999px; padding: .4rem .95rem; margin-bottom: 1.25rem; background: #fff; }
        .agenda:hover, .agenda:focus { border-color: var(--c); }

        .description { font-size: 1.02rem; line-height: 1.65; color: #333; margin: 0 0 1.5rem; }

        .compteur { display: inline-flex; align-items: center; gap: .6rem; background: #f6f4ef; border-radius: 999px; padding: .35rem 1rem .35rem .4rem;
            font-size: .92rem; font-weight: 600; color: #333; margin: 0 0 1.5rem; }
        .compteur .n { background: var(--c); color: var(--sur-c); min-width: 2.2rem; height: 2.2rem; padding: 0 .5rem; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center; font-size: 1.1rem; font-weight: 800; }

        .participation { background: #faf8f3; border: 1px solid #ece7db; border-radius: 14px; padding: 1.15rem 1.15rem 1.25rem; }
        .participation h2 { font-size: 1.15rem; margin: 0 0 .75rem; color: #111; }
        .statut { margin: 0 0 .9rem; padding: .8rem 1rem; border-radius: 12px; background: #fff; border-left: 5px solid var(--c);
            font-weight: 700; font-size: 1.05rem; color: #111; }
        .statut small { display: block; font-weight: 500; font-size: .88rem; color: #555; margin-top: .25rem; }
        .statut.ko { border-left-color: #999; }
        .participation form { margin: 0; }
        .participation label { color: #222; }
        .participation input[type=email], .participation input[type=number] { background: #fff; border-radius: 10px; margin-bottom: .4rem; }
        .participation small { color: #555; }
        .participation a { color: #8a5d00; font-weight: 600; }
        .participation .aide { font-size: .93rem; color: #444; margin: 0 0 .6rem; }
        .actions { display: flex; flex-direction: column; gap: .6rem; margin-top: .9rem; }
        .actions button { margin: 0; border-radius: 999px; font-weight: 700; }
        .actions .oui { background: var(--c); border-color: var(--c); color: var(--sur-c); }
        .actions .peutetre { background: #fff; color: #222; border: 2px solid var(--c); }
        .actions .non { background: transparent; color: #555; border: 0; text-decoration: underline; font-weight: 600; }
        .modifier { display: inline-block; margin-top: .3rem; padding: .5rem 1.1rem; border: 2px solid var(--c); border-radius: 999px; background: #fff;
            color: #222 !important; text-decoration: none; font-weight: 700; font-size: .92rem; }
        .fin-msg { margin: 0; color: #444; }

        body:not(.set-nb) .if-set-nb { display: none; }
        body.set-nb .if-not-set-nb { display: none; }

        @media (min-width: 640px) {
            .page { padding: 0 1.5rem 3rem; }
            .corps { padding: 2rem 2.25rem 2.25rem; }
            .corps h1 { font-size: 2.4rem; }
            .actions { flex-direction: row; flex-wrap: wrap; align-items: center; }
            .actions button { width: auto; }
            .hero .logo { width: 88px; height: 88px; }
        }

        /* Mobile : colonne unique, ordre conservé via display:contents */
        .corps { display: flex; flex-direction: column; }
        .principal, .lateral { display: contents; }
        .principal h1 { order: 0; }
        .infos { order: 1; }
        .agenda { order: 2; align-self: flex-start; }
        .description { order: 3; }
        .compteur { order: 4; align-self: flex-start; }
        .participation { order: 5; }
        .principal .description { word-wrap: break-word; overflow-wrap: anywhere; }
        .description img, .description iframe, .description video { max-width: 100%; height: auto; }

        @media (min-width: 900px) {
            .page { max-width: 1160px; padding: 0 2rem 4rem; }
            .entete { margin: 1.75rem 0 1.5rem; }
            .hero, .hero.sans-image { aspect-ratio: auto; height: clamp(260px, 30vw, 400px); }
            .hero .logo { width: 104px; height: 104px; right: 1.5rem; bottom: 1.5rem; }
            .hero.sans-image .logo { width: 130px; height: 130px; right: auto; bottom: auto; }
            .hero .date { top: 1.4rem; left: 1.4rem; padding: .5rem 1.1rem; }
            .hero .date b { font-size: 2.3rem; }
            .termine { top: 1.4rem; right: 1.4rem; }
            .corps { display: grid; grid-template-columns: minmax(0, 1fr) 380px; column-gap: 3rem; align-items: start; padding: 2.5rem 2.75rem 3rem; }
            .principal { display: block; min-width: 0; }
            .lateral { display: flex; flex-direction: column; gap: 1.1rem; position: sticky; top: 1.25rem; min-width: 0;
                background: #faf8f3; border: 1px solid #ece7db; border-radius: 16px; padding: 1.4rem; }
            .corps h1 { font-size: 2.5rem; margin-bottom: 1.25rem; }
            .description { font-size: 1.1rem; max-width: 68ch; margin-bottom: 0; }
            .infos { margin: 0; }
            .agenda { margin: 0; align-self: stretch; justify-content: center; }
            .compteur { margin: 0; background: #fff; align-self: stretch; }
            .lateral .participation { background: #fff; padding: 1rem 1.1rem 1.15rem; }
            .actions { flex-direction: column; align-items: stretch; }
            .actions button { width: 100%; }
        }
        @media (min-width: 900px) and (max-width: 1049px) {
            .corps { grid-template-columns: minmax(0, 1fr) 330px; column-gap: 2rem; padding: 2rem 1.75rem 2.5rem; }
            .corps h1 { font-size: 2.4rem; }
        }
        /* Grand écran : exploite la largeur */
        @media (min-width: 1200px) {
            .page { max-width: 1600px; padding: 0 3rem 4rem; }
            .hero, .hero.sans-image { height: clamp(300px, 24vw, 460px); }
            .hero .logo { width: 128px; height: 128px; right: 2rem; bottom: 2rem; }
            .hero.sans-image .logo { width: 150px; height: 150px; }
            .hero .date { top: 2rem; left: 2rem; }
            .hero .date b { font-size: 2.8rem; }
            .hero .date span { font-size: .9rem; }
            .termine { top: 2rem; right: 2rem; font-size: .95rem; }
            .corps { grid-template-columns: minmax(0, 1fr) 460px; column-gap: 4.5rem; padding: 3.25rem 4rem 3.75rem; }
            .corps h1 { font-size: clamp(2.8rem, 3.2vw, 3.6rem); line-height: 1.1; margin-bottom: 1.5rem; }
            .description { font-size: 1.22rem; line-height: 1.7; max-width: 72ch; }
            .lateral { padding: 1.75rem; gap: 1.25rem; }
            .infos li { font-size: 1.08rem; }
        }
        @media (min-width: 1800px) {
            .page { max-width: 1760px; }
            .corps { grid-template-columns: minmax(0, 1fr) 500px; column-gap: 6rem; }
        }
        @media (min-width: 2300px) {
            .page { max-width: 2100px; }
            .hero, .hero.sans-image { height: 520px; }
            .corps { grid-template-columns: minmax(0, 1fr) 560px; column-gap: 8rem; padding: 4rem 5rem 4.5rem; }
            .corps h1 { font-size: 4rem; }
            .description { font-size: 1.4rem; }
            .lateral { font-size: 1.1rem; }
        }
    </style>
</head>

<body class="<?= implode(' ', $classes); ?>">
    <main class="page">
        <header class="entete">
            <a class="marque" href="/"><img src="img/logo.png" alt="" /><span>Coworking Metz</span></a>
            <a class="retour" href="/">&larr; Tous les événements</a>
        </header>

        <article class="evt">
            <div class="hero<?= $image ? '' : ' sans-image'; ?>">
                <?php if ($image) { ?>
                    <div class="duotone"><img src="<?= htmlspecialchars($image); ?>" alt=""></div>
                <?php } ?>
                <?php if ($avecDate) { ?>
                    <div class="date" aria-hidden="true"><b><?= $dateObj->format('j'); ?></b><span><?= $moisCourts[$dateObj->format('n') - 1]; ?></span></div>
                <?php } ?>
                <?php if ($termine) { ?><span class="termine">Événement terminé</span><?php } ?>
                <img class="logo" src="<?= htmlspecialchars($logo); ?>" alt="Logo de l'événement">
            </div>

            <div class="corps">
                <div class="principal">
                <h1><?= htmlspecialchars($evenement['evenement']); ?></h1>

                <?php if (!empty($evenement['description'])) { ?>
                    <div class="description"><?= nl2br($evenement['description']); ?></div>
                <?php } ?>

                </div>
                <div class="lateral">
                <?php if ($avecDate || !empty($evenement['lieu'])) { ?>
                    <ul class="infos">
                        <?php if ($avecDate) { ?>
                            <li><span class="ico" aria-hidden="true">📅</span><span><?= formatDateToFrench($evenement['date']); ?><?= $aVenirAujourdhui ? ' (aujourd\'hui)' : ''; ?></span></li>
                            <?php if (!empty($evenement['heure'])) { ?>
                                <li><span class="ico" aria-hidden="true">🕒</span><span><?= formatTimeToHHMM($evenement['heure']); ?></span></li>
                            <?php } ?>
                        <?php } ?>
                        <?php if (!empty($evenement['lieu'])) { ?>
                            <li><span class="ico" aria-hidden="true">📍</span><span><?= htmlspecialchars($evenement['lieu']); ?></span></li>
                        <?php } ?>
                    </ul>
                <?php } ?>

                <?php if ($lienAgenda && !$termine) { ?>
                    <a class="agenda" href="<?= htmlspecialchars($lienAgenda); ?>" target="_blank" rel="noopener">📆 Ajouter à mon agenda</a>
                <?php } ?>

                <?php if ($avecDate) { ?>
                    <p class="compteur"><span class="n"><?= $nbOk; ?></span><span><?= $nbOk > 1 ? 'participants' : 'participant'; ?><?= $nbMaybe ? ' · ' . $nbMaybe . ' indécis' : ''; ?></span></p>
                <?php } ?>

                <section class="participation" aria-labelledby="titre-participation">
                    <h2 id="titre-participation"><?= $termine ? 'Cet événement est terminé' : 'Votre participation'; ?></h2>
                    <?php if ($termine) { ?>
                        <?php if ($participation && !empty($participation['participe'])) { ?>
                            <p class="statut <?= $participation['participe'] == 'ko' ? 'ko' : ''; ?>"><?= texteParticipation($participation); ?></p>
                        <?php } ?>
                        <p class="fin-msg">Les inscriptions sont closes. Merci à celles et ceux qui sont venus&nbsp;!</p>
                        <p><a class="modifier" href="/">Voir les prochains événements</a></p>
                    <?php } else { ?>
                        <?php if (!$changer) { ?>
                            <p class="statut <?= ($participation['participe'] ?? '') == 'ko' ? 'ko' : ''; ?>"><?= texteParticipation($participation); ?></p>
                        <?php } ?>
                        <form method="post">
                            <input type="hidden" name="id" value="<?= htmlspecialchars($id); ?>">
                            <?php if ($participe) { ?>
                                <?php if ($participe == 'ok' && $participation['nb'] == 1) { ?>
                                    <p class="aide">Vous venez à plusieurs ? <a href="<?= $href; ?>&changer&set-nb">Renseignez le nombre de personnes qui vous accompagnent&hellip;</a></p>
                                <?php } ?>
                                <p class="aide">Changement de programme ?<br>
                                    <a class="modifier" href="<?= $href; ?>&changer">Modifier ma réponse</a>
                                </p>
                            <?php } else { ?>
                                <?php if ($participation) { ?>
                                <?php } else { ?>
                                    <p class="aide"><b>Vous participez&nbsp;?</b></p>
                                <?php } ?>
                                <label>
                                    <?php if ($emailVisible) { ?>Votre adresse email<?php } ?>
                                    <input type="<?= $emailVisible ? 'email' : 'hidden'; ?>" name="email" placeholder="Votre email" autocomplete="email" value="<?= htmlspecialchars($email) ?>" />
                                    <small><a href="#set-nb" class="if-not-set-nb">Je viendrai accompagné&hellip;</a></small>
                                </label>
                                <label class="if-set-nb">
                                    <b>Combien de personnes vous accompagnent ?</b>
                                    <input type="number" min="0" name="nb" value="<?= max(0, intval($participation['nb'] ?? 1) - 1) ?>" />
                                </label>
                                <div class="actions">
                                    <?php if ($participe != 'ok') { ?>
                                        <button type="submit" name="participe" value="ok" class="oui">Je participe</button>
                                    <?php } ?>
                                    <?php if ($participe != 'maybe') { ?>
                                        <button type="submit" name="participe" value="maybe" class="peutetre">Je vais peut-être participer</button>
                                    <?php } ?>
                                    <?php if ($participe != 'ko') { ?>
                                        <button type="submit" name="participe" value="ko" class="non">Je ne participe pas</button>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </form>
                    <?php } ?>
                </section>
                </div>
            </div>
        </article>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var l = document.querySelector('[href="#set-nb"]');
            if (l) l.addEventListener('click', function(e) {
                e.preventDefault();
                document.body.classList.toggle('set-nb');
            });
        });
    </script>
</body>

</html>
