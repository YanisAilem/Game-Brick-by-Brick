# Brick by Brick

Escape game géographique sur carte web, réalisé par **Mamadou Cissé** et **Yanis Ailem** dans le cadre du TP « Escape game géographique ».

![Capture de l'application](docs/capture.png)

---

## 1. Présentation du projet

### Scénario
Le joueur incarne un jeune dealer de Noisy-le-Grand. Il rejoint Nanterre, où sa patronne, **Fadilux**, lui confie la mission du jour : faire taire trois individus cachés à des endroits précis de Paris (un indic, le fils du boss du quartier d'à côté et un comptable trop honnête). Fadilux lui donne un couteau et lui indique son guetteur, **Momo**, qui traîne à Barbès. Le joueur suit les indices, trouve de quoi débloquer chaque cible, récupère une **preuve** pour chacune, puis les rapporte à Fadilux. La partie est alors chronométrée et le score enregistré.

### Fonctionnalités
- Carte interactive (Leaflet) avec marqueurs dont la visibilité dépend du niveau de zoom
- Inventaire des objets récupérés, avec sélection d'un objet pour débloquer un autre objet
- Panneau de mission (indices des cibles, indice du contact, avancement des preuves) et carnet des codes découverts
- Types d'objets : récupérable, code, bloqué par un objet, bloqué par un code (+ deux types d'histoire : contact et final, voir 3.1)
- Carte de chaleur (WMS GeoServer) activable par case à cocher pour « tricher »
- Chronomètre mesuré côté serveur, score enregistré en base et « Hall of fame » (top 10)

### Technologies
| Couche | Technologie |
|---|---|
| Base de données | PostgreSQL + PostGIS |
| API | PHP, framework FlightPHP (connexion via les fonctions `pg_*`) |
| Interface | Vue.js (build navigateur, sans étape de compilation) + Leaflet |
| Serveur cartographique | GeoServer (WMS, style HeatMap) |
| Déploiement | Docker Compose (basé sur `webaz-docker-starter-kit`) |

---

## 2. Installation et déploiement

### Prérequis
- Docker et Docker Compose
- Git

### Étapes
```bash
git clone https://github.com/YanisAilem/Game-Brick-by-Brick.git
cd Game-Brick-by-Brick
docker compose up -d
```

1. Au **premier démarrage**, PostgreSQL exécute automatiquement `db/init.sql` (dossier `/docker-entrypoint-initdb.d`), ce qui crée les tables et insère les données.
2. Pour **réinitialiser la base** (par exemple après une modification de `init.sql`) :
   ```bash
   docker compose exec db psql -U postgres -d mydb -f /docker-entrypoint-initdb.d/init.sql
   ```
   Ce script supprime puis recrée les tables `objet` et `score` (les scores enregistrés sont donc effacés).
3. Les workspaces GeoServer (couche et style) sont versionnés dans `geoserver/workspaces/` et utilisés tels quels par le conteneur GeoServer.
4. Ouvrir l'application : **http://localhost:1234**. Autres services : GeoServer sur `http://localhost:8080/geoserver` (appelé par le navigateur pour la carte de chaleur) et pgAdmin sur `http://localhost:5050`. Le conteneur `gdal` (outil du starter kit) s'arrête seul après son démarrage, c'est normal.

Paramètres de connexion de l'API à la base (valeurs par défaut du starter kit, surchargeables par variables d'environnement `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`) : hôte `db`, port `5432`, base `mydb`, utilisateur `postgres`.

### Contenu du dépôt
| Dossier / fichier | Rôle |
|---|---|
| `apache-php/Dockerfile` | Image Apache + PHP |
| `apache-php/src/index.php` | API FlightPHP (routes) |
| `apache-php/src/flight/` | Framework FlightPHP |
| `apache-php/src/views/accueil.php` | Page d'accueil / application |
| `apache-php/src/js/jeu.js` | Application Vue.js et carte Leaflet |
| `apache-php/src/css/jeu.css` | Styles |
| `apache-php/src/icones/` | Icônes des objets |
| `db/init.sql` | Export SQL : structure et données |
| `geoserver/workspaces/` | Workspace GeoServer `Brick_by_Brick` (datastore `bdd_jeu`, couche `objet`, style `heatmap`) |
| `docker-compose.yml` | Orchestration des conteneurs |

---

## 3. Choix techniques et justifications

### 3.1 Base de données

**Tables** : `objet` et `score`.

**Une seule table `objet` pour tous les types.** Les objets partagent presque tous les mêmes champs (nom, position, zoom minimum, icône, indice). Une colonne `type` (contrainte `CHECK`) distingue leur comportement : `recuperable`, `code`, `bloque_objet`, `bloque_code`, plus `contact` (Momo) et `final` (Fadilux), qui servent l'histoire. Ajouter un objet revient à ajouter une ligne, sans modifier la structure de la base ni le code : c'est l'objectif demandé dans le TP. Une table par type aurait multiplié les jointures et obligé à modifier l'API à chaque nouveau type.

**Colonnes principales**

| Colonne | Rôle |
|---|---|
| `nom`, `type` | Nom et type de l'objet |
| `geom` | Position, `geometry(Point, 4326)`. `NULL` pour un objet donné directement (le couteau) |
| `zoom_min` | Niveau de zoom minimal d'affichage |
| `charge_au_depart` | Objet chargé dès le début du jeu |
| `icone_url`, `icone_largeur`, `icone_hauteur`, `icone_ancre_x`, `icone_ancre_y` | Icône : image, taille, ancre |
| `indice` | Aide pour les objets bloqués |
| `valeur_code` | Code à 4 chiffres, renseigné seulement pour le type `code` |

**Liens entre objets** : quatre clés étrangères auto-référentes vers `objet(id)`.

| Colonne | Signification |
|---|---|
| `id_objet_bloquant` | Objet à avoir en inventaire pour débloquer (type `bloque_objet`) |
| `id_objet_code` | Objet qui affiche le code à saisir (type `bloque_code`) |
| `id_objet_libere` | Objet qui apparaît une fois celui-ci débloqué |
| `id_objet_donneur` | Objet qui donne directement celui-ci (sans position sur la carte) |

**Géométrie** : type `Point` en **SRID 4326** (WGS 84, latitude/longitude). C'est le système de coordonnées natif de Leaflet et d'OpenStreetMap, donc aucune reprojection n'est nécessaire côté client. Un index `GIST` est créé sur `geom`.

**Contraintes d'intégrité** : le code est forcément composé de 4 chiffres (`code_4_chiffres`), et un objet sans position doit avoir un donneur (`geom_ou_donneur`), sinon il serait inaccessible.

**Table `score`** : `pseudo`, `score`, `duree_secondes`, `date_partie` (par défaut la date du jour).

### 3.2 API (FlightPHP)

| Route | Description |
|---|---|
| `GET /api/objets` | Objets de départ du jeu (`charge_au_depart = TRUE` et placés sur la carte) |
| `GET /api/objets?id=N` ou `GET /api/objets/N` | Détail de l'objet N (avec les objets qu'il donne directement) |
| `POST /api/objets/N/code` | Vérifie le code saisi pour l'objet N, corps `{"code": "2409"}` |
| `POST /api/partie` | Démarre le chronomètre (côté serveur) |
| `POST /api/scores` | Arrête le chrono et enregistre le score, corps `{"pseudo": "..."}` |
| `GET /api/scores` | Hall of fame (10 meilleurs) |

**Format de la géométrie.** La géométrie est renvoyée sous forme de deux champs numériques `latitude` et `longitude`, extraits avec `ST_Y` et `ST_X`. Leaflet attend une paire `[lat, lon]` pour créer un marqueur : ce format évite de décoder un GeoJSON (où l'ordre est `[lon, lat]`, source classique d'erreurs) pour de simples points.

**Encodage des nombres.** Les fonctions `pg_*` de PHP renvoient tout sous forme de texte. La fonction `transformerObjet` convertit donc explicitement les identifiants et tailles d'icône en `int`, les coordonnées en `float` et `charge_au_depart` en booléen, pour que le JSON contienne de vrais nombres et non des chaînes. Les réponses sont en UTF-8 sans échappement des accents.

**Jointures et noms de champs identiques.** La requête de base joint la table `objet` **avec elle-même** deux fois (alias `ob` pour l'objet bloquant, `oc` pour l'objet code). La colonne `nom` existant dans chaque table jointe, elle est renommée (`nom_objet_bloquant`, `nom_objet_code`) pour éviter toute collision. Le JSON regroupe ensuite ces informations dans des sous-objets (`icone`, `objet_bloquant`, `objet_code`).

**Vérification du code côté serveur.** Le code est vérifié par l'API (`POST /api/objets/N/code`) et n'est jamais présent dans les données d'un objet bloqué : il n'est renvoyé que pour l'objet de type `code`. Un contrôle fait côté navigateur pourrait être lu et contourné depuis le code JavaScript. La comparaison utilise `hash_equals`, et les requêtes SQL sont paramétrées (`pg_query_params`) pour éviter les injections.

**Chronomètre côté serveur.** Le début de partie est stocké dans la session PHP (`POST /api/partie`) et la durée est calculée à l'enregistrement du score : le joueur ne peut pas envoyer de temps inventé.

### 3.3 Librairie cartographique : Leaflet

Nous avons choisi **Leaflet** plutôt qu'OpenLayers :
- elle est légère et simple à prendre en main, avec une API directe pour nos besoins (marqueurs avec icônes personnalisées, événements `click` et `zoomend`, couche WMS via `L.tileLayer.wms`) ;
- le projet n'a besoin ni de projections complexes, ni de rendu vectoriel avancé, ce qui est le point fort d'OpenLayers ;
- elle utilise directement les coordonnées WGS 84 de notre base.

Fond de carte : OpenStreetMap, rendu sombre par une classe CSS (`fond-sombre`).

### 3.4 Interface Vue.js
- Vue est chargé depuis le navigateur (pas d'étape de compilation) et l'application est montée sur `#app`.
- La carte est créée dans le hook **`mounted`**, à l'intérieur de l'application Vue, puis les objets de départ sont chargés avec `fetch`.
- Les objets Leaflet (carte, marqueurs) et les données d'API sont gardés **en dehors** des données réactives de Vue, pour qu'il ne les observe pas inutilement.
- Le briefing de Fadilux, la saisie du code et la fin de partie s'affichent dans une **fenêtre modale**, sans quitter la carte, ce qui garde le joueur dans le jeu.
- Chaque action de clic sur un objet (`actionRecuperable`, `actionCode`, `actionBloqueObjet`, `actionBloqueCode`, `actionContact`, `actionFinal`) est une méthode distincte et commentée dans `jeu.js`.
- Visibilité des marqueurs : la fonction `majVisibilite` compare le zoom courant au `zoom_min` de chaque objet à chaque événement `zoomend`.

### 3.5 GeoServer et carte de chaleur
- Workspace `Brick_by_Brick`, datastore PostGIS `bdd_jeu`, couche **`Brick_by_Brick:objet`** (table `objet`), style **`heatmap`** (`heatmap.sld`).
- Le flux WMS est ajouté à la carte comme couche Leaflet (`L.tileLayer.wms`), transparente, et affichée ou masquée par la case à cocher « tricher ».

---

## 4. Calcul du score

```
score = max(0, 10000 − durée de la partie en secondes)
```

- La durée court du moment où le joueur accepte la mission de Fadilux jusqu'à l'enregistrement de son pseudo à la fin.
- Plus le joueur est rapide, plus le score est élevé. Le score ne peut pas être négatif.
- Le Hall of fame classe les joueurs par durée croissante (à durée égale, par date de partie), ce qui revient au même ordre que le score.
- L'utilisation de la carte de chaleur n'est pas pénalisée.

---

## 5. Solutions des énigmes

> Section réservée à la correction.

### Ordre de résolution
Le joueur commence par Fadilux, puis les étapes 2 à 4 s'enchaînent dans cet ordre. Les trois cibles (étapes 5 à 7) peuvent ensuite se faire dans l'ordre souhaité, à condition d'avoir l'objet ou le code nécessaire. La drogue doit être récupérée avant la cible 1, le code du Capitaine lu avant la cible 2, et le couteau est déjà en inventaire.

| N° | Objet (id) | Type | Position (lat, lon) | Zoom min. | Action attendue |
|---|---|---|---|---|---|
| 1 | Fadilux, la patronne (1) | `final` | 48.8975, 2.2106 (Nanterre) | 15 | Cliquer, lire le briefing et accepter la mission : le couteau (2) entre dans l'inventaire, Momo apparaît |
| 2 | Momo le guetteur (11) | `contact` | 48.8838, 2.3498 (Barbès) | 16 | Cliquer : la drogue apparaît |
| 3 | Drogue, 3 kg (3) | `recuperable` | 48.8841, 2.3322 (Moulin Rouge) | 17 | Cliquer pour la ramasser |
| 4 | Le Capitaine (4) | `code` | 48.8612, 2.3471 (Halles) | 15 | Cliquer pour lire le code **2409** (noté dans le carnet) |
| 5 | Cible 1 : l'indic (5) | `bloque_objet` | 48.8641, 2.3629 (Carreau du Temple) | 15 | Sélectionner la **drogue** dans l'inventaire puis cliquer : la casquette apparaît |
| 5b | La casquette de l'indic (8) | `recuperable` | 48.8643, 2.3633 | 17 | La ramasser |
| 6 | Cible 2 : le fils du boss (6) | `bloque_code` | 48.8715, 2.3045 (George V) | 15 | Cliquer, saisir **2409** : la dent en or apparaît |
| 6b | La dent en or (9) | `recuperable` | 48.8717, 2.3049 | 17 | La ramasser |
| 7 | Cible 3 : le comptable (7) | `bloque_objet` | 48.8903, 2.2403 (La Défense) | 15 | Sélectionner le **couteau** dans l'inventaire puis cliquer : la chevalière apparaît |
| 7b | La chevalière du comptable (10) | `recuperable` | 48.8905, 2.2407 | 17 | La ramasser |
| 8 | Fadilux (1) | `final` | 48.8975, 2.2106 | 15 | Retourner la voir avec les 3 preuves : fin de partie, saisie du pseudo, score enregistré |

Le couteau (2) n'a pas de position : il est donné directement par Fadilux.

### Codes à 4 chiffres
| Objet code | Code | Débloque |
|---|---|---|
| Le Capitaine (4) | `2409` | Cible 2 : le fils du boss (6), qui libère la dent en or (9) |

---

## 6. Organisation

- `main` : branche stable
- Une branche par fonctionnalité (`feature/...`), fusionnée par Pull Request

## 7. Auteurs
- Mamadou Cissé
- Yanis Ailem
