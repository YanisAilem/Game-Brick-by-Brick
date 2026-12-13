// =====================================================================
// Brick by Brick : application Vue + carte Leaflet
// =====================================================================

// ---------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------
// Flux WMS de GeoServer (carte de chaleur), vu depuis le navigateur
const GEOSERVER_WMS = 'http://localhost:8080/geoserver/wms';
const COUCHE_HEATMAP = 'Brick_by_Brick:objet';

// Fond de carte : OpenStreetMap. Pour un style sombre, remplacer par :
// https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png
const FOND_DE_CARTE = 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png';

// Vue de départ : de Nanterre à Noisy-le-Grand (zoom trop faible pour voir les objets)
const VUE_DEPART = { centre: [48.86, 2.38], zoom: 11 };

// Textes d'histoire, indexés par identifiant d'objet (facultatif :
// un objet sans texte utilise le texte par défaut).
const BRIEFINGS = {
    1: [
        'Fadilux : « Tu es en retard. Écoute bien, je ne le dirai qu\'une fois. »',
        'Trois personnes me posent problème à Paris : un indic, le fils du boss du quartier d\'à côté, et un comptable un peu trop honnête.',
        'Prends ce couteau. Pour l\'indic, il te faudra aussi 3 kg. Mon guetteur, Momo, sait où ils sont : il traîne à Barbès, sous le métro aérien.',
        'Quand c\'est fait, reviens me voir avec une preuve pour chacun : un truc qu\'il n\'aurait jamais lâché vivant.',
        'Tu as de quoi faire. Chacun a sa faiblesse : le Capitaine, près des Halles, pourra t\'aiguiller.'
    ]
};
const BRIEFING_PAR_DEFAUT = ['Il a quelque chose pour toi.'];

// ---------------------------------------------------------------------
// Objets Leaflet gardés HORS de Vue (Vue ne doit pas les rendre réactifs)
// ---------------------------------------------------------------------
let carte;                 // la carte
let coucheHeatmap;         // la couche WMS (carte de chaleur)
const marqueurs = {};      // id de l'objet -> marqueur Leaflet
const donnees = {};        // id de l'objet -> données de l'API

// ---------------------------------------------------------------------
// Affiche ou masque chaque marqueur selon le niveau de zoom courant :
// un objet n'est visible qu'à partir de son zoom_min, et plus du tout
// une fois ramassé (marqueur "retiré").
// ---------------------------------------------------------------------
function majVisibilite() {
    const zoom = carte.getZoom();
    for (const id in marqueurs) {
        const marqueur = marqueurs[id];
        const visible = !marqueur.retire && zoom >= donnees[id].zoom_min;
        if (visible && !carte.hasLayer(marqueur)) {
            marqueur.addTo(carte);
        } else if (!visible && carte.hasLayer(marqueur)) {
            carte.removeLayer(marqueur);
        }
    }
}

// Retire définitivement un marqueur de la carte (objet ramassé)
function retirerMarqueur(id) {
    const marqueur = marqueurs[id];
    if (!marqueur) return;
    marqueur.retire = true;
    carte.removeLayer(marqueur);
}

// ---------------------------------------------------------------------
// Application Vue
// ---------------------------------------------------------------------
Vue.createApp({

    data() {
        return {
            inventaire: [],        // objets ramassés (données de l'API)
            selectionId: null,     // objet sélectionné dans l'inventaire
            cheat: false,          // case "tricher" (carte de chaleur)
            modal: null,           // fenêtre ouverte : briefing, code, saisie, fin
            saisieCode: '',        // code tapé dans le formulaire
            erreurCode: '',
            message: '',           // message court en bas de l'écran
            missionActive: false,  // vrai après le briefing de Fadilux
            indices: [],           // indices des cibles (objets bloqués de départ)
            requis: [],            // objets à rapporter pour finir (preuves)
            codesNotes: [],        // codes déjà vus
            debloques: [],         // objets bloqués déjà débloqués
            indiceContact: '',     // donné par Fadilux
            indiceDrogue: '',      // donné par Momo
            termine: false,        // preuves remises
            pseudo: '',
            resultat: null,        // score renvoyé par l'API
            meilleurs: []          // Hall of fame
        };
    },

    computed: {
        // Nombre de preuves déjà dans l'inventaire
        nbPreuves() {
            if (this.termine) return this.requis.length;
            return this.requis.filter(id => this.inventaire.some(o => o.id === id)).length;
        },
        toutesPreuves() {
            return this.requis.length > 0 && this.nbPreuves === this.requis.length;
        }
    },

    watch: {
        // Case à cocher : affiche ou masque la couche WMS de GeoServer
        cheat(actif) {
            if (actif) coucheHeatmap.addTo(carte);
            else carte.removeLayer(coucheHeatmap);
        }
    },

    // La carte est créée dans mounted (le DOM existe), puis on charge
    // les objets de départ depuis l'API.
    async mounted() {
        this.creerCarte();
        await this.chargerObjetsDepart();
        await this.chargerScores();
    },

    methods: {

        // ------------------------------------------------------------
        // Outils
        // ------------------------------------------------------------

        // Appel de l'API : renvoie le JSON, ou affiche une erreur
        async api(url, options) {
            try {
                const reponse = await fetch(url, options);
                if (!reponse.ok) throw new Error('HTTP ' + reponse.status);
                return await reponse.json();
            } catch (e) {
                this.toast('Erreur de communication avec le serveur.');
                throw e;
            }
        },

        // Message temporaire en bas de l'écran
        toast(texte) {
            this.message = texte;
            clearTimeout(this._minuteur);
            this._minuteur = setTimeout(() => { this.message = ''; }, 5000);
        },

        // ------------------------------------------------------------
        // Carte et chargement
        // ------------------------------------------------------------

        creerCarte() {
            carte = L.map('carte').setView(VUE_DEPART.centre, VUE_DEPART.zoom);

            L.tileLayer(FOND_DE_CARTE, {
                maxZoom: 19,
                attribution: '© OpenStreetMap',
                className: 'fond-sombre'
            }).addTo(carte);

            // Carte de chaleur GeoServer : ajoutée seulement si "tricher" est coché
            coucheHeatmap = L.tileLayer.wms(GEOSERVER_WMS, {
                layers: COUCHE_HEATMAP,
                format: 'image/png',
                transparent: true,
                opacity: 0.8
            });

            // À chaque changement de zoom, on recalcule les marqueurs visibles
            carte.on('zoomend', majVisibilite);
        },

        // Charge uniquement les objets utiles au départ (GET api/objets)
        async chargerObjetsDepart() {
            const liste = await this.api('/api/objets');
            liste.forEach(objet => this.ajouterMarqueur(objet));

            // Les objets bloqués de départ sont les cibles : leurs indices
            // sont affichés dans la mission, et les objets qu'elles libèrent
            // (les preuves) sont à rapporter pour finir.
            const bloques = liste.filter(o => o.type.startsWith('bloque'));
            this.indices = bloques.map(o => ({ id: o.id, nom: o.nom, indice: o.indice }));
            this.requis = bloques.map(o => o.id_objet_libere).filter(id => id !== null);
        },

        // Crée le marqueur d'un objet (position, icône, zoom minimum)
        ajouterMarqueur(objet) {
            if (marqueurs[objet.id]) return;   // déjà sur la carte

            const icone = L.icon({
                iconUrl: '/' + objet.icone.url,
                iconSize: [objet.icone.largeur, objet.icone.hauteur],
                iconAnchor: [objet.icone.ancre_x, objet.icone.ancre_y]
            });
            const marqueur = L.marker([objet.latitude, objet.longitude], {
                icon: icone,
                title: objet.nom
            });
            marqueur.on('click', () => this.clicObjet(objet.id));

            marqueurs[objet.id] = marqueur;
            donnees[objet.id] = objet;
            majVisibilite();
        },

        // Fait apparaître l'objet libéré par un déblocage, et y amène la vue
        async libererObjet(idLibere) {
            if (idLibere === null) return;
            const nouveau = await this.api('/api/objets/' + idLibere);
            this.ajouterMarqueur(nouveau);
            carte.flyTo(
                [nouveau.latitude, nouveau.longitude],
                Math.max(carte.getZoom(), nouveau.zoom_min)
            );
            this.toast('Quelque chose vient d\'apparaître : ' + nouveau.nom + '.');
        },

        // ------------------------------------------------------------
        // Clic sur un objet : action selon son type
        // ------------------------------------------------------------
        async clicObjet(id) {
            // On redemande le détail à l'API (indice, objet bloquant, code...)
            const objet = await this.api('/api/objets/' + id);

            switch (objet.type) {
                case 'recuperable':  return this.actionRecuperable(objet);
                case 'code':         return this.actionCode(objet);
                case 'bloque_objet': return this.actionBloqueObjet(objet);
                case 'bloque_code':  return this.actionBloqueCode(objet);
                case 'contact':      return this.actionContact(objet);
                case 'final':        return this.actionFinal(objet);
            }
        },

        // Objet récupérable : il part dans l'inventaire et disparaît de la carte
        actionRecuperable(objet) {
            this.ramasser(objet);
        },

        ramasser(objet) {
            if (!this.inventaire.some(o => o.id === objet.id)) {
                this.inventaire.push(objet);
            }
            retirerMarqueur(objet.id);
            this.toast('Ajouté à l\'inventaire : ' + objet.nom + '.');
        },

        // Fin du briefing : Fadilux donne le couteau, Momo apparaît
        // sur la carte (sans y amener la vue : il faut suivre l'indice).
        // Fadilux reste sur la carte.
        async accepterMission() {
            const fadilux = this.modal.objet;
            this.modal = null;
            await this.api('/api/partie', { method: 'POST' });
            const momo = await this.api('/api/objets/' + fadilux.id_objet_libere);
            this.ajouterMarqueur(momo);
            this.indiceContact = momo.indice;
            fadilux.objets_donnes.forEach(o => this.ramasser(o));
            this.missionActive = true;
        },

        // Contact (Momo) : il indique la drogue et la fait apparaître
        async actionContact(objet) {
            const drogue = await this.api('/api/objets/' + objet.id_objet_libere);
            // Déjà ramassée : on ne la remet pas sur la carte
            if (!this.inventaire.some(o => o.id === drogue.id)) {
                this.ajouterMarqueur(drogue);
            }
            this.indiceDrogue = drogue.indice;
            this.toast(drogue.indice);
        },

        // Objet code : on affiche le code et on le note dans le carnet
        actionCode(objet) {
            this.modal = { type: 'code', objet: objet };
            if (!this.codesNotes.some(c => c.id === objet.id)) {
                this.codesNotes.push({ id: objet.id, nom: objet.nom, code: objet.code });
            }
        },

        // Objet bloqué par un autre objet :
        //  - bon objet sélectionné dans l'inventaire -> débloqué, libère un objet
        //  - sinon -> on affiche l'indice
        async actionBloqueObjet(objet) {
            if (this.debloques.includes(objet.id)) {
                this.toast('C\'est déjà réglé.');
                return;
            }
            if (objet.objet_bloquant && this.selectionId === objet.objet_bloquant.id) {
                this.marquerDebloque(objet.id);
                await this.libererObjet(objet.id_objet_libere);
            } else {
                this.toast(objet.indice + ' (sélectionne le bon objet dans ton inventaire)');
            }
        },

        // Objet bloqué par un code : ouverture du formulaire de saisie
        actionBloqueCode(objet) {
            if (this.debloques.includes(objet.id)) {
                this.toast('C\'est déjà réglé.');
                return;
            }
            this.saisieCode = '';
            this.erreurCode = '';
            this.modal = { type: 'saisie', objet: objet };
        },

        // Envoi du code saisi à l'API, qui le vérifie côté serveur
        async validerCode() {
            if (!/^[0-9]{4}$/.test(this.saisieCode)) {
                this.erreurCode = 'Le code comporte 4 chiffres.';
                return;
            }
            const objet = this.modal.objet;
            const reponse = await this.api('/api/objets/' + objet.id + '/code', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ code: this.saisieCode })
            });

            if (reponse.valide) {
                this.modal = null;
                this.marquerDebloque(objet.id);
                await this.libererObjet(reponse.id_objet_libere);
            } else {
                this.erreurCode = 'Code incorrect.';
            }
        },

        // Fadilux : briefing la première fois, remise des preuves à la fin
        actionFinal(objet) {
            if (this.termine && !this.resultat) {
                this.modal = { type: 'fin' };
            } else if (this.termine) {
                this.toast('Fadilux n\'a plus rien à te dire.');
            } else if (!this.missionActive) {
                this.modal = {
                    type: 'briefing',
                    objet: objet,
                    briefing: BRIEFINGS[objet.id] || BRIEFING_PAR_DEFAUT
                };
            } else if (!this.toutesPreuves) {
                this.toast(objet.indice + ' (' + this.nbPreuves + ' / ' + this.requis.length + ' preuves)');
            } else {
                this.termine = true;
                this.inventaire = this.inventaire.filter(o => !this.requis.includes(o.id));
                this.modal = { type: 'fin' };
            }
        },

        // Enregistre le temps sous le pseudo saisi
        async enregistrerScore() {
            if (!this.pseudo.trim()) return;
            this.resultat = await this.api('/api/scores', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ pseudo: this.pseudo })
            });
            await this.chargerScores();
        },

        async chargerScores() {
            this.meilleurs = await this.api('/api/scores');
        },

        formaterDuree(s) {
            return Math.floor(s / 60) + ' min ' + (s % 60) + ' s';
        },

        // Grise le marqueur d'un objet bloqué une fois débloqué
        marquerDebloque(id) {
            this.debloques.push(id);
            if (marqueurs[id]) marqueurs[id].setOpacity(0.4);
        },

        // ------------------------------------------------------------
        // Interface
        // ------------------------------------------------------------
        selectionner(id) {
            this.selectionId = (this.selectionId === id) ? null : id;
        },

        fermerModal() {
            this.modal = null;
        }
    }
}).mount('#app');
