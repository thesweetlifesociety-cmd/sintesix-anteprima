<?php
/* SINTESIX · impostazioni di invio dei moduli
   Da compilare una volta sul server, con i dati della casella di posta da cui il sito spedisce.
   Questo file non mostra nulla a chi lo apre dal browser. */

return array(
  'destinatario' => 'info@sintesix.it',      // a chi arrivano le richieste dal sito
  'mittente'     => 'noreply@sintesix.it',   // casella da cui il sito spedisce (deve esistere)

  // SMTP autenticato: i dati della casella «mittente»
  'smtp_host'     => '',                     // es. mail.sintesix.it
  'smtp_porta'    => 465,                    // 465 = SSL, 587 = STARTTLS
  'smtp_cifratura'=> 'ssl',                  // 'ssl' oppure 'tls'
  'smtp_utente'   => '',                     // di solito l'indirizzo completo della casella
  'smtp_password' => '',
  'smtp_verifica_certificato' => true,       // false solo se il server di posta è sulla stessa macchina (127.0.0.1)

  // limiti contro gli invii automatici
  'max_invii_ora' => 5,                      // invii al massimo per indirizzo IP in un'ora
  'max_allegato'  => 5 * 1024 * 1024,        // peso massimo del curriculum: 5 MB
);
