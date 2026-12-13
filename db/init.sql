-- =====================================================================
-- Brick by Brick : schéma PostgreSQL / PostGIS et données de départ
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS postgis;

DROP TABLE IF EXISTS score;
DROP TABLE IF EXISTS objet CASCADE;

-- ---------------------------------------------------------------------
-- Table des objets
-- Une seule table pour les 5 types d'objets : ajouter un objet plus tard
-- = ajouter une ligne, sans changer la structure ni le code.
-- ---------------------------------------------------------------------
CREATE TABLE objet (
    id                 SERIAL PRIMARY KEY,
    nom                VARCHAR(100) NOT NULL,
    type               VARCHAR(20)  NOT NULL
                       CHECK (type IN ('recuperable', 'code', 'bloque_objet', 'bloque_code', 'contact', 'final')),
    geom               geometry(Point, 4326),          -- NULL pour un objet donné directement
    zoom_min           SMALLINT     NOT NULL DEFAULT 12,
    charge_au_depart   BOOLEAN      NOT NULL DEFAULT FALSE,

    -- Icône
    icone_url          VARCHAR(255) NOT NULL DEFAULT 'icones/defaut.png',
    icone_largeur      SMALLINT     NOT NULL DEFAULT 40,
    icone_hauteur      SMALLINT     NOT NULL DEFAULT 40,
    icone_ancre_x      SMALLINT     NOT NULL DEFAULT 20,
    icone_ancre_y      SMALLINT     NOT NULL DEFAULT 40,

    indice             TEXT,                           -- aide pour les objets bloqués
    valeur_code        CHAR(4),                        -- seulement pour le type 'code'

    id_objet_bloquant  INTEGER REFERENCES objet(id),   -- objet requis (bloque_objet)
    id_objet_code      INTEGER REFERENCES objet(id),   -- objet qui affiche le code (bloque_code)
    id_objet_libere    INTEGER REFERENCES objet(id),   -- objet libéré une fois débloqué
    id_objet_donneur   INTEGER REFERENCES objet(id),   -- objet qui donne celui-ci directement

    CONSTRAINT code_4_chiffres CHECK (valeur_code IS NULL OR valeur_code ~ '^[0-9]{4}$')
);

CREATE INDEX objet_geom_idx ON objet USING GIST (geom);

-- ---------------------------------------------------------------------
-- Table des scores
-- ---------------------------------------------------------------------
CREATE TABLE score (
    id               SERIAL PRIMARY KEY,
    pseudo           VARCHAR(50) NOT NULL,
    score            INTEGER     NOT NULL,
    duree_secondes   INTEGER     NOT NULL,
    date_partie      TIMESTAMP   NOT NULL DEFAULT NOW()
);

-- ---------------------------------------------------------------------
-- Données : étape 1, création des objets (sans les liens entre eux)
-- ---------------------------------------------------------------------
INSERT INTO objet (id, nom, type, geom, zoom_min, charge_au_depart, icone_url, indice, valeur_code) VALUES
-- Fadilux : début ET fin de l'histoire (on ne la ramasse jamais)
(1, 'Fadilux (la patronne)', 'final',
    ST_SetSRID(ST_MakePoint(2.2106, 48.8975), 4326), 15, TRUE,  'icones/fadilux.png',
    'Rapporte-moi une preuve pour chacun des trois.', NULL),

-- Donné par Fadilux : pas de position sur la carte
(2, 'Couteau', 'recuperable',
    NULL, 12, FALSE, 'icones/couteau.png', NULL, NULL),

-- Momo, le contact (Barbès) : apparaît après le briefing
(11, 'Momo le guetteur', 'contact',
    ST_SetSRID(ST_MakePoint(2.3498, 48.8838), 4326), 16, FALSE, 'icones/guetteur.png',
    'Momo, mon guetteur, traîne à Barbès, sous le métro aérien.', NULL),

-- À aller chercher (Moulin Rouge) : apparaît quand Momo a parlé
(3, 'Drogue (3 kg)', 'recuperable',
    ST_SetSRID(ST_MakePoint(2.3322, 48.8841), 4326), 17, FALSE, 'icones/drogue.png',
    'Momo : « Descends vers Pigalle. La came dort là où un moulin rouge tourne sans jamais moudre. »', NULL),

-- Objet code : Le Capitaine (Barberousse, proche des Halles)
(4, 'Le Capitaine', 'code',
    ST_SetSRID(ST_MakePoint(2.3471, 48.8612), 4326), 15, TRUE,  'icones/capitaine.png', NULL, '2409'),

-- Cibles
(5, 'Cible 1 : l''indic', 'bloque_objet',
    ST_SetSRID(ST_MakePoint(2.3629, 48.8641), 4326), 15, TRUE,  'icones/indic.png',
    'Il traîne au Carreau du Temple, dans le Haut Marais. Il ne parlera qu''à quelqu''un qui a de la marchandise.', NULL),
(6, 'Cible 2 : le fils du boss', 'bloque_code',
    ST_SetSRID(ST_MakePoint(2.3045, 48.8715), 4326), 15, TRUE,  'icones/fils_du_boss.png',
    'Il flambe en boîte près des Champs-Élysées, côté George V. Le videur ne laisse entrer que ceux qui connaissent le code.', NULL),
(7, 'Cible 3 : le comptable', 'bloque_objet',
    ST_SetSRID(ST_MakePoint(2.2403, 48.8903), 4326), 15, TRUE,  'icones/comptable.png',
    'Il travaille dans les tours, sur le parvis de La Défense. Trop honnête pour se laisser convaincre : il te faut de quoi le faire taire.', NULL),

-- Preuves : apparaissent près de chaque cible une fois celle-ci débloquée
(8,  'La casquette de l''indic', 'recuperable',
    ST_SetSRID(ST_MakePoint(2.3633, 48.8643), 4326), 17, FALSE, 'icones/casquette.png', NULL, NULL),
(9,  'La dent en or du fils du boss', 'recuperable',
    ST_SetSRID(ST_MakePoint(2.3049, 48.8717), 4326), 17, FALSE, 'icones/dent.png', NULL, NULL),
(10, 'La chevalière du comptable', 'recuperable',
    ST_SetSRID(ST_MakePoint(2.2407, 48.8905), 4326), 17, FALSE, 'icones/bague.png', NULL, NULL);

-- ---------------------------------------------------------------------
-- Étape 2 : liens entre les objets
-- ---------------------------------------------------------------------
-- Fadilux donne le couteau et fait apparaître la drogue
UPDATE objet SET id_objet_donneur = 1 WHERE id = 2;
UPDATE objet SET id_objet_libere = 11 WHERE id = 1;
UPDATE objet SET id_objet_libere = 3 WHERE id = 11;

-- Cible 1 : bloquée par la drogue, libère la preuve 1
UPDATE objet SET id_objet_bloquant = 3, id_objet_libere = 8 WHERE id = 5;

-- Cible 2 : bloquée par le code affiché par le Capitaine, libère la preuve 2
UPDATE objet SET id_objet_code = 4, id_objet_libere = 9 WHERE id = 6;

-- Cible 3 : bloquée par le couteau, libère la preuve 3
UPDATE objet SET id_objet_bloquant = 2, id_objet_libere = 10 WHERE id = 7;

-- Contrainte ajoutée une fois les liens créés : un objet sans position
-- doit obligatoirement être donné par un autre objet
ALTER TABLE objet
    ADD CONSTRAINT geom_ou_donneur CHECK (geom IS NOT NULL OR id_objet_donneur IS NOT NULL);

-- La séquence repart après les identifiants insérés à la main
SELECT setval('objet_id_seq', (SELECT MAX(id) FROM objet));

-- ---------------------------------------------------------------------
-- Vérifications (facultatif)
-- ---------------------------------------------------------------------
-- SELECT id, nom, type, ST_X(geom) AS lon, ST_Y(geom) AS lat, charge_au_depart FROM objet ORDER BY id;
-- SELECT id, nom FROM objet WHERE charge_au_depart = TRUE;   -- objets du début de partie