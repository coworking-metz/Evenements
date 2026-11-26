<?php
// Page d'accueil : liste des événements à venir
$evenements = getEvenementsAVenir();
$passes = getEvenementsPasses();
$mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Événements à venir - Coworking Metz</title>
    <meta name="description" content="Les prochains événements du Coworking Metz" />
    <link rel="icon" type="image/png" sizes="32x32" href="https://coworking-metz.fr/favicon/favicon-32x32.png?v=2">
    <link rel="shortcut icon" href="https://coworking-metz.fr/favicon/favicon.ico?v=2">
    <meta name="theme-color" content="#f2af10">
    <base href="/">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@1/css/pico.min.css" />
    <style>
        :root {
            --primary: #e9b142;
            --primary-rgb: 233, 177, 66;
        }

        html {
            background: #f6f4ef;
        }

        body {
            background: #f6f4ef;
        }

        .entete {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            margin: 2.5rem 0 2rem;
        }




        .burger {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 10;
            margin: 0;
        }

        .burger summary {
            list-style: none;
            width: 2.75rem;
            height: 2.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            margin: 0;
            font-size: 1.4rem;
            line-height: 1;
            color: #333;
            background: #fff;
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .12), 0 4px 12px rgba(0, 0, 0, .08);
        }

        .burger summary::-webkit-details-marker,
        .burger summary::marker {
            display: none;
            content: "";
        }

        .burger summary::after {
            display: none;
        }

        .burger nav {
            position: absolute;
            top: 3.4rem;
            right: 0;
            min-width: 12rem;
            background: #fff;
            border-radius: 12px;
            padding: .4rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .1), 0 12px 28px rgba(0, 0, 0, .14);
        }

        .burger nav a {
            display: block;
            padding: .6rem .9rem;
            border-radius: 8px;
            color: #222;
            text-decoration: none;
            font-size: .95rem;
        }

        .burger nav a:hover {
            background: #f6f4ef;
        }

        .entete img {
            width: 72px;
            height: 72px;
            flex: none;
        }

        .entete h1 {
            margin: 0;
            font-size: 2rem;
            line-height: 1.15;
        }

        .entete p {
            margin: .25rem 0 0;
            color: var(--muted-color);
        }

        .cartes {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            padding-bottom: 3rem;
        }

        a.carte {
            --c: #e9b142;
            display: flex;
            flex-direction: column;
            background: #fff;
            border-radius: 14px;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .08), 0 8px 24px rgba(0, 0, 0, .06);
            border-top: 5px solid var(--c);
            transition: transform .15s ease, box-shadow .15s ease;
        }

        a.carte:hover,
        a.carte:focus {
            transform: translateY(-3px);
            box-shadow: 0 2px 6px rgba(0, 0, 0, .1), 0 14px 32px rgba(0, 0, 0, .12);
        }

        .carte .visuel {
            position: relative;
            aspect-ratio: 16 / 9;
            background: var(--c);
            overflow: hidden;
        }

        .carte .visuel img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .carte .date {
            position: absolute;
            top: .75rem;
            left: .75rem;
            background: #fff;
            border-radius: 10px;
            padding: .3rem .7rem;
            text-align: center;
            line-height: 1.1;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .2);
        }

        .carte .date b {
            display: block;
            font-size: 1.6rem;
            color: #111;
        }

        .carte .date span {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #666;
        }

        .carte .corps {
            padding: 1.1rem 1.25rem 1.25rem;
            display: flex;
            flex-direction: column;
            gap: .4rem;
            flex: 1;
        }

        .carte h2 {
            font-size: 1.25rem;
            margin: 0;
            color: #111;
        }

        .carte .quand {
            font-weight: 600;
            font-size: .9rem;
            margin: 0;
            color: #333;
        }

        .carte .desc {
            font-size: .85rem;
            color: #666;
            margin: 0;
        }

        .carte .pied {
            margin-top: auto;
            padding-top: .6rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: .8rem;
            color: #777;
        }

        .carte .cta {
            font-weight: 700;
            color: #111;
            background: var(--c);
            border-radius: 999px;
            padding: .25rem .8rem;
        }


        h2.titre-passes {
            font-size: 1.3rem;
            margin: 1rem 0 1.25rem;
            color: #555;
        }

        .cartes-passes {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 1rem;
            padding-bottom: 3rem;
        }

        a.mini {
            --c: #e9b142;
            display: flex;
            gap: .75rem;
            align-items: center;
            background: #fff;
            border-radius: 10px;
            border-left: 4px solid var(--c);
            padding: .6rem .8rem;
            text-decoration: none;
            color: #555;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .06);
            opacity: .85;
            transition: opacity .15s ease;
        }

        a.mini:hover {
            opacity: 1;
        }

        .mini .jour {
            flex: none;
            text-align: center;
            line-height: 1.1;
            min-width: 2.4rem;
        }

        .mini .jour b {
            display: block;
            font-size: 1.15rem;
            color: #333;
        }

        .mini .jour span {
            font-size: .65rem;
            text-transform: uppercase;
            color: #888;
        }

        .mini .titre {
            font-size: .85rem;
            font-weight: 600;
            line-height: 1.25;
            color: #333;
        }

        .mini small {
            display: block;
            color: #888;
            font-size: .7rem;
        }

        .vide {
            text-align: center;
            padding: 3rem 1rem;
            color: #777;
        }
    </style>
</head>

<body>
    <details class="burger">
        <summary aria-label="Menu">☰</summary>
        <nav>
            <a href="admin.php">⚙ Administration</a>
        </nav>
    </details>
    <main class="container">
        <header class="entete">
            <img src="img/logo.png" alt="Coworking Metz">
            <div>
                <h1>Événements à venir</h1>
                <p>Rejoignez-nous au Coworking Metz</p>
            </div>
        </header>
        <?php if (!$evenements) { ?>
            <p class="vide">Aucun événement à venir pour le moment. Revenez bientôt&nbsp;!</p>
        <?php } ?>
        <div class="cartes">
            <?php foreach ($evenements as $e) {
                $e = prepareEvenement($e);
                $d = new DateTime($e['date']);
                $couleur = preg_match('/^#[0-9a-f]{6}$/i', $e['couleur'] ?? '') ? $e['couleur'] : '#e9b142';
            ?>
                <a class="carte" href="<?= htmlspecialchars(urlEvenement($e)); ?>" style="--c:<?= $couleur; ?>">
                    <div class="visuel">
                        <?php if (!empty($e['image_url'])) { ?><img src="<?= htmlspecialchars($e['image_url']); ?>" alt="" loading="lazy"><?php } ?>
                        <div class="date"><b><?= $d->format('j'); ?></b><span><?= $mois[$d->format('n') - 1]; ?></span></div>
                    </div>
                    <div class="corps">
                        <h2><?= htmlspecialchars($e['evenement']); ?></h2>
                        <p class="quand"><?= $jours[$d->format('w')]; ?><?= !empty($e['heure']) ? ' à ' . formatTimeToHHMM($e['heure']) : ''; ?><?= !empty($e['lieu']) ? ' · ' . htmlspecialchars($e['lieu']) : ''; ?></p>
                        <?php if (!empty($e['description'])) { ?><p class="desc"><?= htmlspecialchars(mb_strimwidth($e['description'], 0, 140, '…')); ?></p><?php } ?>
                        <div class="pied">
                            <span><?= participationEvenement($e); ?></span>
                            <span class="cta">Participer →</span>
                        </div>
                    </div>
                </a>
            <?php } ?>
        </div>
        <?php if ($passes) { ?>
            <h2 class="titre-passes">Événements passés</h2>
            <div class="cartes-passes">
                <?php foreach ($passes as $e) {
                    $d = new DateTime($e['date']);
                    $couleur = preg_match('/^#[0-9a-f]{6}$/i', $e['couleur'] ?? '') ? $e['couleur'] : '#e9b142';
                ?>
                    <a class="mini" href="<?= htmlspecialchars(urlEvenement($e)); ?>" style="--c:<?= $couleur; ?>">
                        <div class="jour"><b><?= $d->format('j'); ?></b><span><?= $mois[$d->format('n') - 1]; ?> <?= $d->format('y'); ?></span></div>
                        <div class="titre"><?= htmlspecialchars($e['evenement']); ?><small><?= participationEvenement($e); ?></small></div>
                    </a>
                <?php } ?>
            </div>
        <?php } ?>
    </main>
    <script>
        // Referme le menu au clic en dehors ou sur Échap
        (function() {
            var m = document.querySelector('.burger');
            document.addEventListener('click', function(e) {
                if (m.open && !m.contains(e.target)) m.open = false;
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') m.open = false;
            });
        })();
    </script>
</body>

</html>
