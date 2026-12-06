/**
 * @file ArchivioRepository.java
 * @brief Interfaccia per la persistenza dell'archivio dati.
 *
 * Disaccoppia la logica applicativa dal meccanismo fisico di memorizzazione (FR18).
 * @author Gruppo 18 Damiano Calabrese
 * @date 2026-30-11
 * @version 1.1
 */
package com.mycompany.aulaflow_gruppo_18.persistence;
import com.mycompany.aulaflow_gruppo_18.exception.AulaFlowException;
import com.mycompany.aulaflow_gruppo_18.model.ArchivioDati;
/**
 @brief Interfaccia per la persistenza dell'archivio dati.
 */
public interface ArchivioRepository {
    /**
     * @brief Salva in modo persistente lo stato corrente dell'archivio.
     * @param[in] archivio Oggetto ArchivioDati da salvare.
     * @throws AulaFlowException Se si verifica un errore durante la scrittura.
     * @pre archivio != null
     * @post I dati dell'archivio sono memorizzati in modo integro sul supporto persistente.
     */
    void salva(ArchivioDati archivio) throws AulaFlowException;

    /**
     * @brief Carica l'archivio dati dal supporto persistente.
     * @return Istanza di ArchivioDati caricata (oppure vuota al primo avvio).
     * @throws AulaFlowException Se il file è corrotto o illeggibile.
     * @post Restituisce un'istanza non nulla di ArchivioDati.
     */
    ArchivioDati carica() throws AulaFlowException;
}   
