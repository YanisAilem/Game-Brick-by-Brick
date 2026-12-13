<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Brick by Brick</title>

    <!-- Leaflet (carte) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;600&family=Pirata+One&display=swap">
    <link rel="stylesheet" href="/css/jeu.css?v=2">
</head>
<body>

<div id="app" v-cloak>

    <header class="barre">
        <h1>Brick by Brick</h1>
        <span class="sous-titre">Escape game géographique</span>
    </header>

    <main class="jeu">

        <!-- La carte Leaflet est créée dans ce conteneur (hook mounted) -->
        <div id="carte"></div>

        <!-- Panneau de droite : mission + inventaire + triche -->
        <aside class="panneau">

            <!-- Avant d'avoir vu Fadilux : consigne de départ -->
            <section v-if="!missionActive" class="bloc">
                <h2>Ta situation</h2>
                <p>
                    Tu habites aux Hauts Bâtons, à Noisy-le-Grand. Fadilux t'attend à
                    Nanterre, dans les Tours Aillaud. Rends-toi là-bas et zoome sur
                    le quartier pour la retrouver.
                </p>
            </section>

            <!-- Après le briefing : mission et indices -->
            <section v-else class="bloc">
                <h2>Mission du jour</h2>
                <p>
                    Retrouve {{ requis.length }} personnes à Paris et rapporte une
                    preuve de chacune à Fadilux, à Nanterre.
                </p>
                <p class="progression">
                    Preuves rapportées : <strong>{{ nbPreuves }} / {{ requis.length }}</strong>
                </p>
                <h3>La marchandise</h3>
                <p>{{ indiceDrogue || indiceContact }}</p>
                <h3>Indices</h3>
                <ul class="indices">
                    <li v-for="c in indices" :key="c.id">
                        <strong>{{ c.nom }}</strong><br>{{ c.indice }}
                    </li>
                </ul>
                <template v-if="codesNotes.length">
                    <h3>Carnet de codes</h3>
                    <ul class="indices">
                        <li v-for="c in codesNotes" :key="c.id">
                            {{ c.nom }} : <strong class="code">{{ c.code }}</strong>
                        </li>
                    </ul>
                </template>
            </section>

            <!-- Inventaire : clic sur un objet pour le sélectionner -->
            <section class="bloc">
                <h2>Inventaire</h2>
                <p v-if="!inventaire.length" class="vide">Vide pour l'instant.</p>
                <ul class="inventaire">
                    <li v-for="o in inventaire" :key="o.id"
                        :class="{ selection: o.id === selectionId }"
                        @click="selectionner(o.id)">
                        <img :src="'/' + o.icone.url" :alt="o.nom">
                        <span>{{ o.nom }}</span>
                    </li>
                </ul>
                <p v-if="inventaire.length" class="aide">
                    Sélectionne un objet puis clique sur la cible à débloquer.
                </p>
            </section>

            <section class="bloc">
                <h2>Hall of fame</h2>
                <p v-if="!meilleurs.length" class="vide">Aucun score.</p>
                <ol class="indices">
                    <li v-for="m in meilleurs" :key="m.id">
                        {{ m.pseudo }} : {{ formaterDuree(m.duree) }}
                    </li>
                </ol>
            </section>

            <!-- Triche : couche WMS GeoServer (carte de chaleur) -->
            <section class="bloc">
                <label class="triche">
                    <input type="checkbox" v-model="cheat">
                    Tricher (carte de chaleur)
                </label>
            </section>
        </aside>
    </main>

    <!-- Message court en bas de l'écran -->
    <div class="toast" v-if="message">{{ message }}</div>

    <!-- Fenêtres modales -->
    <div class="voile" v-if="modal" @click.self="fermerModal">
        <div class="modal">

            <!-- Briefing de Fadilux -->
            <template v-if="modal.type === 'briefing'">
                <img class="photo" src="/media/bureau_fadilux.jpg"
                     alt="Le bureau de Fadilux" @error="$event.target.style.display = 'none'">
                <h2>{{ modal.objet.nom }}</h2>
                <p v-for="(ligne, i) in modal.briefing" :key="i">{{ ligne }}</p>
                <button class="bouton" @click="accepterMission">Accepter la mission</button>
            </template>

            <!-- Objet code : affiche le code à 4 chiffres -->
            <template v-if="modal.type === 'code'">
                <h2>{{ modal.objet.nom }}</h2>
                <p>Il te glisse un numéro :</p>
                <p class="code gros">{{ modal.objet.code }}</p>
                <button class="bouton" @click="fermerModal">Noté</button>
            </template>

            <!-- Objet bloqué par un code : formulaire de saisie -->
            <template v-if="modal.type === 'saisie'">
                <h2>{{ modal.objet.nom }}</h2>
                <p>{{ modal.objet.indice }}</p>
                <p v-if="modal.objet.objet_code" class="aide">
                    Le code se trouve auprès de : {{ modal.objet.objet_code.nom }}
                </p>
                <form @submit.prevent="validerCode">
                    <input type="text" v-model="saisieCode" inputmode="numeric"
                           maxlength="4" placeholder="0000" autofocus class="champ-code">
                    <p class="erreur" v-if="erreurCode">{{ erreurCode }}</p>
                    <button type="submit" class="bouton">Valider</button>
                    <button type="button" class="bouton secondaire" @click="fermerModal">Annuler</button>
                </form>
            </template>

            <!-- Fin de partie -->
            <template v-if="modal.type === 'fin'">
                <h2>Mission accomplie</h2>
                <p>Tu poses la casquette, la dent en or et la chevalière sur le bureau.
                   Fadilux hoche la tête : « Propre. »</p>
                <form v-if="!resultat" @submit.prevent="enregistrerScore">
                    <input type="text" v-model="pseudo" maxlength="50"
                           placeholder="Ton pseudo" class="champ-code">
                    <button type="submit" class="bouton">Enregistrer mon temps</button>
                </form>
                <p v-else>Temps : <strong>{{ formaterDuree(resultat.duree) }}</strong>,
                   score : <strong>{{ resultat.score }}</strong></p>
                <button class="bouton secondaire" @click="fermerModal">Fermer</button>
            </template>
        </div>
    </div>
</div>

<!-- Leaflet puis Vue (versions fixées) puis le jeu -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/vue@3.5.13/dist/vue.global.prod.js"></script>
<script src="/js/jeu.js?v=2"></script>
</body>
</html>
