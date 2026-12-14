<?php

declare(strict_types=1);

require_once 'flight/Flight.php';

// ===================================================================
// Connexion à PostgreSQL
// Valeurs par défaut = celles du starter kit (réseau Docker : hôte "db").
// Elles peuvent être surchargées par des variables d'environnement.
// ===================================================================
function db()
{
    static $link = null;
    if ($link === null) {
        $host = getenv('DB_HOST') ?: 'db';
        $port = getenv('DB_PORT') ?: '5432';
        $name = getenv('DB_NAME') ?: 'mydb';
        $user = getenv('DB_USER') ?: 'postgres';
        $pass = getenv('DB_PASSWORD') ?: 'postgres';

        $link = pg_connect("host=$host port=$port dbname=$name user=$user password=$pass");
        if ($link === false) {
            Flight::halt(500, 'Connexion a la base impossible');
        }
    }
    return $link;
}

// ===================================================================
// Réponse JSON (UTF-8, accents non échappés)
// ===================================================================
function repondre($donnees, int $statut = 200): void
{
    Flight::json($donnees, $statut, true, 'utf-8', JSON_UNESCAPED_UNICODE);
}

// ===================================================================
// Requête de base : un objet + le nom de l'objet bloquant / code.
// Les jointures sur la même table utilisent des alias, et les noms de
// colonnes identiques ("nom") sont renommés pour éviter les collisions.
// ===================================================================
const SQL_OBJET = "
    SELECT o.id, o.nom, o.type,
           ST_Y(o.geom) AS latitude,
           ST_X(o.geom) AS longitude,
           o.zoom_min, o.charge_au_depart,
           o.icone_url, o.icone_largeur, o.icone_hauteur,
           o.icone_ancre_x, o.icone_ancre_y,
           o.indice, o.valeur_code,
           o.id_objet_bloquant, ob.nom AS nom_objet_bloquant,
           o.id_objet_code,     oc.nom AS nom_objet_code,
           o.id_objet_libere, o.id_objet_donneur
    FROM objet o
    LEFT JOIN objet ob ON ob.id = o.id_objet_bloquant
    LEFT JOIN objet oc ON oc.id = o.id_objet_code
";

// Exécute la requête de base avec une clause WHERE paramétrée.
// pg_query_params évite les injections SQL.
function requeteObjets(string $where, array $params = []): array
{
    $resultat = pg_query_params(db(), SQL_OBJET . ' ' . $where . ' ORDER BY o.id', $params);
    if ($resultat === false) {
        Flight::halt(500, 'Erreur SQL');
    }
    return pg_fetch_all($resultat) ?: [];
}

// ===================================================================
// Transforme une ligne SQL (tout est texte avec pg_*) en JSON typé :
// entiers, nombres décimaux et booléens ne sont PAS des chaînes.
// Le code secret n'est renvoyé que pour l'objet de type "code".
// ===================================================================
function transformerObjet(array $ligne, bool $avecCode = false): array
{
    $objet = [
        'id'               => (int) $ligne['id'],
        'nom'              => $ligne['nom'],
        'type'             => $ligne['type'],
        'latitude'         => $ligne['latitude'] !== null ? (float) $ligne['latitude'] : null,
        'longitude'        => $ligne['longitude'] !== null ? (float) $ligne['longitude'] : null,
        'zoom_min'         => (int) $ligne['zoom_min'],
        'charge_au_depart' => $ligne['charge_au_depart'] === 't',
        'icone'            => [
            'url'     => $ligne['icone_url'],
            'largeur' => (int) $ligne['icone_largeur'],
            'hauteur' => (int) $ligne['icone_hauteur'],
            'ancre_x' => (int) $ligne['icone_ancre_x'],
            'ancre_y' => (int) $ligne['icone_ancre_y'],
        ],
        'indice'           => $ligne['indice'],
        'objet_bloquant'   => $ligne['id_objet_bloquant'] !== null
            ? ['id' => (int) $ligne['id_objet_bloquant'], 'nom' => $ligne['nom_objet_bloquant']]
            : null,
        'objet_code'       => $ligne['id_objet_code'] !== null
            ? ['id' => (int) $ligne['id_objet_code'], 'nom' => $ligne['nom_objet_code']]
            : null,
        'id_objet_libere'  => $ligne['id_objet_libere'] !== null ? (int) $ligne['id_objet_libere'] : null,
        'id_objet_donneur' => $ligne['id_objet_donneur'] !== null ? (int) $ligne['id_objet_donneur'] : null,
    ];

    if ($avecCode && $ligne['type'] === 'code') {
        $objet['code'] = $ligne['valeur_code'];
    }
    return $objet;
}

// Envoie le détail d'un objet, avec les objets qu'il donne directement
// (ex. : Fadilux donne le couteau et la drogue).
function envoyerObjet(int $id): void
{
    $lignes = requeteObjets('WHERE o.id = $1', [$id]);
    if (!$lignes) {
        repondre(['erreur' => "Objet $id introuvable"], 404);
        return;
    }

    $objet = transformerObjet($lignes[0], true);
    $donnes = requeteObjets('WHERE o.id_objet_donneur = $1', [$id]);
    $objet['objets_donnes'] = array_map(fn($l) => transformerObjet($l), $donnes);

    repondre($objet);
}

// ===================================================================
// ROUTES
// ===================================================================

// Le temps est mesuré côté serveur : le joueur ne peut pas l'inventer.
// POST /api/partie  -> démarre le chrono
Flight::route('POST /api/partie', function () {
    session_start();
    $_SESSION['debut'] = time();
    repondre(['ok' => true]);
});

// POST /api/scores  {"pseudo": "..."} -> arrête le chrono et enregistre
// Score = 10000 - durée en secondes (plus on est rapide, mieux c'est)
Flight::route('POST /api/scores', function () {
    session_start();
    $pseudo = mb_substr(trim((string) (Flight::request()->data->pseudo ?? '')), 0, 50);

    if ($pseudo === '' || !isset($_SESSION['debut'])) {
        repondre(['erreur' => 'Pseudo vide ou partie non commencée'], 400);
        return;
    }

    $duree = time() - $_SESSION['debut'];
    $score = max(0, 10000 - $duree);
    $ok = pg_query_params(
        db(),
        'INSERT INTO score (pseudo, score, duree_secondes) VALUES ($1, $2, $3)',
        [$pseudo, $score, $duree]
    );
    if ($ok === false) {
        Flight::halt(500, 'Erreur SQL');
    }
    unset($_SESSION['debut']);
    repondre(['score' => $score, 'duree' => $duree]);
});

// GET /api/scores   -> Hall of fame (10 meilleurs)
Flight::route('GET /api/scores', function () {
    $r = pg_query(db(), 'SELECT id, pseudo, score, duree_secondes FROM score
                         ORDER BY duree_secondes, date_partie LIMIT 10');
    if ($r === false) {
        Flight::halt(500, 'Erreur SQL');
    }
    repondre(array_map(fn($l) => [
        'id'     => (int) $l['id'],
        'pseudo' => $l['pseudo'],
        'score'  => (int) $l['score'],
        'duree'  => (int) $l['duree_secondes'],
    ], pg_fetch_all($r) ?: []));
});

// Page d'accueil
Flight::route('/', function () {
    Flight::render('accueil');
});

// GET /api/objets          -> objets de départ (visibles au lancement)
// GET /api/objets?id=N     -> détail de l'objet N
Flight::route('GET /api/objets', function () {
    $id = Flight::request()->query->id;

    if ($id !== null && $id !== '') {
        if (!ctype_digit((string) $id)) {
            repondre(['erreur' => 'Identifiant invalide'], 400);
            return;
        }
        envoyerObjet((int) $id);
        return;
    }

    // Seuls les objets chargés au départ ET placés sur la carte
    $lignes = requeteObjets('WHERE o.charge_au_depart = TRUE AND o.geom IS NOT NULL');
    repondre(array_map(fn($l) => transformerObjet($l), $lignes));
});

// GET /api/objets/N        -> détail de l'objet N
Flight::route('GET /api/objets/@id:[0-9]+', function ($id) {
    envoyerObjet((int) $id);
});

// POST /api/objets/N/code  -> vérifie le code saisi pour débloquer l'objet N
// Corps JSON : {"code": "2409"}
// La vérification se fait côté serveur : le code n'est jamais exposé
// dans les données d'un objet bloqué.
Flight::route('POST /api/objets/@id:[0-9]+/code', function ($id) {
    $code = (string) (Flight::request()->data->code ?? '');

    if (!preg_match('/^[0-9]{4}$/', $code)) {
        repondre(['erreur' => 'Le code doit contenir 4 chiffres'], 400);
        return;
    }

    $resultat = pg_query_params(
        db(),
        "SELECT o.id_objet_libere, oc.valeur_code
         FROM objet o
         JOIN objet oc ON oc.id = o.id_objet_code
         WHERE o.id = $1 AND o.type = 'bloque_code'",
        [(int) $id]
    );
    $ligne = $resultat ? pg_fetch_assoc($resultat) : false;

    if (!$ligne) {
        repondre(['erreur' => "Objet $id introuvable ou non bloqué par un code"], 404);
        return;
    }

    if (hash_equals((string) $ligne['valeur_code'], $code)) {
        repondre([
            'valide'          => true,
            'id_objet_libere' => $ligne['id_objet_libere'] !== null ? (int) $ligne['id_objet_libere'] : null,
        ]);
    } else {
        repondre(['valide' => false]);
    }
});

Flight::start();