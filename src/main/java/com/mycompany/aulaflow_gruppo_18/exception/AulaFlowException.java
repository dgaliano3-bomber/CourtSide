/**
 * @file AulaFlowException.java
 * @brief Eccezione applicativa base del sistema AulaFlow.
 *
 * Rappresenta tutte le violazioni delle regole di dominio, errori di validazione,
 * conflitti di prenotazione o problemi di persistenza su file (FR20).
 * @author Gruppo 18 Damiano Calabrese
 * @date 2026-30-11
 * @version 1.0
 */
package com.mycompany.aulaflow_gruppo_18.exception;
/**
@brief Eccezione applicativa base del sistema AulaFlow.
*/
public class AulaFlowException extends Exception {

    private static final long serialVersionUID = 1L; ///< Identificativo di serializzazione.

    /**
     * @brief Costruisce una nuova eccezione con un messaggio descrittivo in italiano.
     * @param[in] messaggio Descrizione comprensibile dell'errore verificatosi.
     * @pre messaggio != null && !messaggio.trim().isEmpty()
     * @post getMessage().equals(messaggio)
     */
    public AulaFlowException(String messaggio) {
        super(messaggio);
    }

    /**
     * @brief Costruisce una nuova eccezione incapsulando la causa originale.
     * @param[in] messaggio Descrizione comprensibile dell'errore verificatosi.
     * @param[in] causa Eccezione tecnica originale (es. IOException).
     * @pre messaggio != null && causa != null
     * @post getMessage().equals(messaggio) && getCause().equals(causa)
     */
    public AulaFlowException(String messaggio, Throwable causa) {
        super(messaggio, causa);
    }
}

    
