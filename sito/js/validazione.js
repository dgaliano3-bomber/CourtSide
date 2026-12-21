/**
 * Autore: Damiano Calabrese
 * 21-12-2026
 */

const REGEX_EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
const SPORT_VALIDI = ['calcetto', 'tennis', 'padel'];

function mostraErroreCampo(campo, messaggio) {
    if (!campo) {
        return;
    }
    const contenitore = campo.closest('.form-group') || campo.parentElement;
    let spanErrore = contenitore.querySelector('.errore-campo');

    if (!spanErrore) {
        spanErrore = document.createElement('span');
        spanErrore.className = 'errore-campo';
        spanErrore.setAttribute('role', 'alert');
        contenitore.appendChild(spanErrore);
    }

    spanErrore.textContent = messaggio;
    campo.classList.add('campo-invalido');
    campo.setAttribute('aria-invalid', 'true');
}

function pulisciErroreCampo(campo) {
    if (!campo) {
        return;
    }
    const contenitore = campo.closest('.form-group') || campo.parentElement;
    const spanErrore = contenitore.querySelector('.errore-campo');
    if (spanErrore) {
        spanErrore.remove();
    }
    campo.classList.remove('campo-invalido');
    campo.removeAttribute('aria-invalid');
}

function pulisciErroriForm(form) {
    form.querySelectorAll('.errore-campo').forEach((el) => el.remove());
    form.querySelectorAll('.campo-invalido').forEach((el) => {
        el.classList.remove('campo-invalido');
        el.removeAttribute('aria-invalid');
    });
}

function collegaPuliziaLive(form) {
    form.querySelectorAll('input, select').forEach((campo) => {
        campo.addEventListener('input', () => pulisciErroreCampo(campo));
        campo.addEventListener('change', () => pulisciErroreCampo(campo));
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const formLogin = document.getElementById('form-login');
    const formReg = document.getElementById('form-registrazione');

    if (formLogin) {
        collegaPuliziaLive(formLogin);

        formLogin.addEventListener('submit', (e) => {
            pulisciErroriForm(formLogin);

            const campoEmail = document.getElementById('login-email');
            const campoPassword = document.getElementById('login-password');
            const email = campoEmail ? campoEmail.value.trim() : '';
            const password = campoPassword ? campoPassword.value : '';

            let primoInvalido = null;

            if (!REGEX_EMAIL.test(email)) {
                mostraErroreCampo(campoEmail, 'Inserisci un indirizzo email valido.');
                primoInvalido = primoInvalido || campoEmail;
            }
            if (password.length === 0) {
                mostraErroreCampo(campoPassword, 'Inserisci la password.');
                primoInvalido = primoInvalido || campoPassword;
            }

            if (primoInvalido) {
                e.preventDefault();
                primoInvalido.focus();
            }
        });
    }

    if (formReg) {
        collegaPuliziaLive(formReg);

        formReg.addEventListener('submit', (e) => {
            pulisciErroriForm(formReg);

            const campoNome = document.getElementById('reg-nome');
            const campoCognome = document.getElementById('reg-cognome');
            const campoEmail = document.getElementById('reg-email');
            const campoSport = document.getElementById('reg-sport');
            const campoPassword = document.getElementById('reg-password');
            const campoConferma = document.getElementById('reg-conferma');

            const nome = campoNome ? campoNome.value.trim() : '';
            const cognome = campoCognome ? campoCognome.value.trim() : '';
            const email = campoEmail ? campoEmail.value.trim() : '';
            const sport = campoSport ? campoSport.value : '';
            const password = campoPassword ? campoPassword.value : '';
            const conferma = campoConferma ? campoConferma.value : '';

            let primoInvalido = null;

            if (nome.length < 2) {
                mostraErroreCampo(campoNome, 'Il nome deve contenere almeno 2 caratteri.');
                primoInvalido = primoInvalido || campoNome;
            }
            if (cognome.length < 2) {
                mostraErroreCampo(campoCognome, 'Il cognome deve contenere almeno 2 caratteri.');
                primoInvalido = primoInvalido || campoCognome;
            }
            if (!REGEX_EMAIL.test(email)) {
                mostraErroreCampo(campoEmail, 'Inserisci un indirizzo email valido.');
                primoInvalido = primoInvalido || campoEmail;
            }
            if (campoSport && !SPORT_VALIDI.includes(sport)) {
                mostraErroreCampo(campoSport, 'Seleziona uno sport preferito valido.');
                primoInvalido = primoInvalido || campoSport;
            }
            if (password.length < 6) {
                mostraErroreCampo(campoPassword, 'La password deve contenere almeno 6 caratteri.');
                primoInvalido = primoInvalido || campoPassword;
            }
            if (password !== conferma) {
                mostraErroreCampo(campoConferma, 'Le due password inserite non coincidono.');
                primoInvalido = primoInvalido || campoConferma;
            }

            if (primoInvalido) {
                e.preventDefault();
                primoInvalido.focus();
            }
        });
    }
});