/* 
 Autore: Davide Galiano
 */

// Coordinate placeholder del centro sportivo CourtSide (zona Fisciano/Salerno).
const CENTRO_LAT = 40.7712;
const CENTRO_LON = 14.7905;

function calcolaDistanzaKm(lat1, lon1, lat2, lon2) {
    const raggioTerraKm = 6371;
    const toRad = (gradi) => (gradi * Math.PI) / 180;

    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);

    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return raggioTerraKm * c;
}

document.addEventListener("DOMContentLoaded", () => {
    const btnGeo = document.getElementById("btn-calcola-distanza");
    const output = document.getElementById("geo-risultato");

    if (!btnGeo || !output) {
        return;
    }

    btnGeo.addEventListener("click", () => {
        if (!navigator.geolocation) {
            output.textContent = "Il tuo browser non supporta la geolocalizzazione.";
            return;
        }

        output.textContent = "Rilevamento della posizione in corso...";
        btnGeo.disabled = true;

        navigator.geolocation.getCurrentPosition(
            (posizione) => {
                const distanza = calcolaDistanzaKm(
                    posizione.coords.latitude,
                    posizione.coords.longitude,
                    CENTRO_LAT,
                    CENTRO_LON
                );
                output.textContent =
                    "Ti trovi a circa " + distanza.toFixed(1) +
                    " km in linea d'aria dal centro CourtSide.";
                btnGeo.disabled = false;
            },
            (errore) => {
                let messaggio = "Impossibile rilevare la posizione.";
                if (errore.code === errore.PERMISSION_DENIED) {
                    messaggio = "Consenso alla geolocalizzazione negato.";
                } else if (errore.code === errore.POSITION_UNAVAILABLE) {
                    messaggio = "Posizione attualmente non disponibile.";
                } else if (errore.code === errore.TIMEOUT) {
                    messaggio = "Tempo scaduto durante il rilevamento della posizione.";
                }
                output.textContent = messaggio;
                btnGeo.disabled = false;
            },
            { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
        );
    });
});
