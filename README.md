# Brick by Brick

Escape game géographique sur carte web, réalisé par **Mamadou Cissé** et **Yanis Ailem** dans le cadre du TP « Escape game géographique » (Département Informatique).

> Les passages marqués `TODO` sont à compléter au fil du projet.

---

## 1. Présentation du projet

### Scénario
Le joueur incarne un jeune dealer de Noisy-le-Grand. Il rejoint Nanterre, où un bâtiment emblématique abrite le bureau de son patron. Celui-ci lui confie la mission du jour : retrouver trois individus cachés à des endroits précis de Paris. Le joueur suit les indices, récupère des objets appartenant à chacun des individus, les ramènes au boss, puis repart pour une dernière mission.

`TODO : ajouter une capture d'écran de l'application`

### Fonctionnalités
- Carte interactive avec marqueurs dont la visibilité dépend du niveau de zoom
- Inventaire des objets récupérés
- Panneau de mission (intitulé, indices, outil) à droite de l'écran
- 4 types d'objets : récupérable, code, bloqué par un objet, bloqué par un code
- Carte de chaleur (WMS GeoServer) activable par case à cocher pour « tricher »
- Score enregistré en base et « Hall of fame » (top 10) sur la page d'accueil

### Technologies
| Couche | Technologie |
|---|---|
| Base de données | PostgreSQL + PostGIS |
| API | PHP, framework FlightPHP |
| Interface | Vue.js + `TODO : Leaflet ou OpenLayers` |
| Serveur cartographique | GeoServer (WMS, style HeatMap) |
| Déploiement | Docker (basé sur `webaz-docker-starter-kit`) |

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

`TODO : compléter selon le starter kit`
1. Copier `.env.example` en `.env` et adapter les valeurs si besoin
2. Importer la base de données : `TODO : commande d'import du fichier SQL`
3. Vérifier que le dossier `workspaces` de GeoServer est bien monté (couches et styles)
4. Ouvrir l'application : `TODO : URL`

### Contenu du dépôt
| Dossier / fichier | Rôle |
|---|---|
| `TODO : dossier api` | API FlightPHP |
| `TODO : dossier client` | Application Vue.js |
| `TODO : dossier sql` | Export SQL de la base |
| `workspaces/` | Workspaces GeoServer (layers et styles) |

---

## 3. Choix techniques et justifications

### 3.1 Base de données
`TODO : schéma (diagramme ou description des tables)`

Points à justifier :
- Pourquoi ces tables, et comment les 4 types d'objets sont représentés (une table + colonne `type`, ou héritage / plusieurs tables)
- Comment est modélisé le lien « objet bloquant » / « objet libéré »
- Le type de géométrie (`Point`) et le système de coordonnées (SRID 4326 ?)
- La table des scores

### 3.2 API (FlightPHP)
| Route | Description |
|---|---|
| `GET api/objets` | Objets de départ du jeu |
| `GET api/objets/N` ou `api/objets?id=N` | Détail de l'objet N |
| `TODO` | Vérification d'un code |
| `TODO` | Enregistrement d'un score |
| `TODO` | Top 10 des scores |

Points à justifier :
- Le format de la géométrie dans le JSON (GeoJSON, ou latitude/longitude séparées) et pourquoi
- L'encodage des nombres (types numériques et non chaînes)
- La gestion des jointures et des noms de champs identiques (alias)
- Où est vérifié le code (côté serveur) et pourquoi

### 3.3 Librairie cartographique
`TODO : Leaflet ou OpenLayers`, et pourquoi (poids, simplicité, besoins du projet, documentation, etc.).

### 3.4 Interface Vue.js
- La carte est créée dans le hook `mounted`, à l'intérieur de l'application Vue
- `TODO : briefing du mafieux en fenêtre modale ou page séparée, et pourquoi`
- Chaque action de clic sur un objet est commentée dans le code

---

## 4. Calcul du score

`TODO : à définir ensemble`

Pistes :
- Score de base (par exemple 1000 points)
- Pénalité en fonction du temps écoulé
- Pénalité si la carte de chaleur a été utilisée
- Pénalité à chaque indice demandé ou code erroné

Formule retenue : `TODO`

---

## 5. Solutions des énigmes

> Section réservée à la correction.

### Ordre de résolution
`TODO : numéroter les étapes`

| N° | Objet | Type | Position (lat, lon) | Zoom min. | Action attendue |
|---|---|---|---|---|---|
| 1 | Le patron (Nanterre) | `TODO` | `TODO` | `TODO` | `TODO` |
| 2 | `TODO` | `TODO` | `TODO` | `TODO` | `TODO` |

### Codes à 4 chiffres
| Objet code | Code | Débloque |
|---|---|---|
| `TODO` | `TODO` | `TODO` |

---

## 6. Organisation

- `main` : branche stable
- Une branche par fonctionnalité (`feature/...`), fusionnée par Pull Request

## 7. Auteurs
- Mamadou Cissé
- Yanis Ailem
