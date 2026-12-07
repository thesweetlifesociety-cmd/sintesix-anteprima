<?php
/* SINTESIX · invio dei moduli «Parliamone» e «Lavora con noi»
   Riceve i dati del modulo e li spedisce per posta allo Studio, via SMTP autenticato.
   Le impostazioni (casella, password, limiti) stanno in config-mail.php. */

$C = require __DIR__ . '/config-mail.php';
$con_fetch = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';
$ERRORE_INVIO = 'Non siamo riusciti a inviare la richiesta. Scriveteci a info@sintesix.it o chiamate lo 011 50.70.211.';

function rispondi($ok, $messaggio, $stato = 200) {
  global $con_fetch;
  http_response_code($stato);
  if ($con_fetch) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => $ok, 'messaggio' => $messaggio), JSON_UNESCAPED_UNICODE);
  } else {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>SINTESIX</title><body style="font-family:system-ui,sans-serif;max-width:40em;margin:15vh auto;padding:0 24px;line-height:1.5">'
       . '<p>' . htmlspecialchars($messaggio, ENT_QUOTES, 'UTF-8') . '</p><p><a href="index.html">Torna al sito</a></p></body></html>';
  }
  exit;
}

function campo($nome, $max = 300) {
  $v = isset($_POST[$nome]) && is_string($_POST[$nome]) ? trim($_POST[$nome]) : '';
  return mb_substr($v, 0, $max, 'UTF-8');
}
function una_riga($v) { return trim(preg_replace('/[\r\n\t]+/', ' ', $v)); }
function intestazione($v) { return '=?UTF-8?B?' . base64_encode($v) . '?='; }

/* ---------- 1. controlli contro gli invii automatici ---------- */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  rispondi(false, 'Questa pagina riceve soltanto i moduli del sito.', 405);
}

// provenienza: la richiesta deve arrivare da una pagina del sito
$host = strtolower(preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''));
$da = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
$da_host = strtolower((string) parse_url($da, PHP_URL_HOST));
if ($da_host === '' || $da_host !== $host) {
  rispondi(false, 'La richiesta deve partire dal modulo del sito.', 403);
}

// campo-trappola: le persone non lo vedono; se è compilato è un programma. Si risponde come se fosse andato.
if (campo('sito-web') !== '') {
  rispondi(true, 'Grazie. La richiesta è arrivata allo Studio.');
}

// limite di invii per indirizzo IP
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0';
$cartella = sys_get_temp_dir() . '/sintesix-moduli';
if (!is_dir($cartella)) { @mkdir($cartella, 0700, true); }
$registro = $cartella . '/' . hash('sha256', 'sintesix|' . $ip) . '.json';
$adesso = time();
$invii = is_file($registro) ? (json_decode((string) @file_get_contents($registro), true) ?: array()) : array();
$invii = array_values(array_filter($invii, function ($t) use ($adesso) { return $t > $adesso - 3600; }));
if (count($invii) >= (int) $C['max_invii_ora']) {
  rispondi(false, 'Avete già inviato diverse richieste. Riprovate più tardi, oppure chiamate lo 011 50.70.211.', 429);
}

/* ---------- 2. dati del modulo ---------- */

$modulo = campo('modulo', 20);
$nome   = una_riga(campo('nome', 120));
$email  = una_riga(campo('email', 200));

if ($modulo !== 'contatti' && $modulo !== 'candidatura') {
  rispondi(false, 'Il modulo non è stato riconosciuto. Scriveteci a info@sintesix.it.', 400);
}
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  rispondi(false, 'Servono il nome e un indirizzo e-mail valido.', 400);
}
if (campo('privacy') === '') {
  rispondi(false, 'Serve il consenso al trattamento dei dati.', 400);
}

$sedi = array('torino' => 'Torino', 'avigliana' => 'Avigliana', 'non-so-ancora' => 'Non so ancora');
$bisogni = array(
  'fiscale-e-contabilita' => 'Fiscale e contabilità',
  'lavoro-e-paghe'        => 'Lavoro e paghe',
  'consulenza-d-impresa'  => 'Consulenza d’impresa',
  'gestione-immobili'     => 'Gestione immobili e patrimoni',
  'altro'                 => 'Altro',
);
$sede = campo('sede', 30);
$sede = isset($sedi[$sede]) ? $sedi[$sede] : 'non indicata';
$allegato = null;

if ($modulo === 'contatti') {
  $messaggio = campo('messaggio', 5000);
  if ($messaggio === '') { rispondi(false, 'Manca il messaggio.', 400); }
  $bisogno = campo('bisogno', 40);
  $bisogno = isset($bisogni[$bisogno]) ? $bisogni[$bisogno] : 'non indicato';
  $oggetto = 'Richiesta dal sito: ' . $nome;
  $testo = "Richiesta arrivata dal modulo «Parliamone» del sito.\n\n"
         . "Nome e cognome: $nome\n"
         . 'Ragione sociale: ' . (una_riga(campo('ragione-sociale', 200)) ?: 'non indicata') . "\n"
         . "E-mail: $email\n"
         . 'Telefono: ' . (una_riga(campo('telefono', 40)) ?: 'non indicato') . "\n"
         . "Sede di riferimento: $sede\n"
         . "Bisogno: $bisogno\n\n"
         . "Messaggio:\n$messaggio\n";
  $grazie = 'Grazie. La richiesta è arrivata allo Studio: Vi rispondiamo al più presto.';
} else {
  $oggetto = 'Candidatura dal sito: ' . $nome;
  $testo = "Candidatura arrivata dal modulo «Lavora con noi» del sito.\n\n"
         . "Nome e cognome: $nome\n"
         . "E-mail: $email\n"
         . "Sede di preferenza: $sede\n";
  $grazie = 'Grazie. La candidatura è arrivata allo Studio.';

  if (isset($_FILES['curriculum']) && $_FILES['curriculum']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['curriculum'];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $C['max_allegato']) {
      rispondi(false, 'Il curriculum è troppo pesante: il massimo è 5 MB.', 400);
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
      rispondi(false, 'Non siamo riusciti a leggere il curriculum. Riprovate, o mandatelo a info@sintesix.it.', 400);
    }
    $tipi = array(
      'pdf'  => array('application/pdf'),
      'doc'  => array('application/msword', 'application/CDFV2', 'application/x-ole-storage'),
      'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'),
      'odt'  => array('application/vnd.oasis.opendocument.text', 'application/zip'),
      'rtf'  => array('application/rtf', 'text/rtf', 'text/plain'),
    );
    $est = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $vero = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : '';
    if (!isset($tipi[$est]) || ($vero !== '' && !in_array($vero, $tipi[$est], true))) {
      rispondi(false, 'Il curriculum va mandato in PDF, Word, ODT o RTF.', 400);
    }
    $allegato = array(
      'nome' => 'curriculum-' . trim(preg_replace('/[^a-z0-9]+/i', '-', $nome), '-') . '.' . $est,
      'tipo' => $tipi[$est][0],
      'dati' => file_get_contents($f['tmp_name']),
    );
    $testo .= "Curriculum: in allegato\n";
  } else {
    $testo .= "Curriculum: non allegato\n";
  }
}
$testo .= "\n--\nMessaggio inviato dal sito www.sintesix.it. Per rispondere basta usare «Rispondi».\n";

/* ---------- 3. composizione della mail ---------- */

$intest = array(
  'Date: ' . date('r'),
  'From: ' . intestazione('Sito SINTESIX') . ' <' . $C['mittente'] . '>',
  'To: <' . $C['destinatario'] . '>',
  'Reply-To: ' . intestazione($nome) . ' <' . $email . '>',
  'Subject: ' . intestazione($oggetto),
  'Message-ID: <' . bin2hex(random_bytes(12)) . '@sintesix.it>',
  'MIME-Version: 1.0',
);
if ($allegato) {
  $confine = 'sintesix-' . bin2hex(random_bytes(12));
  $intest[] = 'Content-Type: multipart/mixed; boundary="' . $confine . '"';
  $corpo = "--$confine\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
         . chunk_split(base64_encode($testo))
         . "--$confine\r\nContent-Type: " . $allegato['tipo'] . '; name="' . $allegato['nome'] . "\"\r\n"
         . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $allegato['nome'] . "\"\r\n\r\n"
         . chunk_split(base64_encode($allegato['dati']))
         . "--$confine--\r\n";
} else {
  $intest[] = 'Content-Type: text/plain; charset=UTF-8';
  $intest[] = 'Content-Transfer-Encoding: base64';
  $corpo = chunk_split(base64_encode($testo));
}

/* ---------- 4. invio via SMTP autenticato ---------- */

function smtp_invia($C, $intestazioni, $corpo) {
  $cifr = strtolower($C['smtp_cifratura']);
  $verifica = !isset($C['smtp_verifica_certificato']) || $C['smtp_verifica_certificato'];
  $ctx = stream_context_create(array('ssl' => array('verify_peer' => $verifica, 'verify_peer_name' => $verifica, 'allow_self_signed' => !$verifica, 'peer_name' => $C['smtp_host'])));
  $indirizzo = ($cifr === 'ssl' ? 'ssl://' : 'tcp://') . $C['smtp_host'] . ':' . (int) $C['smtp_porta'];
  $s = @stream_socket_client($indirizzo, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
  if (!$s) { return 'connessione: ' . $errstr; }
  stream_set_timeout($s, 20);
  $leggi = function () use ($s) {
    $r = '';
    while (($riga = fgets($s, 1024)) !== false) { $r .= $riga; if (strlen($riga) < 4 || $riga[3] === ' ') { break; } }
    return $r;
  };
  $comando = function ($cmd, $atteso) use ($s, $leggi) {
    if ($cmd !== null) { fwrite($s, $cmd . "\r\n"); }
    $r = $leggi();
    if (strpos($r, (string) $atteso) !== 0) { throw new Exception(trim($r)); }
    return $r;
  };
  try {
    $comando(null, 220);
    $comando('EHLO sintesix.it', 250);
    if ($cifr === 'tls') {
      $comando('STARTTLS', 220);
      if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
        throw new Exception('STARTTLS non riuscito');
      }
      $comando('EHLO sintesix.it', 250);
    }
    $comando('AUTH LOGIN', 334);
    $comando(base64_encode($C['smtp_utente']), 334);
    $comando(base64_encode($C['smtp_password']), 235);
    $comando('MAIL FROM:<' . $C['mittente'] . '>', 250);
    $comando('RCPT TO:<' . $C['destinatario'] . '>', 250);
    $comando('DATA', 354);
    $dati = implode("\r\n", $intestazioni) . "\r\n\r\n" . $corpo;
    $dati = preg_replace('/^\./m', '..', str_replace(array("\r\n", "\n"), array("\n", "\r\n"), $dati));
    fwrite($s, $dati . "\r\n.\r\n");
    $comando(null, 250);
    $comando('QUIT', 221);
  } catch (Exception $e) {
    fclose($s);
    return $e->getMessage();
  }
  fclose($s);
  return true;
}

function con_mail($C, $intest, $corpo, $oggetto) {
  // mail() del server: le intestazioni To e Subject le aggiunge mail()
  $altre = array_values(array_filter($intest, function ($h) { return stripos($h, 'To:') !== 0 && stripos($h, 'Subject:') !== 0; }));
  return @mail($C['destinatario'], intestazione($oggetto), $corpo, implode("\r\n", $altre), '-f' . $C['mittente']) ? true : 'mail() non riuscita';
}

if ($C['smtp_host'] !== '') {
  $esito = smtp_invia($C, $intest, $corpo);
  if ($esito !== true) {
    // se l'SMTP non risponde si ripiega su mail(), così la richiesta non va persa
    error_log('SINTESIX moduli: SMTP non riuscito (' . $esito . '), provo con mail()');
    $esito = con_mail($C, $intest, $corpo, $oggetto);
  }
} else {
  $esito = con_mail($C, $intest, $corpo, $oggetto);
}

if ($esito !== true) {
  error_log('SINTESIX moduli: invio non riuscito (' . $esito . ')');
  rispondi(false, $ERRORE_INVIO, 500);
}

$invii[] = $adesso;
@file_put_contents($registro, json_encode($invii), LOCK_EX);
rispondi(true, $grazie);
