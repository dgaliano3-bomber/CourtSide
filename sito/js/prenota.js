/**
 * Gestione interattiva di prenota.php: caricamento slot da api/get_slot.php,
 * selezione orario, regole giocatori e calcolo preventivo dinamico.
 * Percorso: sito/js/prenota.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('form-prenotazione');
    if (!form) {
        return;
    }

    const selectCampo = document.getElementById('select-campo');
    const inputData = document.getElementById('input-data');
    const inputOra = document.getElementById('input-ora-inizio');
    const grigliaSlot = document.getElementById('griglia-slot');
    const statoSlot = document.getElementById('stato-slot');
    const erroreSlot = document.getElementById('errore-slot');
    const infoStagione = document.getElementById('info-luci-stagione');
    const selectGiocatori = document.getElementById('select-giocatori');
    const boxNoleggio = document.getElementById('box-noleggio');
    const checkNoleggio = document.getElementById('check-noleggio');
    const costoAttrLabel = document.getElementById('costo-attrezzatura-label');
    const avvisoAperta = document.getElementById('avviso-partita-aperta');
    const btnConferma = document.getElementById('btn-conferma-prenotazione');

    const repSlot = document.getElementById('rep-slot');
    const repBase = document.getElementById('rep-base');
    const repLuci = document.getElementById('rep-luci');
    const rigaRepAttr = document.getElementById('riga-rep-attr');
    const repAttr = document.getElementById('rep-attr');
    const repTotale = document.getElementById('rep-totale');

    const btnCards = document.querySelectorAll('.btn-scegli-campo');
    const cardsCampo = document.querySelectorAll('[data-campo-card]');

    let campoCorrente = null;
    let slotSelezionato = null;
    let richiestaSeq = 0;
    let oraDaRipristinare = form.dataset.oraIniziale || '';
    let giocatoriDaRipristinare = parseInt(form.dataset.giocatoriIniziali || '0', 10) || 0;

    function formatEuro(valore) {
        const num = Number(valore) || 0;
        return '€ ' + num.toFixed(2).replace('.', ',');
    }

    function aggiornaEvidenziazioneCard(idCampo) {
        cardsCampo.forEach(function (card) {
            if (String(card.dataset.campoCard) === String(idCampo)) {
                card.classList.add('campo-selezionato');
            } else {
                card.classList.remove('campo-selezionato');
            }
        });
    }

    function aggiornaOpzioniGiocatori(sport, valorePreferito) {
        selectGiocatori.innerHTML = '';
        const opzioni = [];

        if (sport === 'calcetto') {
            for (let i = 5; i <= 10; i++) {
                opzioni.push({
                    valore: i,
                    label: i < 10
                        ? i + ' giocatori (partita aperta, mancano ' + (10 - i) + ')'
                        : '10 giocatori (squadre complete)'
                });
            }
        } else if (sport === 'tennis') {
            opzioni.push(
                { valore: 2, label: '2 giocatori (singolo completo)' },
                { valore: 3, label: '3 giocatori (doppio — cercasi quarto)' },
                { valore: 4, label: '4 giocatori (doppio completo)' }
            );
        } else {
            opzioni.push(
                { valore: 3, label: '3 giocatori (cercasi quarto)' },
                { valore: 4, label: '4 giocatori (campo completo)' }
            );
        }

        let impostato = false;
        opzioni.forEach(function (opz) {
            const opt = document.createElement('option');
            opt.value = String(opz.valore);
            opt.textContent = opz.label;
            if (valorePreferito && opz.valore === valorePreferito) {
                opt.selected = true;
                impostato = true;
            }
            selectGiocatori.appendChild(opt);
        });

        if (!impostato && selectGiocatori.options.length > 0) {
            // Seleziona di default il campo completo per evitare aperture involontarie
            selectGiocatori.selectedIndex = selectGiocatori.options.length - 1;
        }

        aggiornaAvvisoPartitaAperta();
    }

    function aggiornaAvvisoPartitaAperta() {
        const optionCampo = selectCampo.options[selectCampo.selectedIndex];
        const sport = campoCorrente ? campoCorrente.sport : (optionCampo ? optionCampo.dataset.sport : '');
        const num = parseInt(selectGiocatori.value || '0', 10);

        let aperta = false;
        let mancanti = 0;

        if (sport === 'calcetto' && num >= 5 && num < 10) {
            aperta = true;
            mancanti = 10 - num;
        } else if ((sport === 'tennis' || sport === 'padel') && num === 3) {
            aperta = true;
            mancanti = 1;
        }

        if (aperta) {
            avvisoAperta.hidden = false;
            avvisoAperta.textContent =
                'Partita Aperta automatica: la prenotazione sarà visibile in bacheca per trovare ' +
                (mancanti === 1 ? 'l\'ultimo giocatore mancante.' : 'gli altri ' + mancanti + ' giocatori.');
        } else {
            avvisoAperta.hidden = true;
            avvisoAperta.textContent = '';
        }
    }

    function aggiornaVisibilitaNoleggio(suppAttr) {
        if (suppAttr > 0) {
            boxNoleggio.hidden = false;
            checkNoleggio.disabled = false;
            costoAttrLabel.textContent = '+' + formatEuro(suppAttr);
            rigaRepAttr.hidden = false;
        } else {
            boxNoleggio.hidden = true;
            checkNoleggio.checked = false;
            checkNoleggio.disabled = true;
            rigaRepAttr.hidden = true;
        }
    }

    function aggiornaRiepilogo() {
        const opt = selectCampo.options[selectCampo.selectedIndex];
        const base = campoCorrente
            ? Number(campoCorrente.tariffa_slot)
            : (opt ? Number(opt.dataset.tariffa) : 0);
        const suppAttr = campoCorrente
            ? Number(campoCorrente.supplemento_attrezzatura)
            : (opt ? Number(opt.dataset.attrezzatura) : 0);

        const attrCosto = (suppAttr > 0 && checkNoleggio.checked) ? suppAttr : 0;

        if (!slotSelezionato) {
            repSlot.textContent = '—';
            repBase.textContent = formatEuro(base);
            repLuci.textContent = '€ 0,00';
            repAttr.textContent = formatEuro(attrCosto);
            repTotale.textContent = formatEuro(base + attrCosto);
            if (btnConferma) {
                btnConferma.disabled = true;
            }
            return;
        }

        const luciCosto = Number(slotSelezionato.supplemento_luci) || 0;
        repSlot.textContent = slotSelezionato.ora_inizio + '–' + slotSelezionato.ora_fine;
        repBase.textContent = formatEuro(base);
        repLuci.textContent = slotSelezionato.luci_attive
            ? formatEuro(luciCosto) + ' (serale)'
            : '€ 0,00';
        repAttr.textContent = formatEuro(attrCosto);
        repTotale.textContent = formatEuro(base + luciCosto + attrCosto);

        if (btnConferma) {
            btnConferma.disabled = false;
        }
    }

    function selezionaSlot(slotObj, bottone) {
        grigliaSlot.querySelectorAll('.slot-btn.selezionato').forEach(function (el) {
            el.classList.remove('selezionato');
            el.setAttribute('aria-checked', 'false');
        });
        bottone.classList.add('selezionato');
        bottone.setAttribute('aria-checked', 'true');
        slotSelezionato = slotObj;
        inputOra.value = slotObj.ora_inizio;
        erroreSlot.textContent = '';
        aggiornaRiepilogo();
    }

    async function caricaSlot() {
        const idCampo = selectCampo.value;
        const data = inputData.value;
        const seq = ++richiestaSeq;

        slotSelezionato = null;
        inputOra.value = '';
        erroreSlot.textContent = '';
        aggiornaEvidenziazioneCard(idCampo);

        if (!idCampo || !data) {
            return;
        }

        statoSlot.hidden = true;
        grigliaSlot.innerHTML = '';
        const caricamento = document.createElement('p');
        caricamento.textContent = 'Caricamento disponibilità...';
        grigliaSlot.appendChild(caricamento);

        try {
            const url = 'api/get_slot.php?id_campo=' + encodeURIComponent(idCampo) + '&data=' + encodeURIComponent(data);
            const risposta = await fetch(url, { headers: { 'Accept': 'application/json' } });

            if (seq !== richiestaSeq) {
                return;
            }

            let dati = null;
            try {
                dati = await risposta.json();
            } catch (e) {
                dati = null;
            }

            if (!risposta.ok || !dati || dati.errore) {
                grigliaSlot.innerHTML = '';
                statoSlot.hidden = false;
                statoSlot.className = 'alert alert-error';
                statoSlot.textContent = (dati && dati.errore) ? dati.errore : 'Errore nel caricamento degli slot.';
                aggiornaRiepilogo();
                return;
            }

            campoCorrente = dati.campo;
            infoStagione.innerHTML = '';
            infoStagione.appendChild(document.createTextNode('Fascia illuminazione serale per la data scelta: '));
            const strong = document.createElement('strong');
            strong.textContent = dati.stagione_luci + ' (dalle ' + dati.soglia_luci + ')';
            infoStagione.appendChild(strong);
            infoStagione.appendChild(document.createTextNode('.'));

            aggiornaOpzioniGiocatori(campoCorrente.sport, giocatoriDaRipristinare);
            giocatoriDaRipristinare = 0;
            aggiornaVisibilitaNoleggio(Number(campoCorrente.supplemento_attrezzatura));

            grigliaSlot.innerHTML = '';

            if (dati.in_manutenzione) {
                statoSlot.hidden = false;
                statoSlot.className = 'alert alert-info';
                statoSlot.textContent = 'Campo chiuso per manutenzione in questa data: ' + (dati.nota_manutenzione || 'Intervento programmato.');
            } else {
                const disponibili = dati.slot.filter(function (s) { return s.stato === 'libero'; }).length;
                if (disponibili === 0) {
                    statoSlot.hidden = false;
                    statoSlot.className = 'alert alert-info';
                    statoSlot.textContent = 'Nessuno slot libero rimasto per questa data. Prova a selezionare un altro giorno.';
                } else {
                    statoSlot.hidden = true;
                }
            }

            let bottoneDaRipristinare = null;
            let slotDaRipristinare = null;

            dati.slot.forEach(function (s) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'slot-btn slot-' + s.stato;
                btn.setAttribute('role', 'radio');
                btn.setAttribute('aria-checked', 'false');

                const orarioSpan = document.createElement('span');
                orarioSpan.className = 'slot-orario';
                orarioSpan.textContent = s.ora_inizio + '–' + s.ora_fine + (s.luci_attive ? ' *' : '');
                btn.appendChild(orarioSpan);

                const sottoSpan = document.createElement('small');
                sottoSpan.className = 'slot-sotto';
                if (s.stato === 'libero') {
                    sottoSpan.textContent = formatEuro(s.prezzo_senza_attrezzatura);
                    btn.addEventListener('click', function () {
                        selezionaSlot(s, btn);
                    });
                    if (oraDaRipristinare && s.ora_inizio === oraDaRipristinare) {
                        bottoneDaRipristinare = btn;
                        slotDaRipristinare = s;
                    }
                } else if (s.stato === 'occupato') {
                    sottoSpan.textContent = 'Occupato';
                    btn.disabled = true;
                } else if (s.stato === 'manutenzione') {
                    sottoSpan.textContent = 'Chiuso';
                    btn.disabled = true;
                } else {
                    sottoSpan.textContent = 'Passato';
                    btn.disabled = true;
                }
                btn.appendChild(sottoSpan);

                grigliaSlot.appendChild(btn);
            });

            if (bottoneDaRipristinare && slotDaRipristinare) {
                selezionaSlot(slotDaRipristinare, bottoneDaRipristinare);
            }
            oraDaRipristinare = '';
            aggiornaRiepilogo();
        } catch (err) {
            if (seq !== richiestaSeq) {
                return;
            }
            grigliaSlot.innerHTML = '';
            statoSlot.hidden = false;
            statoSlot.className = 'alert alert-error';
            statoSlot.textContent = 'Impossibile contattare il server per verificare gli slot. Riprova.';
            aggiornaRiepilogo();
        }
    }

    // Event listeners
    btnCards.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const idC = btn.dataset.idCampo;
            if (selectCampo.value !== idC) {
                selectCampo.value = idC;
                caricaSlot();
            }
            const pannello = document.getElementById('pannello-prenotazione');
            if (pannello) {
                pannello.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    selectCampo.addEventListener('change', caricaSlot);
    inputData.addEventListener('change', caricaSlot);
    selectGiocatori.addEventListener('change', aggiornaAvvisoPartitaAperta);
    checkNoleggio.addEventListener('change', aggiornaRiepilogo);

    form.addEventListener('submit', function (e) {
        if (!inputOra.value) {
            e.preventDefault();
            erroreSlot.textContent = 'Seleziona un orario disponibile prima di confermare.';
            grigliaSlot.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    // Inizializzazione iniziale basata sul campo selezionato
    const optInit = selectCampo.options[selectCampo.selectedIndex];
    if (optInit) {
        aggiornaVisibilitaNoleggio(Number(optInit.dataset.attrezzatura) || 0);
        aggiornaAvvisoPartitaAperta();
    }
    caricaSlot();
});
