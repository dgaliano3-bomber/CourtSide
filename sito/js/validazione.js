/**
 * Autore :Damiano Calabrese 
 * 21-12-2026
*/

document.addEventListener('DOMContentLoaded', () => {
    const formLogin = document.getElementById('form-login');
    const formReg = document.getElementById('form-registrazione');

    if (formLogin) {
        formLogin.addEventListener('submit', (e) => {
            const email = document.getElementById('login-email').value.trim();
            const password = document.getElementById('login-password').value;

            if (!email.includes('@') || password.length === 0) {
                e.preventDefault();
                alert('Inserisci una email valida e la password prima di procedere.');
            }
        });
    }

    if (formReg) {
        formReg.addEventListener('submit', (e) => {
            const nome = document.getElementById('reg-nome').value.trim();
            const cognome = document.getElementById('reg-cognome').value.trim();
            const email = document.getElementById('reg-email').value.trim();
            const password = document.getElementById('reg-password').value;
            const conferma = document.getElementById('reg-conferma').value;

            if (nome.length < 2 || cognome.length < 2) {
                e.preventDefault();
                alert('Nome e cognome devono avere almeno 2 caratteri.');
                return;
            }
            if (!email.includes('@') || !email.includes('.')) {
                e.preventDefault();
                alert('Inserisci un indirizzo email valido.');
                return;
            }
            if (password.length < 6) {
                e.preventDefault();
                alert('La password deve contenere almeno 6 caratteri.');
                return;
            }
            if (password !== conferma) {
                e.preventDefault();
                alert('Le due password inserite non coincidono.');
            }
        });
    }
});

